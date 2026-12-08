<?php

namespace App\Ai\Tools;

use App\Ai\Support\ChatPresentation;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class CustomerInsights implements Tool
{
    public function description(): string
    {
        return 'Find customers and their paid purchase totals or inspect a specific customer purchase history including pending sales.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query'           => $schema->string()->enum(['search', 'history'])->required(),
            'customer'        => $schema->string()->description('Partial customer name.'),
            'start_date'      => $schema->string()->description('Inclusive start date in YYYY-MM-DD.'),
            'end_date'        => $schema->string()->description('Inclusive end date in YYYY-MM-DD.'),
            'limit'           => $schema->integer()->min(1)->max(50)->description('Maximum rows. Default 10.'),
            'include_contact' => $schema->boolean()->description('Explicitly requested contact details for one identified customer in history mode.'),
        ];
    }

    public function handle(Request $request): string
    {
        $validator = Validator::make($request->all(), [
            'query'           => 'required|in:search,history',
            'customer'        => 'required_if:query,history|nullable|string|max:100',
            'start_date'      => 'required_with:end_date|date_format:Y-m-d',
            'end_date'        => 'required_with:start_date|date_format:Y-m-d|after_or_equal:start_date',
            'limit'           => 'sometimes|integer|min:1|max:50',
            'include_contact' => 'sometimes|boolean',
        ]);

        if ($validator->fails()) {
            return 'Invalid query arguments: ' . $validator->errors()->toJson();
        }

        $args = $validator->validated();
        if (($args['include_contact'] ?? false) && $args['query'] !== 'history') {
            return 'Contact details require history mode and one specific customer.';
        }
        $db = DB::connection('chat_reader');
        $limit = (int) ($args['limit'] ?? 10);

        if ($args['query'] === 'search') {
            $sales = $db->table('sales')->where('status', 'paid')->where('is_gift', false)->when(isset($args['start_date']), fn (Builder $query) => $this->applyPeriod($query, $args))
                ->selectRaw('customer_id, COUNT(*) AS orders, SUM(net_amount) AS total_paid_cents, MAX(created_at) AS last_purchase')
                ->groupBy('customer_id');
            $customers = $db->table('customers')
                ->leftJoinSub($sales, 'sales_summary', fn ($join) => $join->on('sales_summary.customer_id', '=', 'customers.id'))
                ->whereNull('customers.deleted_at')
                ->when(isset($args['customer']), fn (Builder $query) => $query->whereLike('customers.name', '%' . $args['customer'] . '%'))
                ->selectRaw('customers.id, customers.name, COALESCE(sales_summary.orders, 0) AS orders, COALESCE(sales_summary.total_paid_cents, 0) AS total_paid_cents, sales_summary.last_purchase')
                ->orderByDesc('total_paid_cents')->orderBy('customers.name')->limit($limit + 1)->get();

            return json_encode([
                'customers' => $customers->take($limit)->map(fn ($customer): array => [
                    'id'               => $customer->id,
                    'name'             => $customer->name,
                    'paid_orders'      => (int) $customer->orders,
                    'total_paid_cents' => (int) $customer->total_paid_cents,
                    'last_purchase'    => ChatPresentation::dateTime($customer->last_purchase),
                ])->values(),
                'has_more' => $customers->count() > $limit,
            ], JSON_THROW_ON_ERROR);
        }

        $customerColumns = ['id', 'name'];
        if ($args['include_contact'] ?? false) {
            $customerColumns = [...$customerColumns, 'phone', 'email', 'address', 'street', 'neighborhood', 'zip_code'];
        }
        $matches = $db->table('customers')->whereNull('deleted_at')
            ->whereLike('name', '%' . $args['customer'] . '%')->orderBy('name')->limit(11)->get($customerColumns);
        if ($matches->isEmpty()) {
            return json_encode(['found' => false], JSON_THROW_ON_ERROR);
        }
        if ($matches->count() > 1) {
            return json_encode(['found' => false, 'ambiguous' => true, 'options' => $matches->take(10)->pluck('name')->values()], JSON_THROW_ON_ERROR);
        }

        $customer = $matches->first();
        $sales = $db->table('sales')->where('customer_id', $customer->id)->whereIn('status', ['paid', 'pending'])
            ->when(isset($args['start_date']), fn (Builder $query) => $this->applyPeriod($query, $args))
            ->orderByDesc('created_at')->orderByDesc('id')->limit($limit + 1)->get(['id', 'created_at', 'status', 'net_amount', 'is_gift']);
        $itemsBySale = $sales->isEmpty() ? collect() : $db->table('sale_items')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->whereIn('sale_items.sale_id', $sales->pluck('id'))
            ->orderBy('sale_items.id')
            ->get(['sale_items.sale_id', 'products.name AS product', 'sale_items.quantity AS quantity', 'sale_items.subtotal AS subtotal_cents'])
            ->groupBy('sale_id');

        $result = [
            'found'     => true,
            'customer'  => $customer->name,
            'period'    => ['start_date' => ChatPresentation::date($args['start_date'] ?? null), 'end_date' => ChatPresentation::date($args['end_date'] ?? null)],
            'purchases' => $sales->take($limit)->map(fn ($sale): array => [
                'date'        => ChatPresentation::dateTime($sale->created_at),
                'status'      => ChatPresentation::saleStatus($sale->is_gift && $sale->status !== 'cancelled' ? 'gift' : $sale->status),
                'value_cents' => $sale->is_gift ? 0 : (int) $sale->net_amount,
                'items'       => ($itemsBySale->get($sale->id) ?? collect())->map(fn ($item): array => [
                    'product'        => $item->product,
                    'quantity'       => (int) $item->quantity,
                    'subtotal_cents' => $sale->is_gift ? 0 : (int) $item->subtotal_cents,
                ])->values(),
            ])->values(),
            'has_more' => $sales->count() > $limit,
        ];
        if ($args['include_contact'] ?? false) {
            $result['contact'] = [
                'phone'        => $customer->phone,
                'email'        => $customer->email,
                'address'      => $customer->address,
                'street'       => $customer->street,
                'neighborhood' => $customer->neighborhood,
                'postal_code'  => $customer->zip_code,
            ];
        }

        return json_encode($result, JSON_THROW_ON_ERROR);
    }

    private function applyPeriod(Builder $query, array $args): Builder
    {
        return $query->where('created_at', '>=', $args['start_date'])
            ->where('created_at', '<', Carbon::parse($args['end_date'])->addDay()->startOfDay());
    }
}

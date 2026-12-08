<?php

namespace App\Ai\Tools;

use App\Ai\Support\ChatPresentation;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

class CommercialSummary implements Tool
{
    public function description(): string
    {
        return 'Look up the latest active sale with items and buyer, sales totals, receivables or current inventory.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query'      => $schema->string()->enum(['sales', 'receivables', 'inventory', 'latest_sale'])->required(),
            'start_date' => $schema->string()->description('Inclusive start date in YYYY-MM-DD.'),
            'end_date'   => $schema->string()->description('Inclusive end date in YYYY-MM-DD.'),
            'product'    => $schema->string()->description('Partial product name for inventory.'),
        ];
    }

    public function handle(Request $request): string
    {
        $validator = Validator::make($request->all(), [
            'query'      => 'required|in:sales,receivables,inventory,latest_sale',
            'start_date' => 'required_if:query,sales|required_with:end_date|date_format:Y-m-d',
            'end_date'   => 'required_if:query,sales|required_with:start_date|date_format:Y-m-d|after_or_equal:start_date',
            'product'    => 'sometimes|string|max:100',
        ]);
        if ($validator->fails()) {
            return 'Invalid query arguments: ' . $validator->errors()->toJson();
        }
        $args = $validator->validated();
        $db = DB::connection('chat_reader');
        $sales = $db->table('sales');
        if (isset($args['start_date'])) {
            $sales->where('sales.created_at', '>=', $args['start_date'])
                ->where('sales.created_at', '<', Carbon::parse($args['end_date'])->addDay()->startOfDay());
        }

        if ($args['query'] === 'latest_sale') {
            $sale = $sales
                ->leftJoin('customers', 'customers.id', '=', 'sales.customer_id')
                ->whereIn('sales.status', ['paid', 'pending'])
                ->orderByDesc('sales.created_at')->orderByDesc('sales.id')
                ->first([
                    'sales.id', 'sales.created_at', 'sales.status', 'sales.is_gift', 'sales.payment_method',
                    'sales.total_amount', 'sales.discount_amount', 'sales.net_amount', 'customers.name as customer_name',
                ]);

            if ($sale === null) {
                return json_encode(['found' => false], JSON_THROW_ON_ERROR);
            }

            $items = $db->table('sale_items')
                ->join('products', 'products.id', '=', 'sale_items.product_id')
                ->where('sale_items.sale_id', $sale->id)
                ->orderBy('sale_items.id')
                ->get(['products.name as product', 'sale_items.quantity as quantity', 'sale_items.unit_price as unit_price_cents', 'sale_items.subtotal as subtotal_cents'])
                ->map(fn ($item): array => [
                    'product'          => $item->product,
                    'quantity'         => (int) $item->quantity,
                    'unit_price_cents' => $sale->is_gift ? 0 : (int) $item->unit_price_cents,
                    'subtotal_cents'   => $sale->is_gift ? 0 : (int) $item->subtotal_cents,
                ]);

            return json_encode([
                'found' => true,
                'sale'  => [
                    'id'             => $sale->id,
                    'date'           => ChatPresentation::dateTime($sale->created_at),
                    'status'         => ChatPresentation::saleStatus($sale->is_gift && $sale->status !== 'cancelled' ? 'gift' : $sale->status),
                    'is_gift'        => (bool) $sale->is_gift,
                    'payment_method' => ChatPresentation::paymentMethod($sale->payment_method),
                    'customer'       => $sale->customer_name,
                    'total_cents'    => $sale->is_gift ? 0 : (int) $sale->total_amount,
                    'discount_cents' => $sale->is_gift ? 0 : (int) $sale->discount_amount,
                    'net_cents'      => $sale->is_gift ? 0 : (int) $sale->net_amount,
                    'items'          => $items,
                ],
            ], JSON_THROW_ON_ERROR);
        }
        if ($args['query'] === 'inventory') {
            $rows = $db->table('products')->whereNull('deleted_at')
                ->when(isset($args['product']), fn ($q) => $q->whereLike('name', '%' . $args['product'] . '%'))
                ->orderBy('name')->orderBy('id')->limit(31)->get(['name', 'stock_quantity as stock']);

            return json_encode(['products' => $rows->take(30)->values(), 'has_more' => $rows->count() > 30], JSON_THROW_ON_ERROR);
        }
        if ($args['query'] === 'receivables') {
            return json_encode(['pending_cents' => (int) $sales->where('status', 'pending')->sum('net_amount')], JSON_THROW_ON_ERROR);
        }
        $totals = $sales
            ->whereIn('status', ['paid', 'pending'])
            ->selectRaw('status, SUM(net_amount) AS cents')->groupBy('status')->pluck('cents', 'status');

        return json_encode(['start_date' => ChatPresentation::date($args['start_date']), 'end_date' => ChatPresentation::date($args['end_date']), 'paid_cents' => (int) $totals->get('paid'), 'pending_cents' => (int) $totals->get('pending')], JSON_THROW_ON_ERROR);
    }
}

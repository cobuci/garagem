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
        return 'Consulta clientes somente para leitura. Pode buscar clientes por nome e resumir valor comprado, quantidade de compras e compra mais recente; também mostra o histórico recente de vendas e produtos comprados. Telefone, e-mail e endereço só são retornados em query=history para um cliente identificado quando include_contact=true e o usuário pedir explicitamente esses dados.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query'           => $schema->string()->enum(['search', 'history'])->required(),
            'customer'        => $schema->string()->description('Parte do nome do cliente para buscar ou consultar histórico.'),
            'start_date'      => $schema->string()->description('Início inclusivo em YYYY-MM-DD para filtrar o histórico.'),
            'end_date'        => $schema->string()->description('Fim inclusivo em YYYY-MM-DD para filtrar o histórico.'),
            'limit'           => $schema->integer()->min(1)->max(50)->description('Máximo de resultados; padrão 20.'),
            'include_contact' => $schema->boolean()->description('Use true somente se o usuário pedir explicitamente telefone, e-mail ou endereço do cliente; disponível apenas no histórico de um cliente identificado.'),
        ];
    }

    public function handle(Request $request): string
    {
        $validator = Validator::make($request->all(), [
            'query'           => 'required|in:search,history',
            'customer'        => 'required_if:query,history|nullable|string|max:100',
            'start_date'      => 'sometimes|required_with:end_date|date_format:Y-m-d',
            'end_date'        => 'sometimes|required_with:start_date|date_format:Y-m-d|after_or_equal:start_date',
            'limit'           => 'sometimes|integer|min:1|max:50',
            'include_contact' => 'sometimes|boolean',
        ]);

        if ($validator->fails()) {
            return 'Parâmetros inválidos. Informe o cliente para consultar o histórico e confira o período.';
        }

        $args = $validator->validated();
        if (($args['include_contact'] ?? false) && $args['query'] !== 'history') {
            return 'Para consultar dados de contato, informe a consulta historico e um cliente específico.';
        }
        $db = DB::connection('chat_reader');
        $limit = (int) ($args['limit'] ?? 20);

        if ($args['query'] === 'search') {
            $sales = $db->table('sales')->where('status', 'paid')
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
            ->orderByDesc('created_at')->orderByDesc('id')->limit($limit)->get(['id', 'created_at', 'status', 'net_amount']);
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
            'purchases' => $sales->map(fn ($sale): array => [
                'date'        => ChatPresentation::dateTime($sale->created_at),
                'status'      => ChatPresentation::saleStatus($sale->status),
                'value_cents' => (int) $sale->net_amount,
                'items'       => ($itemsBySale->get($sale->id) ?? collect())->map(fn ($item): array => [
                    'product'        => $item->product,
                    'quantity'       => (int) $item->quantity,
                    'subtotal_cents' => (int) $item->subtotal_cents,
                ])->values(),
            ])->values(),
            'has_more' => $sales->count() === $limit,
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

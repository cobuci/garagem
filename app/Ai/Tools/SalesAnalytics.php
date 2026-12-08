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

class SalesAnalytics implements Tool
{
    public function description(): string
    {
        return 'Analisa dados comerciais somente para leitura: totais e lucro bruto estimado por período, comparação mensal (mês/ano ou mês do ano ao longo dos anos), produtos mais vendidos, clientes por valor comprado e meios de pagamento. Rankings e médias incluem todas as vendas ativas por padrão. Use status para um recorte explícito. Para quantidades por produto incluindo vendas pagas, pendentes, canceladas e cortesias (vendas com is_gift), use product_units_by_status. Essa consulta separa cada grupo e informa também o total ativo (pagas + pendentes + cortesias, sem canceladas). Use para tendências, rankings e perguntas de desempenho. Valores monetários retornam em centavos de BRL.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query'      => $schema->string()->enum(['summary', 'sales_by_month', 'sales_by_product', 'product_units_by_status', 'sales_by_customer', 'sales_by_payment'])->required(),
            'start_date' => $schema->string()->description('Início inclusivo no formato YYYY-MM-DD; omitido significa todo o histórico.'),
            'end_date'   => $schema->string()->description('Fim inclusivo no formato YYYY-MM-DD; omitido significa todo o histórico.'),
            'status'     => $schema->string()->enum(['paid', 'pending', 'cancelled', 'gift'])->description('Filtro opcional para rankings por produto, cliente, mês ou pagamento.'),
            'group_by'   => $schema->string()->enum(['month_year', 'month_of_year'])->description('Use month_year para comparar cada mês/ano ou month_of_year para agregar o mesmo mês entre os anos.'),
            'search'     => $schema->string()->description('Parte do nome do produto ou cliente para filtrar rankings.'),
            'order_by'   => $schema->string()->enum(['value', 'quantity', 'orders'])->description('Critério de ordenação para rankings mensais.'),
            'limit'      => $schema->integer()->min(1)->max(50)->description('Máximo de linhas para rankings; padrão 10.'),
        ];
    }

    public function handle(Request $request): string
    {
        $validator = Validator::make($request->all(), [
            'query'      => 'required|in:summary,sales_by_month,sales_by_product,product_units_by_status,sales_by_customer,sales_by_payment',
            'start_date' => 'sometimes|required_with:end_date|date_format:Y-m-d',
            'end_date'   => 'sometimes|required_with:start_date|date_format:Y-m-d|after_or_equal:start_date',
            'status'     => 'sometimes|in:paid,pending,cancelled,gift|prohibited_if:query,summary,product_units_by_status',
            'group_by'   => 'sometimes|in:month_year,month_of_year',
            'search'     => 'sometimes|string|max:100',
            'order_by'   => 'sometimes|in:value,quantity,orders',
            'limit'      => 'sometimes|integer|min:1|max:50',
        ]);

        if ($validator->fails()) {
            return 'Parâmetros inválidos. Confira a consulta, o período e os filtros.';
        }

        $args = $validator->validated();
        $db = DB::connection('chat_reader');
        $limit = (int) ($args['limit'] ?? 10);

        if ($args['query'] === 'summary') {
            $paid = $this->sales($args)->where('status', 'paid')->where('is_gift', false);
            $summary = (clone $paid)->selectRaw('COUNT(*) AS orders, COALESCE(SUM(total_amount), 0) AS gross_cents, COALESCE(SUM(discount_amount), 0) AS discounts_cents, COALESCE(SUM(fee_amount), 0) AS fees_cents, COALESCE(SUM(net_amount), 0) AS net_cents, COALESCE(AVG(net_amount), 0) AS average_ticket_cents')->first();
            $pending = $this->sales($args)->where('status', 'pending')->where('is_gift', false)->selectRaw('COUNT(*) AS orders, COALESCE(SUM(net_amount), 0) AS net_cents')->first();
            $gifts = $this->sales($args)->whereIn('status', ['paid', 'pending'])->where('is_gift', true)->count();
            $cancelled = $this->sales($args)->where('status', 'cancelled')->count();
            $cost = $db->table('sale_items')
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->where('sales.status', 'paid')->where('sales.is_gift', false)
                ->when(isset($args['start_date']), fn (Builder $query) => $this->applyPeriod($query, $args))
                ->selectRaw('COALESCE(SUM(sale_items.unit_cost * sale_items.quantity), 0) AS cost_cents')
                ->value('cost_cents');

            return $this->json([
                'period'     => $this->period($args),
                'paid_sales' => [
                    'orders'                       => (int) $summary->orders,
                    'gross_cents'                  => (int) $summary->gross_cents,
                    'discounts_cents'              => (int) $summary->discounts_cents,
                    'fees_cents'                   => (int) $summary->fees_cents,
                    'net_cents'                    => (int) $summary->net_cents,
                    'average_ticket_cents'         => (int) $summary->average_ticket_cents,
                    'item_cost_cents'              => (int) $cost,
                    'estimated_gross_profit_cents' => (int) $summary->net_cents - (int) $cost,
                ],
                'active_sales'    => ['orders' => (int) $summary->orders + (int) $pending->orders + $gifts, 'net_cents' => (int) $summary->net_cents + (int) $pending->net_cents],
                'pending_sales'   => ['orders' => (int) $pending->orders, 'net_cents' => (int) $pending->net_cents],
                'gift_orders'     => $gifts,
                'cancelled_sales' => (int) $cancelled,
            ]);
        }

        if ($args['query'] === 'sales_by_month') {
            return $this->monthly($args);
        }

        if ($args['query'] === 'sales_by_product') {
            $query = $db->table('sale_items')
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->join('products', 'products.id', '=', 'sale_items.product_id')
                ->tap(fn (Builder $q) => $this->filterStatus($q, $args))
                ->when(isset($args['start_date']), fn (Builder $query) => $this->applyPeriod($query, $args))
                ->when(isset($args['search']), fn (Builder $query) => $query->whereLike('products.name', '%' . $args['search'] . '%'))
                ->selectRaw('COUNT(*) OVER () AS matching_products, SUM(SUM(sale_items.quantity)) OVER () AS total_units, products.id AS product_id, products.name AS product, SUM(sale_items.quantity) AS units_sold, COUNT(DISTINCT sales.id) AS orders, SUM(CASE WHEN sales.is_gift = 1 THEN 0 ELSE sale_items.subtotal END) AS subtotal_cents, SUM(sale_items.unit_cost * sale_items.quantity) AS cost_cents, SUM(CASE WHEN sales.is_gift = 1 THEN 0 ELSE sale_items.subtotal END) - SUM(sale_items.unit_cost * sale_items.quantity) AS gross_margin_cents')
                ->groupBy('products.id', 'products.name')
                ->orderByDesc('units_sold')->orderBy('products.name')->limit($limit)->get();

            $products = $query->map(fn ($row): array => [
                'product_id'               => (int) $row->product_id,
                'product'                  => $row->product,
                'units_sold'               => (int) $row->units_sold,
                'orders'                   => (int) $row->orders,
                'subtotal_cents'           => (int) $row->subtotal_cents,
                'average_unit_price_cents' => $row->units_sold > 0 ? (int) round($row->subtotal_cents / $row->units_sold) : null,
                'cost_cents'               => (int) $row->cost_cents,
                'gross_margin_cents'       => (int) $row->gross_margin_cents,
            ])->values();

            return $this->json(['period' => $this->period($args), 'sorted_by' => 'unidades vendidas', 'status' => $args['status'] ?? 'ativas', 'total_units' => (int) ($query->first()->total_units ?? 0), 'has_more' => ($query->first()->matching_products ?? 0) > $limit, 'products' => $products]);
        }

        if ($args['query'] === 'product_units_by_status') {
            $rows = $db->table('sale_items')
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->join('products', 'products.id', '=', 'sale_items.product_id')
                ->when(isset($args['start_date']), fn (Builder $query) => $this->applyPeriod($query, $args))
                ->when(isset($args['search']), fn (Builder $query) => $query->whereLike('products.name', '%' . $args['search'] . '%'))
                ->selectRaw('products.id AS product_id, products.name AS product, '
                    . 'SUM(CASE WHEN sales.status = \'paid\' AND sales.is_gift = 0 THEN sale_items.quantity ELSE 0 END) AS paid_units, '
                    . 'SUM(CASE WHEN sales.status = \'pending\' AND sales.is_gift = 0 THEN sale_items.quantity ELSE 0 END) AS pending_units, '
                    . 'SUM(CASE WHEN sales.is_gift = 1 AND sales.status <> \'cancelled\' THEN sale_items.quantity ELSE 0 END) AS gift_units, '
                    . 'SUM(CASE WHEN sales.status = \'cancelled\' THEN sale_items.quantity ELSE 0 END) AS cancelled_units, '
                    . 'COUNT(DISTINCT CASE WHEN sales.status = \'paid\' AND sales.is_gift = 0 THEN sales.id END) AS paid_orders, '
                    . 'COUNT(DISTINCT CASE WHEN sales.status = \'pending\' AND sales.is_gift = 0 THEN sales.id END) AS pending_orders, '
                    . 'COUNT(DISTINCT CASE WHEN sales.is_gift = 1 AND sales.status <> \'cancelled\' THEN sales.id END) AS gift_orders, '
                    . 'COUNT(DISTINCT CASE WHEN sales.status = \'cancelled\' THEN sales.id END) AS cancelled_orders')
                ->groupBy('products.id', 'products.name')
                ->orderByRaw('SUM(CASE WHEN sales.status IN (?, ?) AND sales.is_gift = 0 OR sales.is_gift = 1 AND sales.status <> ? THEN sale_items.quantity ELSE 0 END) DESC', ['paid', 'pending', 'cancelled'])
                ->orderBy('products.name')->limit($limit)->get();

            $products = $rows->map(fn ($row): array => [
                'product_id'      => (int) $row->product_id,
                'product'         => $row->product,
                'paid_units'      => (int) $row->paid_units,
                'pending_units'   => (int) $row->pending_units,
                'gift_units'      => (int) $row->gift_units,
                'cancelled_units' => (int) $row->cancelled_units,
                'active_units'    => (int) $row->paid_units + (int) $row->pending_units + (int) $row->gift_units,
                'orders'          => [
                    'paid'      => (int) $row->paid_orders,
                    'pending'   => (int) $row->pending_orders,
                    'gift'      => (int) $row->gift_orders,
                    'cancelled' => (int) $row->cancelled_orders,
                ],
            ])->values();

            return $this->json([
                'period'     => $this->period($args),
                'definition' => 'Total ativo = vendas pagas + pendentes + cortesias; canceladas ficam separadas e não entram no total ativo.',
                'products'   => $products,
            ]);
        }

        if ($args['query'] === 'sales_by_customer') {
            $query = $db->table('sales')
                ->join('customers', 'customers.id', '=', 'sales.customer_id')
                ->whereNull('customers.deleted_at')->tap(fn (Builder $q) => $this->filterStatus($q, $args))
                ->when(isset($args['start_date']), fn (Builder $query) => $this->applyPeriod($query, $args))
                ->when(isset($args['search']), fn (Builder $query) => $query->whereLike('customers.name', '%' . $args['search'] . '%'))
                ->selectRaw('customers.id AS customer_id, customers.name AS customer, COUNT(sales.id) AS orders, SUM(sales.net_amount) AS total_sales_cents, AVG(sales.net_amount) AS average_ticket_cents, MAX(sales.created_at) AS last_purchase')
                ->groupBy('customers.id', 'customers.name')
                ->orderByDesc('total_sales_cents')->orderBy('customers.name')->limit($limit)->get();

            $customers = $query->map(fn ($row): array => [
                'customer_id'          => (int) $row->customer_id,
                'customer'             => $row->customer,
                'orders'               => (int) $row->orders,
                'total_sales_cents'    => (int) $row->total_sales_cents,
                'average_ticket_cents' => (int) $row->average_ticket_cents,
                'last_purchase'        => ChatPresentation::dateTime($row->last_purchase),
            ])->values();

            return $this->json(['period' => $this->period($args), 'sorted_by' => 'valor das vendas', 'customers' => $customers]);
        }

        $payments = $this->sales($args)->tap(fn (Builder $q) => $this->filterStatus($q, $args))
            ->selectRaw('payment_method, COUNT(*) AS orders, SUM(net_amount) AS net_cents')
            ->groupBy('payment_method')->orderByDesc('net_cents')->limit($limit)->get()
            ->map(fn ($row): array => [
                'payment_method' => ChatPresentation::paymentMethod($row->payment_method),
                'orders'         => (int) $row->orders,
                'net_cents'      => (int) $row->net_cents,
            ])->values();

        return $this->json(['period' => $this->period($args), 'payment_methods' => $payments]);
    }

    private function monthly(array $args): string
    {
        $db = DB::connection('chat_reader');
        $group = ($args['group_by'] ?? 'month_year') === 'month_of_year'
            ? 'MONTH(sales.created_at)'
            : "DATE_FORMAT(sales.created_at, '%Y-%m')";
        $orders = $this->sales($args)->tap(fn (Builder $q) => $this->filterStatus($q, $args))
            ->selectRaw("{$group} AS period, COUNT(*) AS orders, SUM(net_amount) AS net_cents, SUM(total_amount) AS gross_cents, SUM(discount_amount) AS discounts_cents")
            ->groupByRaw($group)->get()->keyBy(fn ($row) => (string) $row->period);
        $quantities = $db->table('sale_items')
            ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
            ->tap(fn (Builder $q) => $this->filterStatus($q, $args))
            ->when(isset($args['start_date']), fn (Builder $query) => $this->applyPeriod($query, $args))
            ->selectRaw("{$group} AS period, SUM(sale_items.quantity) AS units_sold")
            ->groupByRaw($group)->pluck('units_sold', 'period');

        $monthNames = [1 => 'Janeiro', 'Fevereiro', 'Março', 'Abril', 'Maio', 'Junho', 'Julho', 'Agosto', 'Setembro', 'Outubro', 'Novembro', 'Dezembro'];
        $rows = $orders->map(function ($row, $period) use ($args, $monthNames, $quantities): array {
            $result = [
                'period' => ($args['group_by'] ?? 'month_year') === 'month_year'
                    ? ChatPresentation::monthYear((string) $period)
                    : $period,
                'orders'          => (int) $row->orders,
                'units_sold'      => (int) ($quantities->get($period) ?? 0),
                'net_cents'       => (int) $row->net_cents,
                'gross_cents'     => (int) $row->gross_cents,
                'discounts_cents' => (int) $row->discounts_cents,
            ];
            if (($args['group_by'] ?? 'month_year') === 'month_of_year') {
                $result['month'] = $monthNames[(int) $period] ?? $period;
            }

            return $result;
        });
        $sortBy = match ($args['order_by'] ?? 'value') {
            'quantity' => 'units_sold',
            'orders'   => 'orders',
            default    => 'net_cents',
        };
        $rows = $rows->sortByDesc($sortBy)->take((int) ($args['limit'] ?? 10))->values();

        return $this->json([
            'period'    => $this->period($args),
            'group_by'  => $args['group_by'] ?? 'month_year',
            'sorted_by' => $sortBy,
            'months'    => $rows,
        ]);
    }

    private function filterStatus(Builder $query, array $args): void
    {
        match ($args['status'] ?? null) {
            'gift'            => $query->where('sales.is_gift', true)->where('sales.status', '!=', 'cancelled'),
            'paid', 'pending' => $query->where('sales.status', $args['status'])->where('sales.is_gift', false),
            'cancelled'       => $query->where('sales.status', 'cancelled'),
            default           => $query->whereIn('sales.status', ['paid', 'pending']),
        };
    }

    private function sales(array $args): Builder
    {
        return $this->applyPeriod(DB::connection('chat_reader')->table('sales'), $args);
    }

    private function applyPeriod(Builder $query, array $args): Builder
    {
        if (isset($args['start_date'])) {
            $query->where('sales.created_at', '>=', $args['start_date'])
                ->where('sales.created_at', '<', Carbon::parse($args['end_date'])->addDay()->startOfDay());
        }

        return $query;
    }

    private function period(array $args): array
    {
        return ['start_date' => ChatPresentation::date($args['start_date'] ?? null), 'end_date' => ChatPresentation::date($args['end_date'] ?? null), 'scope' => isset($args['start_date']) ? 'periodo solicitado' : 'todo o histórico'];
    }

    private function json(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR);
    }
}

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
        return 'Analyze sales totals, product quantities by status, weighted product prices, customer and payment rankings, monthly trends or individual sale items. Use sales_by_customer with status=pending for questions like "who still owes", "how much each customer owes", or "pending customers". Customer results include exact overall totals and pagination. Money is in BRL cents.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query' => $schema->string()->enum(['summary', 'sales_by_month', 'sales_by_product', 'product_units_by_status', 'sales_by_customer', 'sales_by_payment', 'sale_item_details'])
                ->description('Use sales_by_customer with status=pending for customer debts, receivables, or informal phrases such as "quem ainda deve" and "o que cada um está devendo".')
                ->required(),
            'sale_id'          => $schema->integer()->min(1)->description('Exact order ID for sale_item_details.'),
            'page'             => $schema->integer()->min(1)->description('Page of matching transaction items or customer groups. Starts at 1.'),
            'price_comparison' => $schema->string()->enum(['gt', 'gte', 'eq', 'lt', 'lte'])->description('Unit price comparison for sale_item_details: strict or inclusive bounds, or equality.'),
            'unit_price_cents' => $schema->integer()->min(0)->description('Unit price in BRL cents, paired with price_comparison.'),
            'start_date'       => $schema->string()->description('Inclusive start date in YYYY-MM-DD.'),
            'end_date'         => $schema->string()->description('Inclusive end date in YYYY-MM-DD.'),
            'status'           => $schema->string()->enum(['paid', 'pending', 'cancelled', 'gift'])->description('Optional status for rankings or transaction details. Defaults to active sales.'),
            'group_by'         => $schema->string()->enum(['month_year', 'month_of_year'])->description('Compare individual calendar months or combine the same month across years.'),
            'search'           => $schema->string()->description('Partial product name, or customer name for customer rankings.'),
            'order_by'         => $schema->string()->enum(['value', 'quantity', 'orders'])->description('Sort monthly rankings by value, units or orders.'),
            'limit'            => $schema->integer()->min(1)->max(50)->description('Maximum rows per result. Default 10.'),
        ];
    }

    public function handle(Request $request): string
    {
        $validator = Validator::make($request->all(), [
            'query'            => 'required|in:summary,sales_by_month,sales_by_product,product_units_by_status,sales_by_customer,sales_by_payment,sale_item_details',
            'sale_id'          => 'sometimes|integer|min:1|prohibited_unless:query,sale_item_details',
            'page'             => 'sometimes|integer|min:1|max:1000000|prohibited_unless:query,sale_item_details,sales_by_customer',
            'price_comparison' => 'required_with:unit_price_cents|prohibited_unless:query,sale_item_details|in:gt,gte,eq,lt,lte',
            'unit_price_cents' => 'required_with:price_comparison|prohibited_unless:query,sale_item_details|integer|min:0',
            'start_date'       => 'required_with:end_date|date_format:Y-m-d',
            'end_date'         => 'required_with:start_date|date_format:Y-m-d|after_or_equal:start_date',
            'status'           => 'sometimes|in:paid,pending,cancelled,gift|prohibited_if:query,summary,product_units_by_status',
            'group_by'         => 'sometimes|in:month_year,month_of_year',
            'search'           => 'sometimes|string|max:100',
            'order_by'         => 'sometimes|in:value,quantity,orders',
            'limit'            => 'sometimes|integer|min:1|max:50',
        ]);

        if ($validator->fails()) {
            return 'Invalid query arguments: ' . $validator->errors()->toJson();
        }

        $args = $validator->validated();
        $db = DB::connection('chat_reader');
        $limit = (int) ($args['limit'] ?? 10);

        if ($args['query'] === 'sale_item_details') {
            return $this->saleItemDetails($args, $limit);
        }

        if ($args['query'] === 'summary') {
            $paid = $this->sales($args)->where('status', 'paid')->where('is_gift', false);
            $summary = (clone $paid)->selectRaw('COUNT(*) AS orders, COALESCE(SUM(total_amount), 0) AS gross_cents, COALESCE(SUM(discount_amount), 0) AS discounts_cents, COALESCE(SUM(fee_amount), 0) AS fees_cents, COALESCE(SUM(net_amount), 0) AS net_cents, COALESCE(AVG(net_amount), 0) AS average_ticket_cents')->first();
            $pending = $this->sales($args)->where('status', 'pending')->where('is_gift', false)->selectRaw('COUNT(*) AS orders, COALESCE(SUM(net_amount), 0) AS net_cents')->first();
            $gifts = $this->sales($args)->whereIn('status', ['paid', 'pending'])->where('is_gift', true)->count();
            $cancelled = $this->sales($args)->where('status', 'cancelled')->count();
            $cost = $db->table('sale_items')
                ->join('sales', 'sales.id', '=', 'sale_items.sale_id')
                ->where('sales.status', 'paid')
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

            return $this->json(['period' => $this->period($args), 'sorted_by' => 'units_sold', 'status' => $args['status'] ?? 'active', 'total_units' => (int) ($query->first()->total_units ?? 0), 'has_more' => ($query->first()->matching_products ?? 0) > $limit, 'products' => $products]);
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
                'definition' => 'Active units include paid, pending and gift units; cancelled units are separate.',
                'products'   => $products,
            ]);
        }

        if ($args['query'] === 'sales_by_customer') {
            $customerSales = $db->table('sales')
                ->join('customers', 'customers.id', '=', 'sales.customer_id')
                ->whereNull('customers.deleted_at')->tap(fn (Builder $q) => $this->filterStatus($q, $args))
                ->when(isset($args['start_date']), fn (Builder $query) => $this->applyPeriod($query, $args))
                ->when(isset($args['search']), fn (Builder $query) => $query->whereLike('customers.name', '%' . $args['search'] . '%'));

            $summary = (clone $customerSales)->selectRaw(
                'COUNT(DISTINCT customers.id) AS total_customers, COUNT(sales.id) AS total_orders, COALESCE(SUM(CASE WHEN sales.is_gift = 1 THEN 0 ELSE sales.net_amount END), 0) AS total_sales_cents',
            )->first();

            $page = (int) ($args['page'] ?? 1);
            $query = (clone $customerSales)
                ->selectRaw('customers.id AS customer_id, customers.name AS customer, COUNT(sales.id) AS orders, SUM(CASE WHEN sales.is_gift = 1 THEN 0 ELSE sales.net_amount END) AS total_sales_cents, AVG(CASE WHEN sales.is_gift = 1 THEN NULL ELSE sales.net_amount END) AS average_ticket_cents, MAX(sales.created_at) AS last_purchase')
                ->groupBy('customers.id', 'customers.name')
                ->orderByDesc('total_sales_cents')->orderBy('customers.name')->offset(($page - 1) * $limit)->limit($limit + 1)->get();

            $hasMore = $query->count() > $limit;
            $customers = $query->take($limit)->map(fn ($row): array => [
                'customer_id'          => (int) $row->customer_id,
                'customer'             => $row->customer,
                'orders'               => (int) $row->orders,
                'total_sales_cents'    => (int) $row->total_sales_cents,
                'average_ticket_cents' => (int) $row->average_ticket_cents,
                'last_purchase'        => ChatPresentation::dateTime($row->last_purchase),
            ])->values();

            return $this->json([
                'period'    => $this->period($args),
                'sorted_by' => 'sales_value',
                'summary'   => [
                    'total_customers'   => (int) $summary->total_customers,
                    'total_orders'      => (int) $summary->total_orders,
                    'total_sales_cents' => (int) $summary->total_sales_cents,
                ],
                'has_more'  => $hasMore,
                'next_page' => $hasMore ? $page + 1 : null,
                'customers' => $customers,
            ]);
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

        $rows = $orders->map(function ($row, $period) use ($args, $quantities): array {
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
                $result['month'] = ucfirst(Carbon::create(2000, (int) $period, 1)->locale('pt_BR')->translatedFormat('F'));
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

    private function saleItemDetails(array $args, int $limit): string
    {
        $query = $this->sales($args)
            ->join('sale_items', 'sale_items.sale_id', '=', 'sales.id')
            ->join('products', 'products.id', '=', 'sale_items.product_id')
            ->leftJoin('customers', 'customers.id', '=', 'sales.customer_id')
            ->when(isset($args['search']), fn (Builder $q) => $q->whereLike('products.name', '%' . $args['search'] . '%'));
        if (isset($args['sale_id'])) {
            $query->where('sales.id', $args['sale_id']);
        }
        $page = (int) ($args['page'] ?? 1);
        $this->filterStatus($query, $args);

        $price = 'CASE WHEN sales.is_gift = 1 THEN 0 ELSE sale_items.unit_price END';
        if (isset($args['price_comparison'])) {
            $operator = ['gt' => '>', 'gte' => '>=', 'eq' => '=', 'lt' => '<', 'lte' => '<='][$args['price_comparison']];
            $query->whereRaw("{$price} {$operator} ?", [$args['unit_price_cents']]);
        }

        $orders = (clone $query)->distinct()->count('sales.id');
        $items = $query->select('sales.id as sale_id', 'sales.created_at', 'sales.status', 'sales.is_gift', 'customers.name as customer', 'products.name as product', 'sale_items.quantity')
            ->selectRaw("{$price} AS unit_price_cents")
            ->orderByDesc('sales.created_at')->orderByDesc('sales.id')->orderBy('sale_items.id')
            ->offset(($page - 1) * $limit)->limit($limit + 1)->get();

        return $this->json([
            'matching_orders' => $orders,
            'next_page'       => $items->count() > $limit ? $page + 1 : null,
            'has_more'        => $items->count() > $limit,
            'items'           => $items->take($limit)->map(fn ($item): array => [
                'sale_id'          => $item->sale_id,
                'date'             => ChatPresentation::dateTime($item->created_at),
                'customer'         => $item->customer,
                'product'          => $item->product,
                'quantity'         => (int) $item->quantity,
                'unit_price_cents' => (int) $item->unit_price_cents,
                'status'           => $item->is_gift && $item->status !== 'cancelled' ? ChatPresentation::saleStatus('gift') : ChatPresentation::saleStatus($item->status),
            ])->values(),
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
        return ['start_date' => ChatPresentation::date($args['start_date'] ?? null), 'end_date' => ChatPresentation::date($args['end_date'] ?? null), 'scope' => isset($args['start_date']) ? 'requested_period' : 'all_history'];
    }

    private function json(array $data): string
    {
        return json_encode($data, JSON_THROW_ON_ERROR);
    }
}

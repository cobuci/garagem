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

class ProductInsights implements Tool
{
    public function description(): string
    {
        return 'Search catalog, stock levels and expiration dates with price, cost and estimated margin.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'query'       => $schema->string()->enum(['search', 'low_stock', 'expiring'])->required(),
            'product'     => $schema->string()->description('Partial product name, brand or UPC.'),
            'stock_below' => $schema->integer()->min(0)->max(100000)->description('Maximum stock level. Default 5.'),
            'days'        => $schema->integer()->min(0)->max(3650)->description('Expiration horizon in days, including expired products. Default 30.'),
            'limit'       => $schema->integer()->min(1)->max(50)->description('Maximum rows. Default 10.'),
        ];
    }

    public function handle(Request $request): string
    {
        $validator = Validator::make($request->all(), [
            'query'       => 'required|in:search,low_stock,expiring',
            'product'     => 'sometimes|string|max:100',
            'stock_below' => 'sometimes|integer|min:0|max:100000',
            'days'        => 'sometimes|integer|min:0|max:3650',
            'limit'       => 'sometimes|integer|min:1|max:50',
        ]);

        if ($validator->fails()) {
            return 'Invalid query arguments: ' . $validator->errors()->toJson();
        }

        $args = $validator->validated();
        $limit = (int) ($args['limit'] ?? 10);
        $query = DB::connection('chat_reader')->table('products')->whereNull('deleted_at');

        $query->when(isset($args['product']), function (Builder $builder) use ($args): void {
            $search = '%' . $args['product'] . '%';
            $builder->where(function (Builder $builder) use ($search): void {
                $builder->whereLike('name', $search)->orWhereLike('brand', $search)->orWhereLike('upc', $search);
            });
        });

        if ($args['query'] === 'low_stock') {
            $query->where('stock_quantity', '<=', $args['stock_below'] ?? 5)
                ->orderBy('stock_quantity')->orderBy('name');
        } elseif ($args['query'] === 'expiring') {
            $query->whereNotNull('expiration_date')
                ->where('expiration_date', '<=', Carbon::today()->addDays((int) ($args['days'] ?? 30)))
                ->orderBy('expiration_date')->orderBy('name');
        } else {
            $query->orderBy('name')->orderBy('id');
        }

        $products = $query->limit($limit + 1)
            ->get(['id', 'name', 'brand', 'weight', 'stock_quantity', 'unit_cost', 'sale_price', 'expiration_date']);
        $hasMore = $products->count() > $limit;

        return json_encode([
            'query'       => $args['query'],
            'stock_below' => $args['query'] === 'low_stock' ? (int) ($args['stock_below'] ?? 5) : null,
            'days'        => $args['query'] === 'expiring' ? (int) ($args['days'] ?? 30) : null,
            'products'    => $products->take($limit)->map(fn ($product): array => [
                'id'                     => $product->id,
                'name'                   => $product->name,
                'brand'                  => $product->brand,
                'weight'                 => $product->weight,
                'stock'                  => (int) $product->stock_quantity,
                'cost_cents'             => $product->unit_cost === null ? null : (int) $product->unit_cost,
                'price_cents'            => $product->sale_price === null ? null : (int) $product->sale_price,
                'estimated_margin_cents' => $product->unit_cost === null || $product->sale_price === null
                    ? null
                    : (int) $product->sale_price - (int) $product->unit_cost,
                'expiration_date' => ChatPresentation::date($product->expiration_date),
            ])->values(),
            'has_more' => $hasMore,
        ], JSON_THROW_ON_ERROR);
    }
}

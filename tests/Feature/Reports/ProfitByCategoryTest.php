<?php

namespace Tests\Feature\Reports;

use App\Enums\SaleStatus;
use App\Livewire\Reports\ProfitByCategory;
use App\Models\Category;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Carbon;
use Livewire\Livewire;

use function Pest\Laravel\seed;

beforeEach(function () {
    seed(RolesAndPermissionsSeeder::class);
});

test('it denies access to unauthorized users', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test(ProfitByCategory::class)
        ->assertForbidden();
});

test('it renders for authorized users', function () {
    $user = User::factory()->create();
    $user->assignRole('admin');

    Livewire::actingAs($user)
        ->test(ProfitByCategory::class)
        ->assertStatus(200)
        ->assertViewIs('livewire.reports.profit-by-category');
});

test('it includes categories from sales in the selected period', function () {
    $user = User::factory()->create();
    $user->assignRole('admin');

    $category = Category::factory()->create(['name' => 'Bebidas Especiais XYZ']);
    $product = Product::factory()->create(['category_id' => $category->id]);
    $sale = Sale::factory()->create(['status' => SaleStatus::Paid]);
    SaleItem::factory()->create(['sale_id' => $sale->id, 'product_id' => $product->id]);

    Livewire::actingAs($user)
        ->test(ProfitByCategory::class)
        ->assertSet('chartDataArray.labels', fn ($labels) => in_array('Bebidas Especiais XYZ', $labels));
});

test('it excludes categories from sales outside the period', function () {
    $user = User::factory()->create();
    $user->assignRole('admin');

    $category = Category::factory()->create(['name' => 'Categoria Antiga XYZ']);
    $product = Product::factory()->create(['category_id' => $category->id]);

    $sale = Sale::factory()->create([
        'status'     => SaleStatus::Paid,
        'created_at' => Carbon::now()->subDays(90),
    ]);
    SaleItem::factory()->create(['sale_id' => $sale->id, 'product_id' => $product->id]);

    Livewire::actingAs($user)
        ->test(ProfitByCategory::class)
        ->assertSet('chartDataArray.labels', fn ($labels) => ! in_array('Categoria Antiga XYZ', $labels));
});

test('it shows category when period is extended to cover old sales', function () {
    $user = User::factory()->create();
    $user->assignRole('admin');

    $category = Category::factory()->create(['name' => 'Categoria Antiga XYZ2']);
    $product = Product::factory()->create(['category_id' => $category->id]);

    $sale = Sale::factory()->create([
        'status'     => SaleStatus::Paid,
        'created_at' => Carbon::now()->subDays(60),
    ]);
    SaleItem::factory()->create(['sale_id' => $sale->id, 'product_id' => $product->id]);

    Livewire::actingAs($user)
        ->test(ProfitByCategory::class)
        ->assertSet('chartDataArray.labels', fn ($labels) => ! in_array('Categoria Antiga XYZ2', $labels))
        ->set('period', 'last_6_months')
        ->assertSet('chartDataArray.labels', fn ($labels) => in_array('Categoria Antiga XYZ2', $labels));
});

test('it ignores cancelled sales', function () {
    $user = User::factory()->create();
    $user->assignRole('admin');

    $category = Category::factory()->create(['name' => 'Categoria Cancelada XYZ']);
    $product = Product::factory()->create(['category_id' => $category->id]);

    $sale = Sale::factory()->create(['status' => SaleStatus::Cancelled]);
    SaleItem::factory()->create(['sale_id' => $sale->id, 'product_id' => $product->id]);

    Livewire::actingAs($user)
        ->test(ProfitByCategory::class)
        ->assertSet('chartDataArray.labels', fn ($labels) => ! in_array('Categoria Cancelada XYZ', $labels));
});

test('it gives gift revenue zero and includes the gift cost in category profit', function () {
    $user = User::factory()->create();
    $user->assignRole('admin');
    $category = Category::factory()->create(['name' => 'Cortesia Categoria XYZ']);
    $product = Product::factory()->create(['category_id' => $category->id]);

    $regularSale = Sale::query()->create([
        'status'          => SaleStatus::Paid,
        'total_amount'    => 100,
        'discount_amount' => 0,
        'payment_method'  => 'cash',
        'created_at'      => now(),
    ]);
    $regularSale->items()->create([
        'product_id' => $product->id,
        'subtotal'   => 100,
        'unit_cost'  => 60,
        'quantity'   => 1,
        'unit_price' => 100,
    ]);
    $giftSale = Sale::query()->create([
        'status'          => SaleStatus::Paid,
        'total_amount'    => 0,
        'discount_amount' => 0,
        'payment_method'  => 'cash',
        'is_gift'         => true,
        'created_at'      => now(),
    ]);
    $giftSale->items()->create([
        'product_id' => $product->id,
        'subtotal'   => 100,
        'unit_cost'  => 60,
        'quantity'   => 1,
        'unit_price' => 100,
    ]);

    Livewire::actingAs($user)
        ->test(ProfitByCategory::class)
        ->assertSet('chartDataArray.revenue', [100.0])
        ->assertSet('chartDataArray.profit', [-20.0]);
});

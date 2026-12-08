<?php

use App\Enums\SaleStatus;
use App\Livewire\Reports\MostProfitableProducts;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Livewire\Livewire;

use function Pest\Laravel\seed;

beforeEach(function () {
    seed(RolesAndPermissionsSeeder::class);
});

test('it counts gift units and subtracts their cost from product profit', function () {
    $user = User::factory()->create();
    $user->assignRole('admin');
    $product = Product::factory()->create(['name' => 'Water']);

    $paidSale = Sale::query()->create([
        'status'          => SaleStatus::Paid,
        'total_amount'    => 16,
        'discount_amount' => 0,
        'payment_method'  => 'cash',
        'created_at'      => now(),
    ]);
    $paidSale->items()->create([
        'product_id' => $product->id,
        'quantity'   => 1,
        'unit_price' => 16,
        'unit_cost'  => 10,
        'subtotal'   => 16,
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
        'quantity'   => 1,
        'unit_price' => 16,
        'unit_cost'  => 10,
        'subtotal'   => 16,
    ]);

    Livewire::actingAs($user)
        ->test(MostProfitableProducts::class)
        ->assertSet('chartDataArray.quantity', [2])
        ->assertSet('chartDataArray.profit', [-4.0])
        ->assertSet('chartDataArray.avg_margin', [-2.0]);
});

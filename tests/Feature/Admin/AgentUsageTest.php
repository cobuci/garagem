<?php

use App\Enums\Permission;
use App\Livewire\Admin\AgentUsage as AgentUsageAdmin;
use App\Models\AgentUsage;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

it('shows aggregated tokens and BRL spend by user to an admin', function () {
    $user = User::factory()->create();
    $user->assignRole('admin');
    $customer = User::factory()->create();

    AgentUsage::factory()->for($customer)->create([
        'conversation_id'  => '0123456789abcdef',
        'request_key'      => '1234567890abcdef',
        'reasoning_tokens' => 20,
    ]);
    AgentUsage::factory()->for($customer)->create([
        'conversation_id' => '0123456789abcdef',
        'request_key'     => 'abcdef1234567890',
    ]);

    Livewire::actingAs($user)
        ->test(AgentUsageAdmin::class)
        ->assertSee(__('admin.agent_usage.title'))
        ->assertSee('R$ 0,02')
        ->assertSee(__('admin.agent_usage.by_user'))
        ->assertSee($customer->name)
        ->assertSee('2.000')
        ->assertSee('2')
        ->assertDontSee('gemini-3.6-flash');
});

it('filters usage to the selected period', function () {
    $user = User::factory()->create();
    $user->assignRole('admin');
    $oldRequest = User::factory()->create();

    $makeUsage = function (User $owner, string $requestKey, string $createdAt): AgentUsage {
        return AgentUsage::factory()->for($owner)->create([
            'conversation_id'    => '0123456789abcdef',
            'request_key'        => $requestKey,
            'input_tokens'       => 500,
            'output_tokens'      => 100,
            'estimated_cost_usd' => 0.00075,
            'created_at'         => $createdAt,
            'updated_at'         => $createdAt,
        ]);
    };

    $makeUsage($oldRequest, 'abcdef1234567890', now()->subDays(40)->toDateTimeString());
    $makeUsage($oldRequest, 'fedcba0987654321', now()->subDays(2)->toDateTimeString());

    Livewire::actingAs($user)
        ->test(AgentUsageAdmin::class)
        ->set('period', 'all')
        ->assertSee('1.000')
        ->set('period', '7')
        ->assertSee('500')
        ->assertDontSee('1.000');
});

it('requires admin permission to view usage data', function () {
    $user = User::factory()->create();

    expect($user->can(Permission::ViewAdmin->value))->toBeFalse();

    $this->actingAs($user)
        ->get(route('admin.index', ['t' => 'ai_usage']))
        ->assertForbidden();
});

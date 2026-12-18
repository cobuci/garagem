<?php

use App\Ai\Agents\GaragemAssistant;
use App\Models\AgentUsage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Responses\Data\Meta;
use Laravel\Ai\Responses\Data\Usage;
use Laravel\Ai\Responses\TextResponse;

uses(RefreshDatabase::class);

it('records aggregate input and output usage with model pricing once per shared conversation turn', function () {
    $user = User::factory()->create();
    $response = new TextResponse(
        'Você vendeu R$ 120,00 neste mês.',
        new Usage(promptTokens: 900, completionTokens: 200, cacheReadInputTokens: 100, reasoningTokens: 20),
        new Meta('gemini', 'gemini-3.6-flash'),
    );
    GaragemAssistant::fake([$response]);

    $payload = [
        'content'     => 'Quanto vendi neste mês?',
        'request_key' => '1234567890abcdef',
    ];

    $this->actingAs($user)
        ->postJson(route('agent.conversations.send', ['id' => '0123456789abcdef']), $payload)
        ->assertOk();

    $usage = AgentUsage::query()->sole();

    expect($usage->user_id)->toBe($user->id)
        ->and($usage->conversation_id)->toBe('0123456789abcdef')
        ->and($usage->provider)->toBe('gemini')
        ->and($usage->model)->toBe('gemini-3.6-flash')
        ->and($usage->input_tokens)->toBe(1000)
        ->and($usage->output_tokens)->toBe(220)
        ->and($usage->reasoning_tokens)->toBe(20)
        ->and($usage->cache_read_input_tokens)->toBe(100)
        ->and((float) $usage->estimated_cost_usd)->toBe(0.0015075)
        ->and((float) $usage->usd_brl_rate)->toBe(5.7256)
        ->and((float) $usage->estimated_cost_brl)->toBe(0.008631342);

    $this->postJson(route('agent.conversations.send', ['id' => '0123456789abcdef']), $payload)
        ->assertOk();

    expect(AgentUsage::query()->count())->toBe(1);
});

it('stores usage with no estimated cost when the model has no configured price', function () {
    $user = User::factory()->create();
    GaragemAssistant::fake([new TextResponse(
        'Resposta.',
        new Usage(promptTokens: 80, completionTokens: 30),
        new Meta('other-provider', 'unlisted-model'),
    )]);

    $this->actingAs($user)
        ->postJson(route('agent.conversations.send', ['id' => '0123456789abcdef']), [
            'content'     => 'Olá',
            'request_key' => 'abcdef1234567890',
        ])
        ->assertOk();

    $usage = AgentUsage::query()->sole();

    expect($usage->model)->toBe('unlisted-model')
        ->and($usage->input_tokens)->toBe(80)
        ->and($usage->output_tokens)->toBe(30)
        ->and($usage->estimated_cost_usd)->toBeNull()
        ->and($usage->estimated_cost_brl)->toBeNull();
});

it('does not create a usage record when the provider request fails', function () {
    $user = User::factory()->create();
    GaragemAssistant::fake(fn () => throw new RuntimeException('Provider unavailable.'));

    $this->actingAs($user)
        ->postJson(route('agent.conversations.send', ['id' => '0123456789abcdef']), [
            'content'     => 'Olá',
            'request_key' => 'abcdef1234567890',
        ])
        ->assertStatus(503);

    expect(AgentUsage::query()->count())->toBe(0);
});

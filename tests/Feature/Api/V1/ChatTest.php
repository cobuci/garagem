<?php

use App\Ai\Agents\GaragemAssistant;
use App\Ai\Tools\CommercialSummary;
use App\Ai\Tools\CustomerInsights;
use App\Ai\Tools\ProductInsights;
use App\Ai\Tools\SalesAnalytics;
use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Support\Str;
use Laravel\Ai\Attributes\MaxSteps;
use Laravel\Ai\Attributes\MaxTokens;
use Laravel\Ai\Models\Conversation;
use Laravel\Ai\Models\ConversationMessage;
use Laravel\Ai\Responses\Data\ToolCall;
use Laravel\Ai\Tools\Request as ToolRequest;

beforeEach(function () {
    $this->url = '/api/v1/chat/0123456789abcdef';
    $this->payload = ['content' => 'Vendas ontem?', 'request_key' => '1234567890abcdef'];
});

it('requires login for all chat operations', function () {
    $this->getJson('/api/v1/chat')->assertUnauthorized();
    $this->getJson($this->url)->assertUnauthorized();
    $this->postJson($this->url, $this->payload)->assertUnauthorized();
});

it('instructs the agent to format answers for quick reading', function () {
    $instructions = app(GaragemAssistant::class)->instructions();

    expect($instructions)->toContain('Always answer in Brazilian Portuguese')
        ->toContain('Never infer individual transactions from averages')
        ->toContain('Carry those filters across follow-ups');
});

it('uses the configured provider and optional text model for the chat agent', function () {
    config([
        'ai.agents.garagem.provider' => 'gemini',
        'ai.agents.garagem.model'    => 'gemini-3.6-flash',
    ]);

    $agent = app(GaragemAssistant::class);

    expect($agent->provider())->toBe('gemini')
        ->and($agent->model())->toBe('gemini-3.6-flash');
});

it('caps chat context messages while allowing a smaller configured window', function () {
    $agent = app(GaragemAssistant::class);
    $method = new ReflectionMethod($agent, 'maxConversationMessages');

    config(['ai.agents.garagem.context_messages' => 100]);
    expect($method->invoke($agent))->toBe(10);

    config(['ai.agents.garagem.context_messages' => 8]);
    expect($method->invoke($agent))->toBe(8);

    config(['ai.agents.garagem.context_messages' => 1]);
    expect($method->invoke($agent))->toBe(2);
});

it('limits agent tool steps and response tokens to control runaway usage', function () {
    $steps = (new ReflectionClass(GaragemAssistant::class))->getAttributes(MaxSteps::class)[0]->newInstance();
    $tokens = (new ReflectionClass(GaragemAssistant::class))->getAttributes(MaxTokens::class)[0]->newInstance();

    expect($steps->value)->toBe(5)
        ->and($tokens->value)->toBe(12_000);
});

it('defaults the chat agent to Gemini 3.6 Flash', function () {
    expect(config('ai.agents.garagem.provider'))->toBe('gemini')
        ->and(config('ai.agents.garagem.model'))->toBe('gemini-3.6-flash');
});

it('uses the selected provider default when no text model override is configured', function () {
    config([
        'ai.agents.garagem.provider' => 'gemini',
        'ai.agents.garagem.model'    => null,
    ]);

    $agent = app(GaragemAssistant::class);

    expect($agent->provider())->toBe('gemini')
        ->and($agent->model())->toBeNull();
});

it('stores a private exchange once and resumes the conversation', function () {
    GaragemAssistant::fake(['Primeira resposta', 'Segunda resposta']);
    $this->actingAs(User::factory()->create(), 'sanctum');
    $this->postJson($this->url, $this->payload)->assertOk()->assertJsonPath('data.1.content', 'Primeira resposta');
    $this->postJson($this->url, $this->payload)->assertOk()->assertJsonCount(2, 'data');
    $this->postJson($this->url, ['content' => 'Outra pergunta'] + $this->payload)->assertConflict();
    $this->postJson($this->url, ['content' => 'E hoje?', 'request_key' => 'abcdefghijklmnop'])->assertOk()->assertJsonPath('data.1.content', 'Segunda resposta');
    $this->getJson($this->url)->assertOk()->assertJsonCount(4, 'data');
    $this->getJson('/api/v1/chat')->assertOk()->assertJsonCount(1, 'data');
    $this->actingAs(User::factory()->create(), 'sanctum');
    $this->getJson('/api/v1/chat')->assertJsonCount(0, 'data');
    $this->getJson($this->url)->assertNotFound();
    $this->postJson($this->url, $this->payload)->assertNotFound();
});

it('orders conversations by their latest message and returns its timestamp', function () {
    $user = User::factory()->create();
    $this->actingAs($user, 'sanctum');
    $now = now();
    $mostRecentConversation = Conversation::create([
        'id'               => 'mostrecentchat0001',
        'participant_type' => $user->getMorphClass(),
        'participant_id'   => $user->id,
        'title'            => 'Mensagem mais recente',
    ]);
    $olderConversation = Conversation::create([
        'id'               => 'oldermessagechat01',
        'participant_type' => $user->getMorphClass(),
        'participant_id'   => $user->id,
        'title'            => 'Mensagem mais antiga',
    ]);
    DB::table('agent_conversations')->where('id', $mostRecentConversation->id)->update(['updated_at' => $now->copy()->subDays(10)]);
    DB::table('agent_conversations')->where('id', $olderConversation->id)->update(['updated_at' => $now]);

    foreach ([
        [$mostRecentConversation, $now->copy()->subMinutes(5)],
        [$olderConversation, $now->copy()->subHours(2)],
    ] as [$conversation, $messageAt]) {
        ConversationMessage::create([
            'id'               => (string) Str::uuid7($messageAt),
            'conversation_id'  => $conversation->id,
            'participant_type' => $user->getMorphClass(),
            'participant_id'   => $user->id,
            'agent'            => GaragemAssistant::class,
            'role'             => 'assistant',
            'content'          => $conversation->title,
            'attachments'      => [],
            'tool_calls'       => [],
            'tool_results'     => [],
            'usage'            => [],
            'meta'             => [],
            'created_at'       => $messageAt,
            'updated_at'       => $messageAt,
        ]);
    }

    $this->getJson('/api/v1/chat')
        ->assertOk()
        ->assertJsonPath('data.0.id', $mostRecentConversation->id)
        ->assertJsonPath('data.1.id', $olderConversation->id)
        ->assertJsonPath('data.0.last_message_at', $now->copy()->subMinutes(5)->format('Y-m-d H:i:s'));
});

it('loads the latest 10 conversation messages first and older messages on following pages', function () {
    $user = User::factory()->create();
    $this->actingAs($user, 'sanctum');
    $conversation = Conversation::create([
        'id'               => '0123456789abcdef',
        'participant_type' => $user->getMorphClass(),
        'participant_id'   => $user->id,
        'title'            => 'Histórico extenso',
    ]);

    foreach (range(0, 24) as $index) {
        $messageTime = now()->addSeconds($index);
        ConversationMessage::create([
            'id'               => (string) Str::uuid7($messageTime),
            'conversation_id'  => $conversation->id,
            'participant_type' => $user->getMorphClass(),
            'participant_id'   => $user->id,
            'agent'            => GaragemAssistant::class,
            'role'             => $index % 2 === 0 ? 'user' : 'assistant',
            'content'          => "Mensagem {$index}",
            'attachments'      => [],
            'tool_calls'       => [],
            'tool_results'     => [],
            'usage'            => [],
            'meta'             => [],
        ]);
    }

    $latestPage = $this->getJson($this->url);
    $olderPage = $this->getJson($this->url . '?page=2');
    $oldestPage = $this->getJson($this->url . '?page=3');

    $latestPage->assertOk()->assertJsonCount(10, 'data')->assertJsonPath('data.0.content', 'Mensagem 24')->assertJsonPath('data.9.content', 'Mensagem 15');
    $olderPage->assertOk()->assertJsonCount(10, 'data')->assertJsonPath('data.0.content', 'Mensagem 14')->assertJsonPath('data.9.content', 'Mensagem 5');
    $oldestPage->assertOk()->assertJsonCount(5, 'data')->assertJsonPath('data.0.content', 'Mensagem 4')->assertJsonPath('data.4.content', 'Mensagem 0');
});

it('validates input and rolls back unavailable provider turns', function () {
    $this->actingAs(User::factory()->create(), 'sanctum');
    $this->postJson($this->url, [])->assertUnprocessable();
    GaragemAssistant::fake(fn () => throw new RuntimeException('unavailable'));
    $this->postJson($this->url, $this->payload)->assertServiceUnavailable();
    $this->getJson('/api/v1/chat')->assertJsonCount(0, 'data');
    $this->assertDatabaseCount('agent_conversation_messages', 0);
});

it('returns a readable fallback when the agent produces no final text', function () {
    $this->actingAs(User::factory()->create(), 'sanctum');
    GaragemAssistant::fake(['']);

    $response = $this->postJson($this->url, $this->payload)->assertOk();

    expect($response->json('data.1.role'))->toBe('assistant')
        ->and($response->json('data.1.content'))->toBe('Não consegui gerar uma resposta completa desta vez. Tente enviar a pergunta novamente.')
        ->and($response->json('data.1.content'))->not->toBe('');
});

it('explains when the agent ran tools but could not finish its answer', function () {
    app('db')->extend('chat_fixture', fn () => DB::connection());
    config(['database.connections.chat_reader' => ['driver' => 'chat_fixture']]);
    $this->actingAs(User::factory()->create(), 'sanctum');
    GaragemAssistant::fake([
        new ToolCall('tool-call-1', 'SalesAnalytics', ['query' => 'summary']),
        '',
    ]);

    $response = $this->postJson($this->url, $this->payload)->assertOk();

    expect($response->json('data.1.content'))
        ->toBe('Consultei os dados, mas não consegui montar a resposta final. Tente repetir a pergunta com um período mais específico.');
});

it('summarizes only matching commercial data', function () {
    // Share the test transaction so the tool can see the factories.
    app('db')->extend('chat_fixture', fn () => DB::connection());
    config(['database.connections.chat_reader' => ['driver' => 'chat_fixture']]);
    $tool = new CommercialSummary;
    $query = fn (array $args) => json_decode($tool->handle(new ToolRequest($args)), true);
    Sale::factory()->create(['status' => 'pending', 'net_amount' => 12.34]);
    Sale::factory()->create(['status' => 'cancelled', 'net_amount' => 20]);
    foreach (['receivables', 'latest_sale'] as $mode) {
        $historical = $query(['query' => $mode, 'start_date' => '2000-01-01', 'end_date' => '2000-01-01']);
        expect($historical)->toBe($mode === 'receivables' ? ['pending_cents' => 0] : ['found' => false]);
    }
    expect($query(['query' => 'receivables'])['pending_cents'])->toBe(1234);
    expect($query(['query' => 'sales', 'start_date' => today()->toDateString(), 'end_date' => today()->toDateString()])['pending_cents'])->toBe(1234);
    expect($query(['query' => 'sales', 'start_date' => '2000-01-01', 'end_date' => '2000-01-01'])['pending_cents'])->toBe(0);
    Product::factory()->create(['name' => 'Teste Estoque', 'stock_quantity' => 2]);
    expect($query(['query' => 'inventory', 'product' => 'Teste Estoque'])['products'][0]['stock'])->toBe(2);
    expect($tool->handle(new ToolRequest(['query' => 'sales'])))->toContain('Invalid query arguments');
});

it('counts gift orders separately, reports zero gift revenue and retains their cost', function () {
    app('db')->extend('chat_fixture', fn () => DB::connection());
    config(['database.connections.chat_reader' => ['driver' => 'chat_fixture']]);
    $product = Product::factory()->create();

    $paidSale = Sale::factory()->make(['status' => 'paid', 'total_amount' => 100, 'net_amount' => 100]);
    Sale::withoutEvents(fn () => $paidSale->save());
    SaleItem::query()->create(['sale_id' => $paidSale->id, 'product_id' => $product->id, 'quantity' => 1, 'unit_price' => 100, 'unit_cost' => 40, 'subtotal' => 100]);

    $giftSale = Sale::factory()->make(['status' => 'paid', 'is_gift' => true, 'total_amount' => 0, 'net_amount' => 0]);
    Sale::withoutEvents(fn () => $giftSale->save());
    SaleItem::query()->create(['sale_id' => $giftSale->id, 'product_id' => $product->id, 'quantity' => 1, 'unit_price' => 50, 'unit_cost' => 20, 'subtotal' => 50]);

    $summary = json_decode((new SalesAnalytics)->handle(new ToolRequest(['query' => 'summary'])), true);

    expect($summary['paid_sales']['orders'])->toBe(1)
        ->and($summary['paid_sales']['net_cents'])->toBe(10000)
        ->and($summary['paid_sales']['item_cost_cents'])->toBe(6000)
        ->and($summary['paid_sales']['estimated_gross_profit_cents'])->toBe(4000)
        ->and($summary['gift_orders'])->toBe(1)
        ->and($summary['active_sales']['orders'])->toBe(2);
});

it('returns the most recent non-cancelled sale with its items', function () {
    app('db')->extend('chat_fixture', fn () => DB::connection());
    config(['database.connections.chat_reader' => ['driver' => 'chat_fixture']]);

    $product = Product::factory()->create(['name' => 'Café especial']);
    $older = Sale::factory()->create(['status' => 'pending', 'created_at' => '2026-12-03 18:56:32']);
    $latest = Sale::factory()->create([
        'status'         => 'paid',
        'payment_method' => 'pix',
        'created_at'     => '2026-12-05 18:56:32',
        'net_amount'     => 45.90,
    ]);
    Sale::factory()->create(['status' => 'cancelled', 'created_at' => now()]);
    SaleItem::factory()->create([
        'sale_id'    => $latest->id,
        'product_id' => $product->id,
        'quantity'   => 2,
        'unit_price' => 25,
        'subtotal'   => 50,
    ]);

    $result = json_decode((new CommercialSummary)->handle(new ToolRequest(['query' => 'latest_sale'])), true);

    expect($result['found'])->toBeTrue()
        ->and($result['sale']['id'])->toBe($latest->id)
        ->and($result['sale']['id'])->not->toBe($older->id)
        ->and($result['sale']['net_cents'])->toBe(4590)
        ->and($result['sale']['date'])->toBe('05-12-2026 18:56')
        ->and($result['sale']['status'])->toBe('Paga')
        ->and($result['sale']['payment_method'])->toBe('Pix')
        ->and($result['sale']['items'])->toContain([
            'product'          => 'Café especial',
            'quantity'         => 2,
            'unit_price_cents' => 2500,
            'subtotal_cents'   => 5000,
        ]);
});

it('returns courtesy items with zero price and identifies the sale as a gift', function () {
    app('db')->extend('chat_fixture', fn () => DB::connection());
    config(['database.connections.chat_reader' => ['driver' => 'chat_fixture']]);
    $product = Product::factory()->create(['name' => 'Água Cortesia']);
    $giftSale = Sale::factory()->make([
        'status'       => 'paid',
        'is_gift'      => true,
        'total_amount' => 0,
        'net_amount'   => 0,
        'created_at'   => now(),
    ]);
    Sale::withoutEvents(fn () => $giftSale->save());
    SaleItem::query()->create([
        'sale_id'    => $giftSale->id,
        'product_id' => $product->id,
        'quantity'   => 2,
        'unit_price' => 16,
        'unit_cost'  => 8,
        'subtotal'   => 32,
    ]);

    $result = json_decode((new CommercialSummary)->handle(new ToolRequest(['query' => 'latest_sale'])), true);

    expect($result['sale']['status'])->toBe('Cortesia')
        ->and($result['sale']['is_gift'])->toBeTrue()
        ->and($result['sale']['items'][0]['quantity'])->toBe(2)
        ->and($result['sale']['items'][0]['unit_price_cents'])->toBe(0)
        ->and($result['sale']['items'][0]['subtotal_cents'])->toBe(0);
});

it('reports when no non-cancelled sale exists', function () {
    app('db')->extend('chat_fixture', fn () => DB::connection());
    config(['database.connections.chat_reader' => ['driver' => 'chat_fixture']]);
    Sale::factory()->create(['status' => 'cancelled']);

    expect(json_decode((new CommercialSummary)->handle(new ToolRequest(['query' => 'latest_sale'])), true))
        ->toBe(['found' => false]);
});

it('compares sales by calendar month across years and returns the ranking metric', function () {
    app('db')->extend('chat_fixture', fn () => DB::connection());
    config(['database.connections.chat_reader' => ['driver' => 'chat_fixture']]);

    Sale::factory()->create(['status' => 'paid', 'net_amount' => 150, 'created_at' => '2024-11-10 12:00:00']);
    Sale::factory()->create(['status' => 'paid', 'net_amount' => 100, 'created_at' => '2025-11-10 12:00:00']);
    Sale::factory()->create(['status' => 'paid', 'net_amount' => 200, 'created_at' => '2025-12-10 12:00:00']);

    $result = json_decode((new SalesAnalytics)->handle(new ToolRequest([
        'query'    => 'sales_by_month',
        'group_by' => 'month_of_year',
        'order_by' => 'value',
    ])), true);

    $invalid = (new SalesAnalytics)->handle(new ToolRequest([
        'query' => 'sales_by_month', 'start_date' => '2025-12-31', 'end_date' => '2025-01-01',
    ]));

    expect($result['months'][0]['month'])->toBe('Novembro')
        ->and($result['months'][0]['net_cents'])->toBe(25000)
        ->and($result['months'][0]['orders'])->toBe(2)
        ->and($result['group_by'])->toBe('month_of_year')
        ->and($invalid)->toContain('Invalid query arguments');

    $monthYear = json_decode((new SalesAnalytics)->handle(new ToolRequest([
        'query'      => 'sales_by_month',
        'group_by'   => 'month_year',
        'start_date' => '2024-11-01',
        'end_date'   => '2024-11-30',
    ])), true);

    expect($monthYear['months'][0]['period'])->toBe('Novembro/2024')
        ->and($monthYear['period']['start_date'])->toBe('01-11-2024')
        ->and($monthYear['period']['end_date'])->toBe('30-11-2024');
});

it('applies the requested limit to monthly sales rankings', function () {
    app('db')->extend('chat_fixture', fn () => DB::connection());
    config(['database.connections.chat_reader' => ['driver' => 'chat_fixture']]);
    Sale::factory()->create(['status' => 'paid', 'net_amount' => 200, 'created_at' => '2025-01-10 12:00:00']);
    Sale::factory()->create(['status' => 'paid', 'net_amount' => 100, 'created_at' => '2025-02-10 12:00:00']);

    $result = json_decode((new SalesAnalytics)->handle(new ToolRequest([
        'query'    => 'sales_by_month',
        'group_by' => 'month_year',
        'limit'    => 1,
    ])), true);

    expect($result['months'])->toHaveCount(1)
        ->and($result['months'][0]['period'])->toBe('Janeiro/2025');
});

it('provides bounded product details and stock searches', function () {
    app('db')->extend('chat_fixture', fn () => DB::connection());
    config(['database.connections.chat_reader' => ['driver' => 'chat_fixture']]);
    Product::factory()->create(['name' => 'Café do sítio', 'stock_quantity' => 2, 'unit_cost' => 10, 'sale_price' => 20]);

    $result = json_decode((new ProductInsights)->handle(new ToolRequest([
        'query' => 'search', 'product' => 'Café do sítio',
    ])), true);

    expect($result['products'])->toHaveCount(1)
        ->and($result['products'][0]['stock'])->toBe(2)
        ->and($result['products'][0]['estimated_margin_cents'])->toBe(1000)
        ->and((new ProductInsights)->handle(new ToolRequest(['query' => 'search', 'limit' => 100])))
        ->toContain('Invalid query arguments');
});

it('accepts English product query fields and returns localized expiration dates', function () {
    app('db')->extend('chat_fixture', fn () => DB::connection());
    config(['database.connections.chat_reader' => ['driver' => 'chat_fixture']]);
    $expirationDate = today()->addDays(3)->toDateString();
    Product::factory()->create([
        'name'            => 'Produto próximo do vencimento',
        'stock_quantity'  => 1,
        'expiration_date' => $expirationDate,
    ]);

    $lowStock = json_decode((new ProductInsights)->handle(new ToolRequest([
        'query'       => 'low_stock',
        'stock_below' => 1,
    ])), true);
    $expiring = json_decode((new ProductInsights)->handle(new ToolRequest([
        'query' => 'expiring',
        'days'  => 5,
    ])), true);

    foreach (['low_stock', 'expiring'] as $mode) {
        $filtered = (new ProductInsights)->handle(new ToolRequest(['query' => $mode, 'product' => 'absent-product']));
        expect(json_decode($filtered, true)['products'])->toBeEmpty();
    }

    expect($lowStock['products'])->toHaveCount(1)
        ->and($lowStock['products'][0]['stock'])->toBe(1)
        ->and($expiring['products'][0]['expiration_date'])->toBe(today()->addDays(3)->format('d-m-Y'));
});

it('uses English analytics parameters and readable payment method labels', function () {
    app('db')->extend('chat_fixture', fn () => DB::connection());
    config(['database.connections.chat_reader' => ['driver' => 'chat_fixture']]);
    Sale::factory()->create([
        'status'         => 'paid',
        'payment_method' => 'pix',
        'net_amount'     => 25,
        'created_at'     => today()->setTime(12, 0),
    ]);

    $result = json_decode((new SalesAnalytics)->handle(new ToolRequest([
        'query'      => 'sales_by_payment',
        'start_date' => today()->toDateString(),
        'end_date'   => today()->toDateString(),
    ])), true);

    expect($result['payment_methods'][0]['payment_method'])->toBe('Pix')
        ->and($result['payment_methods'][0]['net_cents'])->toBe(2500)
        ->and($result['period']['start_date'])->toBe(today()->format('d-m-Y'));
});

it('returns customer purchase insights without exposing contact details', function () {
    app('db')->extend('chat_fixture', fn () => DB::connection());
    config(['database.connections.chat_reader' => ['driver' => 'chat_fixture']]);
    $customer = Customer::factory()->create(['name' => 'Cliente de Teste']);
    Sale::factory()->create(['customer_id' => $customer->id, 'status' => 'paid', 'net_amount' => 79.90]);

    $result = json_decode((new CustomerInsights)->handle(new ToolRequest([
        'query' => 'search', 'customer' => 'Cliente de Teste',
    ])), true);
    $contact = json_decode((new CustomerInsights)->handle(new ToolRequest([
        'query' => 'history', 'customer' => 'Cliente de Teste', 'include_contact' => true,
    ])), true);

    expect($result['customers'])->toHaveCount(1)
        ->and($result['customers'][0]['name'])->toBe('Cliente de Teste')
        ->and($result['customers'][0]['paid_orders'])->toBe(1)
        ->and($result['customers'][0]['total_paid_cents'])->toBe(7990)
        ->and($result['customers'][0])->not->toHaveKeys(['phone', 'email', 'address'])
        ->and($contact['contact']['email'])->toBe($customer->email)
        ->and((new CustomerInsights)->handle(new ToolRequest([
            'query' => 'search', 'include_contact' => true,
        ])))->toContain('specific customer');
});

it('keeps courtesy sales out of customer purchase totals but shows them at zero in history', function () {
    app('db')->extend('chat_fixture', fn () => DB::connection());
    config(['database.connections.chat_reader' => ['driver' => 'chat_fixture']]);
    $customer = Customer::factory()->create(['name' => 'Cliente Cortesia']);
    $product = Product::factory()->create(['name' => 'Água Cortesia']);
    $giftSale = Sale::factory()->make([
        'customer_id' => $customer->id,
        'status'      => 'paid',
        'is_gift'     => true,
        'net_amount'  => 0,
        'created_at'  => now(),
    ]);
    Sale::withoutEvents(fn () => $giftSale->save());
    SaleItem::query()->create([
        'sale_id'    => $giftSale->id,
        'product_id' => $product->id,
        'quantity'   => 1,
        'unit_price' => 16,
        'unit_cost'  => 8,
        'subtotal'   => 16,
    ]);

    $search = json_decode((new CustomerInsights)->handle(new ToolRequest([
        'query' => 'search', 'customer' => 'Cliente Cortesia',
    ])), true);
    $history = json_decode((new CustomerInsights)->handle(new ToolRequest([
        'query' => 'history', 'customer' => 'Cliente Cortesia',
    ])), true);

    expect($search['customers'][0]['paid_orders'])->toBe(0)
        ->and($search['customers'][0]['total_paid_cents'])->toBe(0)
        ->and($history['purchases'][0]['status'])->toBe('Cortesia')
        ->and($history['purchases'][0]['value_cents'])->toBe(0)
        ->and($history['purchases'][0]['items'][0]['subtotal_cents'])->toBe(0);
});

it('explains product sales and returns a customers purchase history', function () {
    app('db')->extend('chat_fixture', fn () => DB::connection());
    config(['database.connections.chat_reader' => ['driver' => 'chat_fixture']]);
    $customer = Customer::factory()->create(['name' => 'Marina Compradora']);
    $product = Product::factory()->create(['name' => 'Chá da Serra']);
    $sale = Sale::factory()->make([
        'customer_id' => $customer->id,
        'status'      => 'paid',
        'net_amount'  => 45.90,
        'created_at'  => '2025-06-14 10:00:00',
    ]);
    Sale::withoutEvents(fn () => $sale->save());
    SaleItem::query()->create([
        'sale_id'    => $sale->id,
        'product_id' => $product->id,
        'quantity'   => 2,
        'unit_price' => 25,
        'unit_cost'  => 8,
        'subtotal'   => 50,
    ]);

    $byProduct = json_decode((new SalesAnalytics)->handle(new ToolRequest([
        'query' => 'sales_by_product', 'search' => 'Chá da Serra',
    ])), true);
    $byCustomer = json_decode((new SalesAnalytics)->handle(new ToolRequest([
        'query' => 'sales_by_customer', 'search' => 'Marina Compradora',
    ])), true);
    $history = json_decode((new CustomerInsights)->handle(new ToolRequest([
        'query' => 'history', 'customer' => 'Marina Compradora', 'start_date' => '2025-06-01', 'end_date' => '2025-06-30',
    ])), true);

    expect($byProduct['products'][0]['units_sold'])->toBe(2)
        ->and($byProduct['products'][0]['subtotal_cents'])->toBe(5000)
        ->and($byCustomer['customers'][0]['total_sales_cents'])->toBe(4590)
        ->and($history['found'])->toBeTrue()
        ->and($history['purchases'])->toHaveCount(1)
        ->and(collect($history['purchases'][0]['items'])->pluck('product'))->toContain('Chá da Serra');
});

it('returns exact pending customer totals and paginates the customer list', function () {
    app('db')->extend('chat_fixture', fn () => DB::connection());
    config(['database.connections.chat_reader' => ['driver' => 'chat_fixture']]);

    $firstCustomer = Customer::factory()->create(['name' => 'Ana Compradora']);
    $secondCustomer = Customer::factory()->create(['name' => 'Bia Compradora']);

    foreach ([
        [$firstCustomer, 50.25],
        [$secondCustomer, 25.50],
        [$secondCustomer, 10.00],
    ] as [$customer, $amount]) {
        $sale = Sale::factory()->make([
            'customer_id' => $customer->id,
            'status'      => 'pending',
            'is_gift'     => false,
            'net_amount'  => $amount,
        ]);
        Sale::withoutEvents(fn () => $sale->save());
    }

    $firstPage = json_decode((new SalesAnalytics)->handle(new ToolRequest([
        'query'  => 'sales_by_customer',
        'status' => 'pending',
        'limit'  => 1,
    ])), true);
    $secondPage = json_decode((new SalesAnalytics)->handle(new ToolRequest([
        'query'  => 'sales_by_customer',
        'status' => 'pending',
        'limit'  => 1,
        'page'   => 2,
    ])), true);

    expect($firstPage['summary'])->toBe([
        'total_customers'   => 2,
        'total_orders'      => 3,
        'total_sales_cents' => 8575,
    ])
        ->and($firstPage['has_more'])->toBeTrue()
        ->and($firstPage['next_page'])->toBe(2)
        ->and($firstPage['customers'])->toHaveCount(1)
        ->and($firstPage['customers'][0]['customer'])->toBe('Ana Compradora')
        ->and($secondPage['summary'])->toBe($firstPage['summary'])
        ->and($secondPage['has_more'])->toBeFalse()
        ->and($secondPage['next_page'])->toBeNull()
        ->and($secondPage['customers'])->toHaveCount(1)
        ->and($secondPage['customers'][0]['customer'])->toBe('Bia Compradora');
});

it('reports product quantities across paid, pending, gift and cancelled sales', function () {
    app('db')->extend('chat_fixture', fn () => DB::connection());
    config(['database.connections.chat_reader' => ['driver' => 'chat_fixture']]);
    $product = Product::factory()->create(['name' => 'Água 20L']);
    $otherProduct = Product::factory()->create(['name' => 'Refrigerante']);

    $createSaleWithProduct = function (array $saleAttributes, Product $saleProduct, int $quantity): void {
        $sale = Sale::factory()->make($saleAttributes);
        Sale::withoutEvents(fn () => $sale->save());
        SaleItem::query()->create([
            'sale_id'    => $sale->id,
            'product_id' => $saleProduct->id,
            'quantity'   => $quantity,
            'unit_price' => 10,
            'unit_cost'  => 5,
            'subtotal'   => $quantity * 10,
        ]);
    };

    $createSaleWithProduct(['status' => 'paid', 'created_at' => '2026-11-05 12:00:00'], $product, 92);
    $createSaleWithProduct(['status' => 'pending', 'created_at' => '2026-11-10 12:00:00'], $product, 12);
    $createSaleWithProduct(['status' => 'paid', 'is_gift' => true, 'created_at' => '2026-11-12 12:00:00'], $product, 3);
    $createSaleWithProduct(['status' => 'cancelled', 'created_at' => '2026-11-15 12:00:00'], $product, 7);
    $createSaleWithProduct(['status' => 'paid', 'created_at' => '2026-10-31 12:00:00'], $product, 100);
    $createSaleWithProduct(['status' => 'pending', 'created_at' => '2026-11-20 12:00:00'], $otherProduct, 50);

    $result = json_decode((new SalesAnalytics)->handle(new ToolRequest([
        'query'      => 'product_units_by_status',
        'search'     => 'Água 20L',
        'start_date' => '2026-11-01',
        'end_date'   => '2026-11-30',
    ])), true);

    $ranking = fn (array $filters) => json_decode((new SalesAnalytics)->handle(new ToolRequest([
        'query' => 'sales_by_product', 'search' => 'Água 20L', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30', ...$filters,
    ])), true)['products'][0];

    expect($ranking([])['units_sold'])->toBe(107)
        ->and($ranking([])['average_unit_price_cents'])->toBe(972)
        ->and($ranking(['status' => 'pending'])['units_sold'])->toBe(12)
        ->and($ranking(['status' => 'paid'])['units_sold'])->toBe(92)
        ->and($ranking(['status' => 'cancelled'])['units_sold'])->toBe(7)
        ->and($ranking(['status' => 'gift'])['subtotal_cents'])->toBe(0);

    expect($result['products'])->toHaveCount(1)
        ->and($result['products'][0]['paid_units'])->toBe(92)
        ->and($result['products'][0]['pending_units'])->toBe(12)
        ->and($result['products'][0]['gift_units'])->toBe(3)
        ->and($result['products'][0]['cancelled_units'])->toBe(7)
        ->and($result['products'][0]['active_units'])->toBe(107)
        ->and($result['products'][0]['orders'])->toBe(['paid' => 1, 'pending' => 1, 'gift' => 1, 'cancelled' => 1])
        ->and($result['period']['start_date'])->toBe('01-11-2026');
});

it('finds actual sale items by unit price with their date and buyer', function () {
    app('db')->extend('chat_fixture', fn () => DB::connection());
    config(['database.connections.chat_reader' => ['driver' => 'chat_fixture']]);
    $water = Product::factory()->create(['name' => 'Água 20L']);
    $buyer = Customer::factory()->create(['name' => 'Marina']);
    foreach ([['pending', 16.01], ['paid', 16], ['cancelled', 20], ['paid', 1]] as [$status, $price]) {
        $sale = Sale::factory()->make(['customer_id' => $buyer->id, 'status' => $status, 'created_at' => '2026-11-30 18:30:00']);
        Sale::withoutEvents(fn () => $sale->save());
        SaleItem::factory()->create(['sale_id' => $sale->id, 'product_id' => $water->id, 'quantity' => 2, 'unit_price' => $price]);
    }
    $args = ['query' => 'sale_item_details', 'search' => 'Água', 'start_date' => '2026-11-01', 'end_date' => '2026-11-30', 'price_comparison' => 'gt', 'unit_price_cents' => 1600];
    $run = fn (array $filters = []) => json_decode((new SalesAnalytics)->handle(new ToolRequest(array_replace($args, $filters))), true);
    $result = $run();
    expect($result['matching_orders'])->toBe(1)
        ->and($result['items'][0])->toMatchArray(['customer' => 'Marina', 'product' => 'Água 20L', 'date' => '30-11-2026 18:30', 'quantity' => 2, 'unit_price_cents' => 1601, 'status' => 'Pendente'])
        ->and($run(['price_comparison' => 'gte', 'limit' => 1]))->toMatchArray(['matching_orders' => 2, 'has_more' => true])
        ->and($run(['price_comparison' => 'gte', 'limit' => 1])['next_page'])->toBe(2)
        ->and($run(['price_comparison' => 'gte', 'limit' => 1, 'page' => 2]))->toMatchArray(['next_page' => null, 'matching_orders' => 2])
        ->and($run(['sale_id' => $result['items'][0]['sale_id']])['items'])->toBe($result['items'])
        ->and($run(['sale_id' => $result['items'][0]['sale_id'] + 100])['items'])->toBeEmpty()
        ->and($run(['unit_price_cents' => 1601])['items'])->toBeEmpty()
        ->and($run(['end_date' => '2026-11-29'])['matching_orders'])->toBe(0)
        ->and((new SalesAnalytics)->handle(new ToolRequest(['query' => 'sale_item_details', 'price_comparison' => 'gt'])))->toContain('Invalid query arguments');
});

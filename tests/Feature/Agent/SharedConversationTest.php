<?php

use App\Ai\Agents\GaragemAssistant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Messages\ToolResultMessage;
use Laravel\Ai\Responses\Data\ToolCall;

it('shares the same conversation context when alternating between web and mobile', function () {
    $user = User::factory()->create();
    $conversationId = 'sharedconversation00001';
    GaragemAssistant::fake(['Resposta do mobile.', 'Resposta do web.', 'Nova resposta do mobile.']);

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/v1/chat/{$conversationId}", [
            'content'     => 'Pergunta inicial no mobile',
            'request_key' => 'mobilekey00000001',
        ])
        ->assertOk();

    $this->actingAs($user)
        ->postJson(route('agent.conversations.send', ['id' => $conversationId]), [
            'content'     => 'Continuação no web',
            'request_key' => 'webkey00000000001',
        ])
        ->assertOk();

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/v1/chat/{$conversationId}", [
            'content'     => 'Última pergunta no mobile',
            'request_key' => 'mobilekey00000002',
        ])
        ->assertOk();

    $mobileHistory = $this->actingAs($user, 'sanctum')
        ->getJson("/api/v1/chat/{$conversationId}")
        ->assertOk()
        ->json('data');

    $webHistory = $this->actingAs($user)
        ->getJson(route('agent.conversations.show', ['id' => $conversationId]))
        ->assertOk()
        ->json('data');

    $expectedConversation = [
        'Pergunta inicial no mobile',
        'Resposta do mobile.',
        'Continuação no web',
        'Resposta do web.',
        'Última pergunta no mobile',
        'Nova resposta do mobile.',
    ];

    expect(array_column($mobileHistory, 'content'))->toBe(array_reverse($expectedConversation))
        ->and(array_column($webHistory, 'content'))->toBe(array_reverse($expectedConversation));

    $modelContext = GaragemAssistant::make()->continue($conversationId, $user)->messages();

    expect(collect($modelContext)->pluck('content')->all())->toBe($expectedConversation);
    $this->assertDatabaseCount('agent_conversation_messages', 6);
    expect(DB::table('agent_conversation_messages')->distinct()->pluck('agent')->all())
        ->toBe([GaragemAssistant::class]);
});

it('continues a shared mobile conversation after the web agent creates a PDF', function () {
    $user = User::factory()->create();
    $conversationId = 'pdfsharedconversation01';
    Storage::fake('local');
    GaragemAssistant::fake([
        new ToolCall('pdf-tool-call-0001', 'CreateBrandedReportPdf', [
            'title'    => 'Vendas solicitadas',
            'sections' => [[
                'title'      => 'Resumo',
                'paragraphs' => ['Relatório gerado com os dados solicitados.'],
            ]],
        ]),
        'O PDF está pronto para baixar.',
        'A conversa continua normalmente pelo mobile.',
    ]);

    $this->actingAs($user)
        ->postJson(route('agent.conversations.send', ['id' => $conversationId]), [
            'content'     => 'Gere um PDF com este resumo.',
            'request_key' => 'webpdfkey00000001',
        ])
        ->assertOk()
        ->assertJsonPath('data.1.content', 'O PDF está pronto para baixar.');

    expect(Storage::disk('local')->allFiles("agent-reports/{$user->id}"))->toHaveCount(1);

    $sharedContext = GaragemAssistant::make()->continue($conversationId, $user)->messages();
    expect(collect($sharedContext)->contains(fn ($message): bool => $message instanceof ToolResultMessage))->toBeTrue();

    $this->actingAs($user, 'sanctum')
        ->postJson("/api/v1/chat/{$conversationId}", [
            'content'     => 'Continue a conversa por aqui.',
            'request_key' => 'mobileafterpdf0001',
        ])
        ->assertOk()
        ->assertJsonPath('data.1.content', 'A conversa continua normalmente pelo mobile.');
});

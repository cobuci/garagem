<?php

use App\Ai\Agents\GaragemAssistant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Ai\Models\Conversation;

uses(RefreshDatabase::class);

it('renders the web agent for an authenticated user', function () {
    $user = User::factory()->create();

    $response = $this->actingAs($user)
        ->get(route('agent.index'));

    $response
        ->assertOk()
        ->assertSee(__('chat.agent_title'))
        ->assertSee(__('chat.welcome_title'))
        ->assertSee(__('chat.message_placeholder'))
        ->assertSee(__('chat.conversation_rename'))
        ->assertSee(__('chat.conversation_delete'))
        ->assertSee(__('chat.conversation_delete_confirm'))
        ->assertSee('data-toggle-history', escape: false)
        ->assertSee('data-new-chat', escape: false)
        ->assertDontSee('data-new-chat-secondary', escape: false)
        ->assertSee('h-dvh overflow-hidden')
        ->assertSee('data-messages class="min-h-0 flex-1 space-y-4 overflow-y-auto', escape: false)
        ->assertSee(route('agent.conversations.index'), escape: false);

    expect(substr_count((string) $response->getContent(), 'data-toggle-history'))->toBe(2);
});

it('requires authentication for the agent page and conversation endpoints', function () {
    $this->get(route('agent.index'))->assertRedirect(route('login'));
    $this->getJson(route('agent.conversations.index'))->assertUnauthorized();
    $this->postJson(route('agent.conversations.send', ['id' => '0123456789abcdef']), [])->assertUnauthorized();
});

it('shows only the signed-in user conversations and hides another users conversation', function () {
    $user = User::factory()->create();
    $otherUser = User::factory()->create();
    $conversation = fn (User $owner, string $id): Conversation => Conversation::create([
        'id'               => $id,
        'participant_type' => $owner->getMorphClass(),
        'participant_id'   => $owner->id,
        'title'            => $id,
    ]);
    $ownedConversation = $conversation($user, '0123456789abcdef');
    $otherConversation = $conversation($otherUser, 'fedcba9876543210');

    $this->actingAs($user)
        ->getJson(route('agent.conversations.index'))
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $ownedConversation->id);

    $this->getJson(route('agent.conversations.show', ['id' => $otherConversation->id]))
        ->assertNotFound();
});

it('sends a question from the web session and saves the agent response', function () {
    $user = User::factory()->create();
    GaragemAssistant::fake(['Você vendeu R$ 120,00 neste mês.']);

    $this->actingAs($user)
        ->postJson(route('agent.conversations.send', ['id' => '0123456789abcdef']), [
            'content'     => 'Quanto vendi neste mês?',
            'request_key' => '1234567890abcdef',
        ])
        ->assertOk()
        ->assertJsonPath('data.0.role', 'user')
        ->assertJsonPath('data.1.role', 'assistant')
        ->assertJsonPath('data.1.content', 'Você vendeu R$ 120,00 neste mês.');

    $this->assertDatabaseHas('agent_conversations', [
        'id'             => '0123456789abcdef',
        'participant_id' => $user->id,
    ]);
    $this->assertDatabaseHas('agent_conversation_messages', [
        'conversation_id' => '0123456789abcdef',
        'role'            => 'assistant',
        'content'         => 'Você vendeu R$ 120,00 neste mês.',
    ]);
});

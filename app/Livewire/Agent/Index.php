<?php

namespace App\Livewire\Agent;

use Illuminate\View\View;
use Livewire\Component;

class Index extends Component
{
    public function render(): View
    {
        $copy = collect([
            'history_empty',
            'history_saved',
            'new_conversation_title',
            'conversation_rename',
            'conversation_delete',
            'conversation_rename_title',
            'conversation_rename_help',
            'conversation_delete_title',
            'conversation_delete_help',
            'conversation_save',
            'conversation_delete_confirm',
            'conversation_rename_failed',
            'conversation_delete_failed',
            'cancel',
            'hide_conversations',
            'show_conversations',
            'history_load_error',
            'messages_load_error',
            'network_error',
            'server_error',
            'agent_unavailable',
            'rate_limited',
            'busy',
            'agent_thinking',
            'empty_response',
            'load_older_messages',
            'loading_older_messages',
            'paid',
            'pending',
            'cancelled',
            'gift',
            'credit_card',
            'debit_card',
            'money',
            'cash',
            'pix',
            'others',
            'voice_start',
            'voice_stop',
            'voice_prompt',
            'voice_processing_notice',
            'voice_unsupported',
            'voice_permission',
            'voice_language_unsupported',
            'voice_no_speech',
            'voice_network_error',
            'voice_error',
        ])->mapWithKeys(fn (string $key): array => [$key => __('chat.' . $key)]);

        return view('livewire.agent.index', ['agentCopy' => $copy]);
    }
}

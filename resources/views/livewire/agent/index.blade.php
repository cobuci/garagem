<div class="flex min-h-0 flex-1 flex-col overflow-hidden" data-agent-chat wire:ignore
    data-conversations-url="{{ route('agent.conversations.index') }}"
    data-conversation-url="{{ route('agent.conversations.show', ['id' => '__ID__']) }}"
    data-send-url="{{ route('agent.conversations.send', ['id' => '__ID__']) }}"
    data-csrf="{{ csrf_token() }}">
    <script type="application/json" data-agent-copy>@json($agentCopy)</script>
    <div class="mb-5 flex items-center gap-3">
        <div class="flex h-11 w-11 items-center justify-center rounded-2xl bg-indigo-100 text-indigo-600 dark:bg-indigo-500/15 dark:text-indigo-300">
            <x-icon name="sparkles" class="h-6 w-6" />
        </div>
        <div>
            <h1 class="text-2xl font-bold text-gray-900 dark:text-white">{{ __('chat.agent_title') }}</h1>
            <p class="text-sm text-gray-500 dark:text-gray-400">{{ __('chat.agent_subtitle') }}</p>
        </div>
    </div>

    <div class="flex min-h-0 flex-1 overflow-hidden rounded-2xl border border-gray-200 bg-white shadow-sm dark:border-gray-700 dark:bg-gray-800">
        <aside data-history-panel class="flex w-full shrink-0 flex-col border-r border-gray-200 dark:border-gray-700 lg:flex lg:w-80">
            <div class="flex items-center justify-between gap-3 border-b border-gray-200 p-4 dark:border-gray-700">
                <div>
                    <h2 class="font-semibold text-gray-900 dark:text-white">{{ __('chat.conversations') }}</h2>
                    <p class="mt-0.5 text-xs text-gray-500 dark:text-gray-400">{{ __('chat.history_subtitle') }}</p>
                </div>
                <button type="button" data-new-chat class="inline-flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-indigo-600 text-white transition hover:bg-indigo-500 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:ring-offset-gray-800" aria-label="{{ __('chat.new_conversation') }}" title="{{ __('chat.new_conversation') }}">
                    <x-icon name="pencil-square" class="h-5 w-5" />
                </button>
            </div>
            <div data-history-list class="min-h-0 flex-1 space-y-2 overflow-y-auto p-3" aria-live="polite">
                <p data-history-status class="px-3 py-5 text-center text-sm text-gray-500 dark:text-gray-400">{{ __('chat.loading_history') }}</p>
            </div>
            <button type="button" data-history-more class="hidden border-t border-gray-200 px-4 py-3 text-sm font-medium text-indigo-600 hover:bg-gray-50 dark:border-gray-700 dark:text-indigo-300 dark:hover:bg-gray-700/50">
                {{ __('chat.load_older_conversations') }}
            </button>
        </aside>

        <section data-chat-panel class="hidden min-w-0 flex-1 flex-col lg:flex">
            <header class="flex items-center gap-3 border-b border-gray-200 px-4 py-3 dark:border-gray-700 sm:px-6">
                <button type="button" data-back-to-history class="inline-flex h-9 w-9 shrink-0 items-center justify-center rounded-full text-gray-500 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-gray-700 lg:hidden" aria-label="{{ __('chat.back_to_conversations') }}">
                    <x-icon name="arrow-left" class="h-5 w-5" />
                </button>
                <div class="flex h-9 w-9 shrink-0 items-center justify-center rounded-xl bg-indigo-100 text-indigo-600 dark:bg-indigo-500/15 dark:text-indigo-300">
                    <x-icon name="sparkles" class="h-5 w-5" />
                </div>
                <div class="min-w-0 flex-1">
                    <h2 data-chat-title class="truncate font-semibold text-gray-900 dark:text-white">{{ __('chat.agent_title') }}</h2>
                </div>
                <button type="button" data-new-chat-secondary class="inline-flex items-center gap-2 rounded-xl border border-gray-200 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700">
                    <x-icon name="pencil-square" class="h-4 w-4" />
                    <span class="hidden sm:inline">{{ __('chat.new_conversation') }}</span>
                </button>
            </header>

            <div data-messages class="min-h-0 flex-1 space-y-4 overflow-y-auto px-4 py-5 sm:px-6" aria-live="polite">
                <div data-welcome class="mx-auto flex min-h-full max-w-2xl flex-col items-center justify-center py-8 text-center">
                    <div class="flex h-16 w-16 items-center justify-center rounded-3xl bg-indigo-100 text-indigo-600 dark:bg-indigo-500/15 dark:text-indigo-300">
                        <x-icon name="sparkles" class="h-8 w-8" />
                    </div>
                    <h3 class="mt-5 text-xl font-semibold text-gray-900 dark:text-white">{{ __('chat.welcome_title') }}</h3>
                    <p class="mt-2 max-w-md text-sm leading-6 text-gray-500 dark:text-gray-400">{{ __('chat.welcome_description') }}</p>
                    <div class="mt-6 grid w-full gap-2 sm:grid-cols-3">
                        @foreach(__('chat.quick_prompts') as $prompt)
                            <button type="button" data-quick-prompt="{{ $prompt }}" class="rounded-xl border border-gray-200 bg-gray-50 px-4 py-3 text-left text-sm text-gray-700 transition hover:border-indigo-300 hover:bg-indigo-50 dark:border-gray-700 dark:bg-gray-900/60 dark:text-gray-200 dark:hover:border-indigo-500/50 dark:hover:bg-indigo-500/10">{{ $prompt }}</button>
                        @endforeach
                    </div>
                </div>
            </div>

            <div data-error class="hidden border-t border-red-200 bg-red-50 px-4 py-3 text-sm text-red-700 dark:border-red-900/60 dark:bg-red-950/30 dark:text-red-300" role="alert"></div>
            <form data-composer class="border-t border-gray-200 p-3 dark:border-gray-700 sm:p-4">
                <label class="sr-only" for="agent-message">{{ __('chat.message_label') }}</label>
                <div data-voice-status hidden role="status" aria-live="polite" class="mx-auto mb-2 w-full max-w-4xl rounded-xl border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900/60 dark:bg-red-950/30 dark:text-red-200">
                    <p data-voice-transcript>{{ __('chat.voice_prompt') }}</p>
                    <p class="mt-1 text-xs text-red-600 dark:text-red-300">{{ __('chat.voice_processing_notice') }}</p>
                </div>
                <div class="mx-auto flex max-w-4xl items-end gap-2 rounded-2xl border border-gray-300 bg-white p-2 shadow-sm focus-within:border-indigo-400 focus-within:ring-2 focus-within:ring-indigo-500/20 dark:border-gray-600 dark:bg-gray-900">
                    <textarea id="agent-message" data-message-input rows="1" maxlength="4000" placeholder="{{ __('chat.message_placeholder') }}" class="max-h-40 min-h-11 flex-1 resize-none border-0 bg-transparent px-2 py-3 text-sm text-gray-900 outline-none ring-0 placeholder:text-gray-400 focus:border-0 focus:outline-none focus:ring-0 dark:text-white dark:placeholder:text-gray-500" required></textarea>
                    <button type="button" data-voice aria-pressed="false" class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-600 transition hover:bg-gray-200 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700 dark:ring-offset-gray-900" aria-label="{{ __('chat.voice_start') }}" title="{{ __('chat.voice_start') }}">
                        <svg data-voice-mic-icon xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" class="h-5 w-5" aria-hidden="true">
                            <rect x="9" y="2.5" width="6" height="12" rx="3" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M5.5 11.5a6.5 6.5 0 0 0 13 0M12 18v3.5m-4 0h8" />
                        </svg>
                        <svg data-voice-stop-icon xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor" class="hidden h-4 w-4" aria-hidden="true">
                            <rect x="5" y="5" width="14" height="14" rx="3" />
                        </svg>
                    </button>
                    <button type="submit" data-send class="inline-flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-indigo-600 text-white transition hover:bg-indigo-500 disabled:cursor-not-allowed disabled:opacity-50 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-indigo-500 focus-visible:ring-offset-2 dark:ring-offset-gray-900" aria-label="{{ __('chat.send_message') }}">
                        <x-icon name="arrow-up" class="h-5 w-5" />
                    </button>
                </div>
                <p class="mt-2 text-center text-xs text-gray-400 dark:text-gray-500">{{ __('chat.agent_disclaimer') }}</p>
            </form>
        </section>
    </div>
</div>

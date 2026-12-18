<div class="space-y-6">
    <div class="flex flex-col gap-4 sm:flex-row sm:items-start sm:justify-between">
        <div>
            <h2 class="text-xl font-semibold text-gray-900 dark:text-white">{{ __('admin.agent_usage.title') }}</h2>
            <p class="mt-1 text-sm text-gray-500 dark:text-gray-400">{{ __('admin.agent_usage.subtitle') }}</p>
        </div>
        <div class="flex flex-col gap-1 text-sm text-gray-600 dark:text-gray-300 sm:flex-row sm:items-center sm:gap-2">
            <span>{{ __('admin.agent_usage.period') }}</span>
            <x-select
                wire:model.live="period"
                :options="[
                    ['name' => __('admin.agent_usage.period_7'), 'id' => '7'],
                    ['name' => __('admin.agent_usage.period_30'), 'id' => '30'],
                    ['name' => __('admin.agent_usage.period_90'), 'id' => '90'],
                    ['name' => __('admin.agent_usage.period_all'), 'id' => 'all'],
                ]"
                option-label="name"
                option-value="id"
                :clearable="false"
                class="w-full sm:w-48"
            />
        </div>
    </div>

    <p class="rounded-md bg-blue-50 px-4 py-3 text-sm text-blue-800 dark:bg-blue-900/30 dark:text-blue-200">
        {{ __('admin.agent_usage.pricing_note', ['rate' => number_format($this->summary->usd_brl_rate, 4, ',', '.')]) }}
    </p>

    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ([
            ['label' => __('admin.agent_usage.requests'), 'value' => number_format($this->summary->requests, 0, ',', '.')],
            ['label' => __('admin.agent_usage.input_tokens'), 'value' => number_format($this->summary->input_tokens, 0, ',', '.')],
            ['label' => __('admin.agent_usage.output_tokens'), 'value' => number_format($this->summary->output_tokens, 0, ',', '.')],
            ['label' => __('admin.agent_usage.estimated_cost'), 'value' => 'R$ ' . number_format((float) $this->summary->total_cost_brl, 2, ',', '.')],
        ] as $card)
            <div class="rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-700 dark:bg-gray-800">
                <p class="text-sm text-gray-500 dark:text-gray-400">{{ $card['label'] }}</p>
                <p class="mt-2 text-2xl font-semibold text-gray-900 dark:text-white">{{ $card['value'] }}</p>
            </div>
        @endforeach
    </div>

    @if ($this->summary->unpriced_requests > 0)
        <p class="text-sm text-amber-700 dark:text-amber-300">{{ __('admin.agent_usage.unpriced_note', ['count' => $this->summary->unpriced_requests]) }}</p>
    @endif

    <section class="space-y-3">
        <h3 class="text-lg font-semibold text-gray-900 dark:text-white">{{ __('admin.agent_usage.by_user') }}</h3>
        <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-gray-700">
            <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-gray-700">
                <thead class="bg-gray-50 dark:bg-gray-900/50">
                    <tr>
                        <th class="px-4 py-3 text-left font-medium text-gray-600 dark:text-gray-300">{{ __('admin.agent_usage.user') }}</th>
                        <th class="px-4 py-3 text-right font-medium text-gray-600 dark:text-gray-300">{{ __('admin.agent_usage.requests') }}</th>
                        <th class="px-4 py-3 text-right font-medium text-gray-600 dark:text-gray-300">{{ __('admin.agent_usage.input_tokens') }}</th>
                        <th class="px-4 py-3 text-right font-medium text-gray-600 dark:text-gray-300">{{ __('admin.agent_usage.output_tokens') }}</th>
                        <th class="px-4 py-3 text-right font-medium text-gray-600 dark:text-gray-300">{{ __('admin.agent_usage.estimated_cost') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-200 bg-white dark:divide-gray-700 dark:bg-gray-800">
                    @forelse ($this->userTotals as $userTotal)
                        <tr>
                            <td class="px-4 py-3 text-gray-900 dark:text-white">{{ $userTotal->user_name ?? __('admin.agent_usage.user_removed') }}</td>
                            <td class="px-4 py-3 text-right text-gray-600 dark:text-gray-300">{{ number_format($userTotal->requests, 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right text-gray-600 dark:text-gray-300">{{ number_format($userTotal->input_tokens, 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right text-gray-600 dark:text-gray-300">{{ number_format($userTotal->output_tokens, 0, ',', '.') }}</td>
                            <td class="px-4 py-3 text-right text-gray-600 dark:text-gray-300">{{ $userTotal->estimated_cost_brl === null ? __('admin.agent_usage.no_price') : 'R$ ' . number_format((float) $userTotal->estimated_cost_brl, 2, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-6 text-center text-gray-500 dark:text-gray-400">{{ __('admin.agent_usage.empty') }}</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div>{{ $this->userTotals->links() }}</div>
    </section>
</div>

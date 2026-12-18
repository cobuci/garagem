<?php

namespace App\Actions\Agent;

use App\Models\AgentUsage;
use App\Models\User;
use DateTimeInterface;
use Illuminate\Support\Carbon;
use Laravel\Ai\Responses\AgentResponse;

class RecordAgentUsage
{
    /**
     * Record aggregate token usage for a completed agent turn.
     */
    public function handle(AgentResponse $response, User $user, string $conversationId, string $requestKey): AgentUsage
    {
        $uncachedInputTokens = $response->usage->promptTokens;
        $cacheReadTokens = $response->usage->cacheReadInputTokens;
        $inputTokens = $uncachedInputTokens + $cacheReadTokens;
        $outputTokens = $response->usage->completionTokens + $response->usage->reasoningTokens;
        $pricing = $this->pricingFor($response->meta->model, now());
        $estimatedCost = $pricing === null
            ? null
            : ((($uncachedInputTokens * $pricing['input_usd_per_million'])
                + ($cacheReadTokens * $pricing['cache_read_usd_per_million'])
                + ($outputTokens * $pricing['output_usd_per_million'])) / 1_000_000);
        $usdBrlRate = $estimatedCost === null ? null : (float) config('ai.agents.garagem.usd_brl_rate', 0);
        $estimatedCostBrl = $usdBrlRate !== null && $usdBrlRate > 0
            ? $estimatedCost * $usdBrlRate
            : null;

        return AgentUsage::query()->firstOrCreate(
            ['conversation_id' => $conversationId, 'request_key' => $requestKey],
            [
                'user_id'                         => $user->id,
                'provider'                        => (string) ($response->meta->provider ?? config('ai.agents.garagem.provider', 'unknown')),
                'model'                           => (string) ($response->meta->model ?? config('ai.agents.garagem.model', 'unknown')),
                'input_tokens'                    => $inputTokens,
                'output_tokens'                   => $outputTokens,
                'reasoning_tokens'                => $response->usage->reasoningTokens,
                'cache_read_input_tokens'         => $response->usage->cacheReadInputTokens,
                'cache_write_input_tokens'        => $response->usage->cacheWriteInputTokens,
                'input_rate_usd_per_million'      => $pricing['input_usd_per_million'] ?? null,
                'output_rate_usd_per_million'     => $pricing['output_usd_per_million'] ?? null,
                'cache_read_rate_usd_per_million' => $pricing['cache_read_usd_per_million'] ?? null,
                'estimated_cost_usd'              => $estimatedCost,
                'usd_brl_rate'                    => $usdBrlRate > 0 ? $usdBrlRate : null,
                'estimated_cost_brl'              => $estimatedCostBrl,
            ],
        );
    }

    /**
     * @return array{input_usd_per_million: float, output_usd_per_million: float, cache_read_usd_per_million: float}|null
     */
    private function pricingFor(?string $model, DateTimeInterface $date): ?array
    {
        $configuredPricing = config('ai.agents.garagem.pricing', []);
        $rates = collect($configuredPricing[$model] ?? [])
            ->filter(fn (array $rate): bool => Carbon::parse($rate['effective_from'])->lessThanOrEqualTo($date))
            ->sortBy('effective_from')
            ->last();

        if ($rates === null) {
            return null;
        }

        return [
            'input_usd_per_million'      => (float) $rates['input_usd_per_million'],
            'output_usd_per_million'     => (float) $rates['output_usd_per_million'],
            'cache_read_usd_per_million' => (float) $rates['cache_read_usd_per_million'],
        ];
    }
}

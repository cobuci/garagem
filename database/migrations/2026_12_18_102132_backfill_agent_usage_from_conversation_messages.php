<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        $messagesTable = config('ai.conversations.tables.messages', 'agent_conversation_messages');
        $conversationsTable = config('ai.conversations.tables.conversations', 'agent_conversations');

        if (! Schema::hasTable($messagesTable) || ! Schema::hasTable($conversationsTable) || ! Schema::hasColumn($messagesTable, 'request_key')) {
            return;
        }

        DB::table($messagesTable)
            ->where('role', 'assistant')
            ->whereNotNull('request_key')
            ->select(['conversation_id', 'request_key'])
            ->groupBy('conversation_id', 'request_key')
            ->orderBy('conversation_id')
            ->orderBy('request_key')
            ->chunk(100, function (Collection $turns) use ($messagesTable, $conversationsTable): void {
                $conversationIds = $turns->pluck('conversation_id')->unique();
                $requestKeys = $turns->pluck('request_key')->unique();
                $messages = DB::table($messagesTable)
                    ->where('role', 'assistant')
                    ->whereIn('conversation_id', $conversationIds)
                    ->whereIn('request_key', $requestKeys)
                    ->orderBy('created_at')
                    ->get(['conversation_id', 'request_key', 'usage', 'meta', 'created_at'])
                    ->groupBy(fn (object $message): string => $message->conversation_id . ':' . $message->request_key);
                $participants = DB::table($conversationsTable)
                    ->whereIn('id', $conversationIds)
                    ->where('participant_type', 'App\\Models\\User')
                    ->pluck('participant_id', 'id');
                $pricingByModel = config('ai.agents.garagem.pricing', []);
                $records = [];

                foreach ($turns as $turn) {
                    $turnMessages = $messages->get($turn->conversation_id . ':' . $turn->request_key, collect());

                    if ($turnMessages->isEmpty()) {
                        continue;
                    }

                    $usage = [
                        'prompt_tokens'            => 0,
                        'completion_tokens'        => 0,
                        'cache_read_input_tokens'  => 0,
                        'cache_write_input_tokens' => 0,
                        'reasoning_tokens'         => 0,
                    ];

                    foreach ($turnMessages as $message) {
                        $messageUsage = is_array($message->usage) ? $message->usage : json_decode($message->usage ?? '[]', true);

                        foreach ($usage as $key => $total) {
                            $usage[$key] += (int) ($messageUsage[$key] ?? 0);
                        }
                    }

                    $lastMessage = $turnMessages->last();
                    $meta = is_array($lastMessage->meta) ? $lastMessage->meta : json_decode($lastMessage->meta ?? '[]', true);
                    $model = (string) ($meta['model'] ?? config('ai.agents.garagem.model', 'unknown'));
                    $provider = (string) ($meta['provider'] ?? config('ai.agents.garagem.provider', 'unknown'));
                    $createdAt = Carbon::parse($lastMessage->created_at);
                    $rates = collect($pricingByModel[$model] ?? [])
                        ->filter(fn (array $rate): bool => Carbon::parse($rate['effective_from'])->lessThanOrEqualTo($createdAt))
                        ->sortBy('effective_from')
                        ->last();
                    $inputTokens = $usage['prompt_tokens'] + $usage['cache_read_input_tokens'];
                    $outputTokens = $usage['completion_tokens'] + $usage['reasoning_tokens'];
                    $estimatedCost = $rates === null
                        ? null
                        : ((($usage['prompt_tokens'] * $rates['input_usd_per_million'])
                            + ($usage['cache_read_input_tokens'] * $rates['cache_read_usd_per_million'])
                            + ($outputTokens * $rates['output_usd_per_million'])) / 1_000_000);

                    $records[] = [
                        'user_id'                         => $participants[$turn->conversation_id] ?? null,
                        'conversation_id'                 => $turn->conversation_id,
                        'request_key'                     => $turn->request_key,
                        'provider'                        => $provider,
                        'model'                           => $model,
                        'source'                          => 'backfill',
                        'input_tokens'                    => $inputTokens,
                        'output_tokens'                   => $outputTokens,
                        'reasoning_tokens'                => $usage['reasoning_tokens'],
                        'cache_read_input_tokens'         => $usage['cache_read_input_tokens'],
                        'cache_write_input_tokens'        => $usage['cache_write_input_tokens'],
                        'input_rate_usd_per_million'      => $rates['input_usd_per_million'] ?? null,
                        'output_rate_usd_per_million'     => $rates['output_usd_per_million'] ?? null,
                        'cache_read_rate_usd_per_million' => $rates['cache_read_usd_per_million'] ?? null,
                        'estimated_cost_usd'              => $estimatedCost,
                        'created_at'                      => $createdAt,
                        'updated_at'                      => $createdAt,
                    ];
                }

                if ($records !== []) {
                    DB::table('agent_usages')->insertOrIgnore($records);
                }
            });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        DB::table('agent_usages')->where('source', 'backfill')->delete();
    }
};

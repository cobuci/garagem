<?php

namespace Database\Factories;

use App\Models\AgentUsage;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<AgentUsage>
 */
class AgentUsageFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id'                         => User::factory(),
            'conversation_id'                 => Str::random(16),
            'request_key'                     => Str::random(16),
            'provider'                        => 'gemini',
            'model'                           => 'gemini-3.6-flash',
            'source'                          => 'live',
            'input_tokens'                    => 1000,
            'output_tokens'                   => 200,
            'reasoning_tokens'                => 0,
            'cache_read_input_tokens'         => 0,
            'cache_write_input_tokens'        => 0,
            'input_rate_usd_per_million'      => 0.75,
            'output_rate_usd_per_million'     => 3.75,
            'cache_read_rate_usd_per_million' => 0.075,
            'estimated_cost_usd'              => 0.0015,
            'usd_brl_rate'                    => 5.7256,
            'estimated_cost_brl'              => 0.0085884,
        ];
    }
}

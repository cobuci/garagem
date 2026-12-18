<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AgentUsage extends Model
{
    use HasFactory;

    /** @var array<int, string> */
    protected $fillable = [
        'user_id',
        'conversation_id',
        'request_key',
        'provider',
        'model',
        'source',
        'input_tokens',
        'output_tokens',
        'reasoning_tokens',
        'cache_read_input_tokens',
        'cache_write_input_tokens',
        'input_rate_usd_per_million',
        'output_rate_usd_per_million',
        'cache_read_rate_usd_per_million',
        'estimated_cost_usd',
        'usd_brl_rate',
        'estimated_cost_brl',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'input_tokens'                    => 'integer',
            'output_tokens'                   => 'integer',
            'reasoning_tokens'                => 'integer',
            'cache_read_input_tokens'         => 'integer',
            'cache_write_input_tokens'        => 'integer',
            'input_rate_usd_per_million'      => 'decimal:6',
            'output_rate_usd_per_million'     => 'decimal:6',
            'cache_read_rate_usd_per_million' => 'decimal:6',
            'estimated_cost_usd'              => 'decimal:9',
            'usd_brl_rate'                    => 'decimal:6',
            'estimated_cost_brl'              => 'decimal:9',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}

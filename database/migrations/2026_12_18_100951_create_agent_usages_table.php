<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('agent_usages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('conversation_id', 36)->nullable();
            $table->string('request_key', 36);
            $table->string('provider', 50);
            $table->string('model', 150);
            $table->string('source', 12)->default('live');
            $table->unsignedInteger('input_tokens');
            $table->unsignedInteger('output_tokens');
            $table->unsignedInteger('reasoning_tokens')->default(0);
            $table->unsignedInteger('cache_read_input_tokens')->default(0);
            $table->unsignedInteger('cache_write_input_tokens')->default(0);
            $table->decimal('input_rate_usd_per_million', 12, 6)->nullable();
            $table->decimal('output_rate_usd_per_million', 12, 6)->nullable();
            $table->decimal('cache_read_rate_usd_per_million', 12, 6)->nullable();
            $table->decimal('estimated_cost_usd', 14, 9)->nullable();
            $table->timestamps();

            $table->index(['created_at', 'model']);
            $table->index(['user_id', 'created_at']);
            $table->unique(['conversation_id', 'request_key']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('agent_usages');
    }
};

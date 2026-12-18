<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('agent_usages', function (Blueprint $table) {
            $table->decimal('usd_brl_rate', 12, 6)->nullable()->after('estimated_cost_usd');
            $table->decimal('estimated_cost_brl', 14, 9)->nullable()->after('usd_brl_rate');
        });

        $usdBrlRate = (float) config('ai.agents.garagem.usd_brl_rate', 0);

        if ($usdBrlRate > 0) {
            DB::statement(
                'UPDATE agent_usages SET usd_brl_rate = ?, estimated_cost_brl = ROUND(estimated_cost_usd * ?, 9) WHERE estimated_cost_usd IS NOT NULL',
                [$usdBrlRate, $usdBrlRate],
            );
        }
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('agent_usages', function (Blueprint $table) {
            $table->dropColumn(['usd_brl_rate', 'estimated_cost_brl']);
        });
    }
};

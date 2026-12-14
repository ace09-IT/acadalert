<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('risk_scores')) {
            return;
        }

        Schema::table('risk_scores', function (Blueprint $table) {
            if (!Schema::hasColumn('risk_scores', 'financial_status')) {
                $table->string('financial_status', 20)->nullable()->after('ai_risk_level');
            }

            if (!Schema::hasColumn('risk_scores', 'financial_balance')) {
                $table->decimal('financial_balance', 10, 2)->nullable()->after('financial_status');
            }

            if (!Schema::hasColumn('risk_scores', 'financial_snapshot')) {
                $table->json('financial_snapshot')->nullable()->after('financial_balance');
            }

            if (!Schema::hasColumn('risk_scores', 'ai_explanation')) {
                $table->text('ai_explanation')->nullable()->after('financial_snapshot');
            }
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('risk_scores')) {
            return;
        }

        Schema::table('risk_scores', function (Blueprint $table) {
            $columns = array_values(array_filter([
                'financial_status',
                'financial_balance',
                'financial_snapshot',
                'ai_explanation',
            ], fn (string $column) => Schema::hasColumn('risk_scores', $column)));

            if ($columns !== []) {
                $table->dropColumn($columns);
            }
        });
    }
};
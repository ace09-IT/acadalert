<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('case_sessions') || Schema::hasColumn('case_sessions', 'intervention_type')) {
            return;
        }

        Schema::table('case_sessions', function (Blueprint $table) {
            // Academic / Attendance / Financial / Behavioral / Other.
            // Nullable so every historical session remains valid.
            $table->string('intervention_type', 20)->nullable()->after('session_type');
        });
    }

    public function down(): void
    {
        if (!Schema::hasTable('case_sessions') || !Schema::hasColumn('case_sessions', 'intervention_type')) {
            return;
        }

        Schema::table('case_sessions', function (Blueprint $table) {
            $table->dropColumn('intervention_type');
        });
    }
};
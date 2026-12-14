<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected const ENUM_VALUES = [
        'high_risk',
        'consecutive_high_risk',
        'low_attendance',
        'failing_grade',
        'attendance_warning',
        'attendance_drop',
        'counselor_update',
        'counselor_action',
        'status_update',
        'priority_update',
        'case_resolved',
        'case_reopened',
        'financial_risk',
    ];

    public function up(): void
    {
        // Only MySQL needs the enum widened. SQLite stores it as TEXT, so the
        // new value already works there.
        if (!Schema::hasTable('flags') || DB::getDriverName() !== 'mysql') {
            return;
        }

        DB::statement($this->enumStatement(self::ENUM_VALUES));
    }

    public function down(): void
    {
        if (!Schema::hasTable('flags') || DB::getDriverName() !== 'mysql') {
            return;
        }

        // MySQL strict mode refuses to narrow an enum while rows still carry the
        // removed value, so purge them first.
        DB::table('flags')->where('flag_type', 'financial_risk')->delete();

        DB::statement($this->enumStatement(array_values(array_diff(
            self::ENUM_VALUES,
            ['financial_risk']
        ))));
    }

    /**
     * @param  array<int, string>  $values
     */
    protected function enumStatement(array $values): string
    {
        $quoted = implode(',', array_map(
            fn (string $value) => "'" . str_replace("'", "''", $value) . "'",
            $values
        ));

        return "ALTER TABLE flags MODIFY COLUMN flag_type ENUM({$quoted})";
    }
};
<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PaymentScheduleSeeder extends Seeder
{
    public function run(): void
    {
        $periods = [
            ['period' => 'Prelim', 'order' => 1, 'due' => '2026-05-21', 'weight' => 25.00],
            ['period' => 'Midterm', 'order' => 2, 'due' => '2026-06-20', 'weight' => 25.00],
            ['period' => 'Semi-Final', 'order' => 3, 'due' => '2026-07-20', 'weight' => 25.00],
            ['period' => 'Finals', 'order' => 4, 'due' => '2026-08-19', 'weight' => 25.00],
        ];

        foreach ($periods as $period) {
            DB::table('payment_schedule')->updateOrInsert(
                [
                    'school_year' => '2024-2025',
                    'semester' => '1st',
                    'installment_period' => $period['period'],
                ],
                [
                    'installment_order' => $period['order'],
                    'due_date' => $period['due'],
                    'amount_weight' => $period['weight'],
                    'created_at' => now(),
                    'updated_at' => now(),
                ]
            );
        }

        $this->command->info('Payment schedule seeded for 2024-2025 1st semester.');
    }
}
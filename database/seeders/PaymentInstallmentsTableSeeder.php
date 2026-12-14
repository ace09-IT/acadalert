<?php

namespace Database\Seeders;

use App\Services\PaymentInstallmentService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PaymentInstallmentsTableSeeder extends Seeder
{
    public function run(): void
    {
        if (!Schema::hasTable('payment_installments')) {
            return;
        }

        Schema::disableForeignKeyConstraints();
        DB::table('payment_installments')->truncate();
        Schema::enableForeignKeyConstraints();

        $service = app(PaymentInstallmentService::class);
        $periodCount = count($service->periods());
        $count = 0;

        DB::table('payments')
            ->where('fee_type', 'Tuition')
            ->orderBy('id')
            ->chunkById(200, function ($payments) use ($service, $periodCount, &$count) {
                $rows = [];

                foreach ($payments as $payment) {
                    foreach ($service->buildForPayment($payment) as $index => $row) {
                        $row['id'] = (($payment->id - 1) * $periodCount) + ($index + 1);
                        $row['created_at'] = now();
                        $row['updated_at'] = now();
                        unset($row['balance']);

                        $rows[] = $row;
                    }
                }

                if ($rows !== []) {
                    DB::table('payment_installments')->insert($rows);
                    $count += count($rows);
                }
            });

        $this->command->info("$count payment installments seeded successfully.");
    }
}
<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PaymentHistoryTableSeeder extends Seeder
{
    public function run(): void
    {
        Schema::disableForeignKeyConstraints();
        DB::table('payment_history')->truncate();
        
        $hasInstallments = Schema::hasTable('payment_installments')
            && DB::table('payment_installments')->where('paid_amount', '>', 0)->exists();

        $hasInstallmentColumn = Schema::hasColumn('payment_history', 'payment_installment_id');

        $historyCount = 0;

        if ($hasInstallments) {
            $installments = DB::table('payment_installments')
                ->where('paid_amount', '>', 0)
                ->orderBy('payment_id')
                ->orderBy('installment_order')
                ->get();

            foreach ($installments as $installment) {
                $row = [
                    'payment_id' => $installment->payment_id,
                    'action' => 'Payment Received',
                    'old_status' => 'Unpaid',
                    'new_status' => $installment->status,
                    'amount_changed' => $installment->paid_amount,
                    'performed_by' => 1,
                    'notes' => 'Payment recorded for ' . $installment->installment_period . ' installment',
                    'created_at' => $installment->last_payment_date ?? now(),
                    'updated_at' => now(),
                ];

                if ($hasInstallmentColumn) {
                    $row['payment_installment_id'] = $installment->id;
                }

                DB::table('payment_history')->insert($row);
                $historyCount++;
            }
        } else {
            $payments = DB::table('payments')->where('paid_amount', '>', 0)->get();

            foreach ($payments as $payment) {
                DB::table('payment_history')->insert([
                    'payment_id' => $payment->id,
                    'action' => 'Payment Received',
                    'old_status' => 'Unpaid',
                    'new_status' => $payment->status,
                    'amount_changed' => $payment->paid_amount,
                    'performed_by' => 1,
                    'notes' => 'Payment recorded',
                    'created_at' => $payment->last_payment_date ?? now(),
                    'updated_at' => now(),
                ]);
                $historyCount++;
            }
        }
        
        Schema::enableForeignKeyConstraints();
        $this->command->info("$historyCount payment history records seeded successfully.");
    }
}
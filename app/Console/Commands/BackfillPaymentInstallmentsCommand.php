<?php

namespace App\Console\Commands;

use App\Services\PaymentInstallmentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class BackfillPaymentInstallmentsCommand extends Command
{
    protected $signature = 'payments:backfill-installments
        {--dry-run : Build and report the rows without inserting them}
        {--fresh : Delete existing installment rows before rebuilding}
        {--export= : Optional JSON output path (defaults to storage/app/payment_installments.json)}
        {--chunk=200 : Parent payments processed per chunk}';

    protected $description = 'Split semester payment ledgers into four tuition installments (Prelim, Midterm, Semi-Final, Finals).';

    public function handle(PaymentInstallmentService $installments): int
    {
        if (!Schema::hasTable('payment_installments')) {
            $this->error('The payment_installments table does not exist. Run php artisan migrate first.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $chunkSize = max(1, (int) $this->option('chunk'));
        $exportPath = (string) ($this->option('export') ?: 'payment_installments.json');

        if ($this->option('fresh') && !$dryRun) {
            DB::table('payment_installments')->delete();
            $this->warn('Existing installment rows deleted (--fresh).');
        }

        $periods = $installments->periods();
        $periodCount = count($periods);

        $parents = 0;
        $created = 0;
        $skipped = 0;
        $exportRows = [];

        DB::table('payments')
            ->where('fee_type', 'Tuition')
            ->orderBy('id')
            ->chunkById($chunkSize, function ($payments) use (
                $installments,
                $periods,
                $periodCount,
                $dryRun,
                &$parents,
                &$created,
                &$skipped,
                &$exportRows
            ) {
                $paymentIds = $payments->pluck('id')->map(fn ($id) => (int) $id)->all();

                $existingCounts = DB::table('payment_installments')
                    ->whereIn('payment_id', $paymentIds)
                    ->select('payment_id', DB::raw('COUNT(*) as aggregate'))
                    ->groupBy('payment_id')
                    ->pluck('aggregate', 'payment_id')
                    ->map(fn ($count) => (int) $count)
                    ->all();

                $rowsToInsert = [];

                foreach ($payments as $payment) {
                    $parents++;

                    $existing = $existingCounts[(int) $payment->id] ?? 0;

                    if ($existing >= $periodCount) {
                        $skipped++;
                        continue;
                    }

                    if ($existing > 0) {
                        // Never create a partial/duplicate plan. A partial row set
                        // is reported and left untouched for manual review.
                        $skipped++;
                        $this->warn("Skipping payment {$payment->id}: {$existing} installment row(s) already exist.");
                        continue;
                    }

                    $built = $installments->buildForPayment($payment);

                    foreach ($built as $index => $row) {
                        $row['id'] = (($payment->id - 1) * $periodCount) + ($index + 1);
                        $row['created_at'] = now();
                        $row['updated_at'] = now();

                        $exportRows[] = $row;

                        $insert = $row;
                        unset($insert['balance']); // MySQL generated column.
                        $rowsToInsert[] = $insert;
                    }
                }

                if (!$dryRun && $rowsToInsert !== []) {
                    DB::table('payment_installments')->insert($rowsToInsert);
                }

                $created += count($rowsToInsert);
            });

        $fullExportPath = str_starts_with($exportPath, DIRECTORY_SEPARATOR)
            || preg_match('/^[A-Za-z]:[\\\\\\/]/', $exportPath)
                ? $exportPath
                : storage_path('app/' . ltrim($exportPath, '/\\'));

        if (!is_dir(dirname($fullExportPath))) {
            @mkdir(dirname($fullExportPath), 0755, true);
        }

        file_put_contents(
            $fullExportPath,
            json_encode($exportRows, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)
        );

        $localCount = DB::table('payment_installments')->count();
        $localAmount = (float) DB::table('payment_installments')->sum('amount');
        $localPaid = (float) DB::table('payment_installments')->sum('paid_amount');
        $parentAmount = (float) DB::table('payments')->where('fee_type', 'Tuition')->sum('amount');
        $parentPaid = (float) DB::table('payments')->where('fee_type', 'Tuition')->sum('paid_amount');

        $this->newLine();
        $this->table(
            ['Metric', 'Value'],
            [
                ['Parents scanned', $parents],
                ['Installments built', $created],
                ['Parents skipped', $skipped],
                ['Rows in table', $localCount],
                ['Installment amount total', number_format($localAmount, 2)],
                ['Parent amount total', number_format($parentAmount, 2)],
                ['Installment paid total', number_format($localPaid, 2)],
                ['Parent paid total', number_format($parentPaid, 2)],
                ['Export', $exportPath],
                ['Mode', $dryRun ? 'DRY RUN (no inserts)' : 'APPLIED'],
            ]
        );

        if (!$dryRun) {
            if (abs($localAmount - $parentAmount) > 0.01 || abs($localPaid - $parentPaid) > 0.01) {
                $this->error('Integrity check failed: installment totals do not match the parent ledger.');

                return self::FAILURE;
            }

            $this->info('Integrity check passed: installment totals match the parent ledger.');
        }

        return self::SUCCESS;
    }
}
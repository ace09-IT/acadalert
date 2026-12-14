<?php

namespace App\Services;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Builds the four tuition installments for a semester payment ledger.
 *
 * This service is deliberately payment-only. The academic calendar still has
 * three grading periods (Prelim / Midterm / Finals); "Semi-Final" exists only
 * here as a payment milestone.
 */
class PaymentInstallmentService
{
    /** @return array<int, string> */
    public function periods(): array
    {
        $periods = config('payments.installment_periods', ['Prelim', 'Midterm', 'Semi-Final', 'Finals']);

        return is_array($periods) && $periods !== []
            ? array_values($periods)
            : ['Prelim', 'Midterm', 'Semi-Final', 'Finals'];
    }

    /** @return array<int, float> */
    public function defaultWeights(): array
    {
        $weights = config('payments.installment_weights', [25, 25, 25, 25]);

        if (!is_array($weights) || count($weights) !== count($this->periods())) {
            $weights = array_fill(0, count($this->periods()), 25);
        }

        return array_map(fn ($weight) => (float) $weight, array_values($weights));
    }

    /**
     * Build the four installment rows for one parent payment.
     *
     * The existing paid amount is distributed oldest-first, so the four rows
     * always preserve the parent totals exactly (amount, paid, balance).
     *
     * @return array<int, array<string, mixed>>
     */
    public function buildForPayment(object $payment, ?Carbon $today = null): array
    {
        $today = ($today ?? Carbon::now())->copy()->startOfDay();
        $periods = $this->periods();

        $schedule = $this->scheduleRows(
            (string) ($payment->school_year ?? ''),
            (string) ($payment->semester ?? '')
        );

        $weights = $this->defaultWeights();
        foreach ($periods as $index => $period) {
            if (isset($schedule[$period]['amount_weight'])) {
                $weights[$index] = (float) $schedule[$period]['amount_weight'];
            }
        }

        $amounts = $this->splitAmount((float) ($payment->amount ?? 0), $weights);
        $paidAmounts = $this->distributePaid((float) ($payment->paid_amount ?? 0), $amounts);

        $firstOpen = count($periods);
        foreach ($amounts as $index => $amount) {
            if (($paidAmounts[$index] + 0.01) < $amount) {
                $firstOpen = $index;
                break;
            }
        }

        $anchor = !empty($payment->due_date)
            ? Carbon::parse((string) $payment->due_date)->startOfDay()
            : $today->copy();

        $reference = $firstOpen < count($periods) ? $firstOpen : count($periods) - 1;
        $interval = (int) config('payments.due_interval_days', 30);

        $rows = [];

        foreach ($periods as $index => $period) {
            $amount = round($amounts[$index], 2);
            $paid = round($paidAmounts[$index], 2);
            $balance = round($amount - $paid, 2);

            // Legacy evidence wins: the first open installment keeps the
            // parent's due date, so the aggregate status / days-overdue do not
            // change when the single row is split into four.
            if (!empty($schedule[$period]['due_date']) && $firstOpen === count($periods)) {
                $dueDate = Carbon::parse((string) $schedule[$period]['due_date'])->startOfDay();
            } else {
                $dueDate = $anchor->copy()->addDays(($index - $reference) * $interval);
            }

            $rows[] = [
                'payment_id' => (int) ($payment->id ?? 0),
                'student_id' => (int) ($payment->student_id ?? 0),
                'school_year' => (string) ($payment->school_year ?? ''),
                'semester' => (string) ($payment->semester ?? ''),
                'fee_type' => (string) ($payment->fee_type ?? 'Tuition'),
                'installment_period' => $period,
                'installment_order' => $index + 1,
                'amount' => $amount,
                'paid_amount' => $paid,
                'balance' => $balance,
                'due_date' => $dueDate->toDateString(),
                'last_payment_date' => $paid > 0.01
                    ? (!empty($payment->last_payment_date)
                        ? Carbon::parse((string) $payment->last_payment_date)->toDateString()
                        : null)
                    : null,
                'status' => $this->statusFor($amount, $paid, $dueDate->toDateString(), $today),
                'updated_by' => (int) ($payment->updated_by ?? 1),
            ];
        }

        return $rows;
    }

    /**
     * Payment-schedule rows keyed by installment period.
     *
     * @return array<string, array<string, mixed>>
     */
    public function scheduleRows(string $schoolYear, string $semester): array
    {
        try {
            return DB::table('payment_schedule')
                ->where('school_year', $schoolYear)
                ->where('semester', $semester)
                ->get()
                ->keyBy('installment_period')
                ->map(fn ($row) => (array) $row)
                ->all();
        } catch (Throwable $e) {
            return [];
        }
    }

    /**
     * Split one total across the weighted periods. The rounding remainder is
     * assigned to the final installment so the sum is exact.
     *
     * @param  array<int, float>  $weights
     * @return array<int, float>
     */
    public function splitAmount(float $total, array $weights): array
    {
        $total = round(max(0, $total), 2);
        $weights = array_values(array_map(fn ($weight) => max(0, (float) $weight), $weights));

        if ($weights === [] || array_sum($weights) <= 0) {
            $weights = array_fill(0, count($this->periods()), 25);
        }

        $weightTotal = array_sum($weights);
        $amounts = [];
        $allocated = 0.0;

        foreach ($weights as $index => $weight) {
            if ($index === count($weights) - 1) {
                $amounts[$index] = round($total - $allocated, 2);
            } else {
                $amounts[$index] = round(($total * $weight) / $weightTotal, 2);
                $allocated += $amounts[$index];
            }
        }

        $last = count($amounts) - 1;
        if ($last >= 0 && $amounts[$last] < 0) {
            $amounts[$last] = 0.0;
        }

        return $amounts;
    }

    /**
     * Distribute the parent paid amount oldest-first.
     *
     * @param  array<int, float>  $amounts
     * @return array<int, float>
     */
    public function distributePaid(float $paid, array $amounts): array
    {
        $remaining = round(max(0, $paid), 2);
        $result = [];

        foreach ($amounts as $amount) {
            $applied = min($remaining, max(0, $amount));
            $result[] = round($applied, 2);
            $remaining = round($remaining - $applied, 2);
        }

        // Preserve a legacy overpayment exactly: carry the remainder onto the
        // final installment (its balance becomes a credit). Dropping it would
        // silently break the parent/installment totals.
        if ($remaining > 0 && $result !== []) {
            $last = count($result) - 1;
            $result[$last] = round($result[$last] + $remaining, 2);
        }

        return $result;
    }

    public function statusFor(float $amount, float $paid, ?string $dueDate, ?Carbon $today = null): string
    {
        $today = ($today ?? Carbon::now())->copy()->startOfDay();
        $balance = round($amount - $paid, 2);

        if ($balance <= 0.01) {
            return 'Paid';
        }

        if ($dueDate !== null && trim($dueDate) !== '') {
            try {
                if (Carbon::parse($dueDate)->startOfDay()->lt($today)) {
                    return 'Overdue';
                }
            } catch (Throwable $e) {
                // A malformed date is treated as not-yet-due.
            }
        }

        return $paid > 0.01 ? 'Partial' : 'Unpaid';
    }

    /**
     * Derived permit state (never stored): Cleared / Blocked / Partial / Pending.
     *
     * @param  array<string, mixed>  $installment
     */
    public function permitStatus(array $installment, ?Carbon $today = null): string
    {
        $today = ($today ?? Carbon::now())->copy()->startOfDay();
        $balance = (float) ($installment['balance'] ?? 0);
        $paid = (float) ($installment['paid_amount'] ?? 0);

        if ($balance <= 0.01) {
            return 'Cleared';
        }

        $dueDate = $installment['due_date'] ?? null;
        if (is_string($dueDate) && trim($dueDate) !== '') {
            try {
                if (Carbon::parse($dueDate)->startOfDay()->lt($today)) {
                    return 'Blocked';
                }
            } catch (Throwable $e) {
                // Fall through to Pending/Partial.
            }
        }

        return $paid > 0.01 ? 'Partial' : 'Pending';
    }

    /**
     * Aggregate status across installment rows. Mirrors the repository rule
     * and is used when syncing the parent after a payment.
     *
     * @param  iterable<int, object|array<string, mixed>>  $rows
     */
    public function aggregateStatus(iterable $rows, ?Carbon $today = null): string
    {
        $today = ($today ?? Carbon::now())->copy()->startOfDay();

        $paid = 0.0;
        $balance = 0.0;
        $hasPastDue = false;
        $count = 0;

        foreach ($rows as $row) {
            $row = is_array($row) ? (object) $row : $row;
            $rowAmount = (float) ($row->amount ?? 0);
            $rowPaid = (float) ($row->paid_amount ?? 0);
            $rowBalance = isset($row->balance) ? (float) $row->balance : ($rowAmount - $rowPaid);

            $paid += $rowPaid;
            $balance += $rowBalance;
            $count++;

            if ($rowBalance > 0.01 && !empty($row->due_date)) {
                try {
                    if (Carbon::parse((string) $row->due_date)->startOfDay()->lt($today)) {
                        $hasPastDue = true;
                    }
                } catch (Throwable $e) {
                    // Ignore malformed dates.
                }
            }
        }

        if ($count === 0) {
            return 'No Record';
        }

        if ($balance <= 0.01) {
            return 'Paid';
        }

        if ($hasPastDue) {
            return 'Overdue';
        }

        return $paid > 0.01 ? 'Partial' : 'Unpaid';
    }
}
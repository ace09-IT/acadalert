<?php

namespace App\Repositories\Api;

use App\Services\Api\MockApiClient;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class PaymentRepository
{
    public function __construct(
        protected MockApiClient $api,
        protected StudentRepository $students,
        protected AcademicStructureRepository $structure,
    ) {
    }

    public function all(): Collection
    {
        return $this->api->all('payments');
    }

    /**
     * Every tuition installment row. Returns an empty collection when the
     * collection has not been backfilled yet, so legacy pages keep working.
     */
    public function allInstallments(): Collection
    {
        try {
            return $this->api->all('payment_installments');
        } catch (\Throwable $e) {
            return collect();
        }
    }

    /** Installment rows for one semester ledger. */
    public function installmentsForPayment(int $paymentId): Collection
    {
        try {
            return $this->api->whereIn('payment_installments', 'payment_id', [$paymentId])
                ->values();
        } catch (\Throwable $e) {
            return collect();
        }
    }

    /**
     * @param  array<int, int>  $studentIds
     * @return Collection<int, object>
     */
    protected function installmentRowsForStudents(array $studentIds, string $schoolYear, string $semester): Collection
    {
        if ($studentIds === []) {
            return collect();
        }

        try {
            return $this->api->whereIn('payment_installments', 'student_id', $studentIds)
                ->filter(fn ($row) => (string) ($row->school_year ?? '') === $schoolYear
                    && (string) ($row->semester ?? '') === $semester
                    && !empty($row->installment_period))
                ->values();
        } catch (\Throwable $e) {
            return collect();
        }
    }

    /**
     * Per-student financial summary for a school year + semester, keyed by
     * student_id. This is the payload the AI risk engine consumes.
     *
     * The effective status is derived from balance + due_date (see summarize())
     * because the admin "record payment" flow only ever writes Paid/Partial/
     * Unpaid — it never writes Overdue.
     *
     * @return array<int, array<string, mixed>>
     */
    public function statusesForStudents(array $studentIds, string $schoolYear, string $semester = '1st'): array
    {
        $studentIds = array_values(array_unique(array_map('intval', $studentIds)));

        if ($studentIds === []) {
            return [];
        }

        $rows = $this->api->whereIn('payments', 'student_id', $studentIds)
            ->filter(fn ($row) => (string) $row->school_year === $schoolYear
                && (string) $row->semester === $semester)
            ->groupBy(fn ($row) => (int) $row->student_id);

        // Prefer the four installment rows. If a ledger has not been backfilled
        // (or the collection is unavailable), fall back to the parent rows.
        $installmentRows = $this->installmentRowsForStudents($studentIds, $schoolYear, $semester)
            ->groupBy(fn ($row) => (int) $row->student_id);

        $summaries = [];

        foreach ($studentIds as $studentId) {
            $studentInstallments = $installmentRows->get($studentId, new Collection());

            $summaries[$studentId] = $studentInstallments->isNotEmpty()
                ? $this->summarize($studentInstallments)
                : $this->summarize($rows->get($studentId, new Collection()));
        }

        return $summaries;
    }

    /**
     * Financial summary for one student. Always returns a shape (a missing
     * record yields status "No Record", which the AI treats as neutral).
     *
     * @return array<string, mixed>
     */
    public function forStudent(int $studentId, string $schoolYear, string $semester = '1st'): array
    {
        $summaries = $this->statusesForStudents([$studentId], $schoolYear, $semester);

        return $summaries[$studentId] ?? $this->summarize(new Collection());
    }

    /**
     * Fold one student's payment rows into the shape the risk engine consumes.
     *
     * @param  iterable<int, object>  $rows
     * @return array<string, mixed>
     */
    public function summarize($rows): array
    {
        $rows = collect($rows);

        if ($rows->isEmpty()) {
            return [
                'has_record' => false,
                'status' => 'No Record',
                'stored_status' => null,
                'amount' => 0.0,
                'paid_amount' => 0.0,
                'balance' => 0.0,
                'due_date' => null,
                'days_overdue' => 0,
                'last_payment_date' => null,
            ];
        }

        $amount = 0.0;
        $paid = 0.0;
        $balance = 0.0;

        foreach ($rows as $row) {
            $rowAmount = (float) ($row->amount ?? 0);
            $rowPaid = (float) ($row->paid_amount ?? 0);

            $amount += $rowAmount;
            $paid += $rowPaid;
            $balance += isset($row->balance) ? (float) $row->balance : ($rowAmount - $rowPaid);
        }

        $amount = round($amount, 2);
        $paid = round($paid, 2);
        $balance = round($balance, 2);

        $open = $rows->filter(function ($row) {
            $rowBalance = isset($row->balance)
                ? (float) $row->balance
                : (float) ($row->amount ?? 0) - (float) ($row->paid_amount ?? 0);

            return $rowBalance > 0.01;
        });

        $dueDate = ($open->isNotEmpty() ? $open : $rows)
            ->pluck('due_date')
            ->filter(fn ($date) => is_string($date) && trim($date) !== '')
            ->map(fn ($date) => Carbon::parse($date)->startOfDay())
            ->sortBy(fn (Carbon $date) => $date->getTimestamp())
            ->first();

        $lastPayment = $rows->pluck('last_payment_date')
            ->filter(fn ($date) => is_string($date) && trim($date) !== '')
            ->map(fn ($date) => Carbon::parse($date)->startOfDay())
            ->sortByDesc(fn (Carbon $date) => $date->getTimestamp())
            ->first();

        $today = Carbon::now()->startOfDay();

        if ($balance <= 0.01) {
            $status = 'Paid';
        } elseif ($dueDate !== null && $dueDate->lt($today)) {
            $status = 'Overdue';
        } elseif ($paid > 0) {
            $status = 'Partial';
        } else {
            $status = 'Unpaid';
        }

        $daysOverdue = ($status === 'Overdue' && $dueDate !== null)
            ? max(0, (int) floor(($today->getTimestamp() - $dueDate->getTimestamp()) / 86400))
            : 0;

        $installments = $this->buildInstallmentBreakdown($rows, $today);

        return [
            'has_record' => true,
            'status' => $status,
            'effective_status' => $status,
            'stored_status' => $this->worstStoredStatus($rows),
            'amount' => $amount,
            'paid_amount' => $paid,
            'balance' => $balance,
            'due_date' => $dueDate?->toDateString(),
            'days_overdue' => $daysOverdue,
            'last_payment_date' => $lastPayment?->toDateString(),
            'installments' => $installments,
            'blocked_period' => $this->blockedPeriod($installments),
            'paid_periods' => $this->periodsWithStatus($installments, 'Paid'),
            'unpaid_periods' => $this->periodsWithStatus($installments, 'Unpaid'),
            'overdue_periods' => $this->periodsWithStatus($installments, 'Overdue'),
            'pending_periods' => $this->periodsWithStatus($installments, 'Unpaid', 'Pending'),
        ];
    }

    /**
     * Convert raw installment rows into the stable array shape consumed by the
     * UI, the AI snapshot, and the counselor/Academic Head pages.
     *
     * @param  iterable<int, object>  $rows
     * @return array<int, array<string, mixed>>
     */
    protected function buildInstallmentBreakdown($rows, Carbon $today): array
    {
        $installmentRows = collect($rows)->filter(fn ($row) => !empty($row->installment_period));

        if ($installmentRows->isEmpty()) {
            return [];
        }

        return $installmentRows
            ->sortBy(fn ($row) => (int) ($row->installment_order ?? 99))
            ->map(function ($row) use ($today) {
                $amount = round((float) ($row->amount ?? 0), 2);
                $paid = round((float) ($row->paid_amount ?? 0), 2);
                $balance = isset($row->balance)
                    ? round((float) $row->balance, 2)
                    : round($amount - $paid, 2);

                if ($balance <= 0.01) {
                    $status = 'Paid';
                } elseif (!empty($row->due_date)
                    && Carbon::parse((string) $row->due_date)->startOfDay()->lt($today)) {
                    $status = 'Overdue';
                } elseif ($paid > 0.01) {
                    $status = 'Partial';
                } else {
                    $status = 'Unpaid';
                }

                if ($balance <= 0.01) {
                    $permitStatus = 'Cleared';
                } elseif ($status === 'Overdue') {
                    $permitStatus = 'Blocked';
                } elseif ($paid > 0.01) {
                    $permitStatus = 'Partial';
                } else {
                    $permitStatus = 'Pending';
                }

                return [
                    'payment_id' => (int) ($row->payment_id ?? 0),
                    'student_id' => (int) ($row->student_id ?? 0),
                    'period' => (string) $row->installment_period,
                    'order' => (int) ($row->installment_order ?? 0),
                    'amount' => $amount,
                    'paid_amount' => $paid,
                    'balance' => $balance,
                    'due_date' => !empty($row->due_date)
                        ? Carbon::parse((string) $row->due_date)->toDateString()
                        : null,
                    'status' => $status,
                    'permit_status' => $permitStatus,
                    'last_payment_date' => !empty($row->last_payment_date)
                        ? Carbon::parse((string) $row->last_payment_date)->toDateString()
                        : null,
                ];
            })
            ->values()
            ->all();
    }

    /** @param  array<int, array<string, mixed>>  $installments */
    protected function blockedPeriod(array $installments): ?string
    {
        $open = collect($installments)->filter(fn ($row) => ($row['balance'] ?? 0) > 0.01);

        if ($open->isEmpty()) {
            return null;
        }

        $overdue = $open->firstWhere('status', 'Overdue');

        return $overdue['period'] ?? $open->sortBy('order')->first()['period'] ?? null;
    }

    /**
     * @param  array<int, array<string, mixed>>  $installments
     * @return array<int, string>
     */
    protected function periodsWithStatus(array $installments, string $status, ?string $permitStatus = null): array
    {
        return collect($installments)
            ->filter(fn ($row) => ($row['status'] ?? null) === $status
                && ($permitStatus === null || ($row['permit_status'] ?? null) === $permitStatus))
            ->pluck('period')
            ->values()
            ->all();
    }

    /**
     * The most severe stored status across a student's rows, for transparency.
     *
     * @param  iterable<int, object>  $rows
     */
    protected function worstStoredStatus($rows): ?string
    {
        $rank = ['Overdue' => 4, 'Unpaid' => 3, 'Partial' => 2, 'Paid' => 1];

        $worst = null;
        $worstRank = 0;

        foreach ($rows as $row) {
            $status = (string) ($row->status ?? '');
            $value = $rank[$status] ?? 0;

            if ($value > $worstRank) {
                $worstRank = $value;
                $worst = $status;
            }
        }

        return $worst;
    }

    public function decorated(): Collection
    {
        $studentIndex = $this->students->keyedById();
        $blockIndex = $this->structure->blocks()->keyBy(fn ($row) => (int) $row->id);
        $yearLevelIndex = $this->structure->yearLevels()->keyBy(fn ($row) => (int) $row->id);
        $programIndex = $this->structure->programs()->keyBy(fn ($row) => (int) $row->id);
        $departmentIndex = $this->structure->departments()->keyBy(fn ($row) => (int) $row->id);
        $installmentIndex = $this->allInstallments()->groupBy(fn ($row) => (int) $row->payment_id);

        return $this->all()
            ->map(function ($payment) use (
                $studentIndex,
                $blockIndex,
                $yearLevelIndex,
                $programIndex,
                $departmentIndex,
                $installmentIndex
            ) {
                $student = $studentIndex[(int) $payment->student_id] ?? null;

                $block = $student !== null ? ($blockIndex[(int) $student->block_id] ?? null) : null;
                $yearLevel = $block !== null ? ($yearLevelIndex[(int) $block->year_level_id] ?? null) : null;
                $program = $yearLevel !== null ? ($programIndex[(int) $yearLevel->program_id] ?? null) : null;
                $department = $program !== null ? ($departmentIndex[(int) $program->department_id] ?? null) : null;

                if ($student === null || $department === null) {
                    return null;
                }

                $row = clone $payment;
                $row->student_id = (int) $student->id;
                $row->first_name = $student->first_name;
                $row->last_name = $student->last_name;
                $row->student_number = $student->student_number;
                $row->student_email = $student->email;
                $row->program_code = $program->code ?? null;
                $row->program_name = $program->name ?? null;
                $row->department_code = $department->code ?? null;
                $row->department_name = $department->name ?? null;
                $row->block_name = $block->name ?? null;
                $row->year_level_name = $yearLevel->name ?? null;

                $installmentRows = $installmentIndex[(int) $payment->id] ?? collect();
                $summary = $installmentRows->isNotEmpty()
                    ? $this->summarize($installmentRows)
                    : $this->summarize(collect([$payment]));

                $row->installments = $summary['installments'];
                $row->effective_status = $summary['status'];
                $row->effective_balance = $summary['balance'];
                $row->effective_paid_amount = $summary['paid_amount'];
                $row->effective_amount = $summary['amount'];
                $row->blocked_period = $summary['blocked_period'];

                return $row;
            })
            ->filter()
            ->values();
    }

    /** One payment row by primary key, or null. */
    public function find(int $id): ?object
    {
        return $this->api->find('payments', $id);
    }

    public function decoratedById(int $id): ?object
    {
        $payment = $this->find($id);

        if ($payment === null) {
            return null;
        }

        $student = $this->students->find($payment->student_id);

        if ($student === null) {
            return null;
        }

        $placement = $this->structure->blockPlacement($student->block_id);
        $program = $placement !== null && $placement['program_id'] !== null
            ? $this->structure->programs()->firstWhere(fn ($row) => (int) $row->id === (int) $placement['program_id'])
            : null;

        $row = clone $payment;
        $row->first_name = $student->first_name;
        $row->last_name = $student->last_name;
        $row->student_number = $student->student_number;
        $row->program_code = $program->code ?? null;

        $installmentRows = $this->installmentsForPayment($id);
        $summary = $installmentRows->isNotEmpty()
            ? $this->summarize($installmentRows)
            : $this->summarize(collect([$payment]));

        $row->installments = $summary['installments'];
        $row->effective_status = $summary['status'];
        $row->effective_balance = $summary['balance'];
        $row->blocked_period = $summary['blocked_period'];

        return $row;
    }

    public function history(): Collection
    {
        return $this->api->all('payment_history');
    }

    public function historyForPayment(int $paymentId): Collection
    {
        return $this->history()
            ->where('payment_id', $paymentId)
            ->sortByDesc(fn ($row) => (string) $row->created_at)
            ->values();
    }
}

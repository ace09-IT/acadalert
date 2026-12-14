<?php

namespace Tests\Feature;

use Illuminate\Support\Collection;
use Tests\TestCase;

class PaymentInstallmentUiTest extends TestCase
{
    protected function installments(): array
    {
        return [
            ['payment_id' => 1, 'period' => 'Prelim', 'order' => 1, 'amount' => 8125.0, 'paid_amount' => 8125.0, 'balance' => 0.0, 'due_date' => '2025-12-16', 'status' => 'Paid', 'permit_status' => 'Cleared', 'last_payment_date' => '2026-08-01'],
            ['payment_id' => 1, 'period' => 'Midterm', 'order' => 2, 'amount' => 8125.0, 'paid_amount' => 663.0, 'balance' => 7462.0, 'due_date' => '2026-01-15', 'status' => 'Overdue', 'permit_status' => 'Blocked', 'last_payment_date' => '2026-08-01'],
            ['payment_id' => 1, 'period' => 'Semi-Final', 'order' => 3, 'amount' => 8125.0, 'paid_amount' => 0.0, 'balance' => 8125.0, 'due_date' => '2026-02-14', 'status' => 'Overdue', 'permit_status' => 'Blocked', 'last_payment_date' => null],
            ['payment_id' => 1, 'period' => 'Finals', 'order' => 4, 'amount' => 8125.0, 'paid_amount' => 0.0, 'balance' => 8125.0, 'due_date' => '2026-03-16', 'status' => 'Overdue', 'permit_status' => 'Blocked', 'last_payment_date' => null],
        ];
    }

    protected function payment(): object
    {
        return (object) [
            'id' => 1,
            'first_name' => 'Queenie',
            'last_name' => 'Macapagal',
            'student_email' => 'queenie@example.test',
            'student_number' => 'UDD-1',
            'program_code' => 'BSIT',
            'department_code' => 'CCS',
            'amount' => 32500.0,
            'paid_amount' => 8788.0,
            'balance' => 23712.0,
            'effective_balance' => 23712.0,
            'effective_status' => 'Overdue',
            'blocked_period' => 'Midterm',
            'installments' => $this->installments(),
        ];
    }

    public function test_admin_installment_row_renders_the_matrix_and_blocked_period(): void
    {
        $html = view('admin.partials.payment-installment-row', [
            'payment' => $this->payment(),
            'periods' => ['Prelim', 'Midterm', 'Semi-Final', 'Finals'],
        ])->render();

        $this->assertStringContainsString('Prelim', $html);
        $this->assertStringContainsString('Midterm', $html);
        $this->assertStringContainsString('Blocked: Midterm', $html);
        $this->assertStringContainsString("recordPayment(1, 'Midterm')", $html);
        $this->assertStringContainsString('23,712.00', $html);
    }

    public function test_counselor_financial_context_names_the_blocked_exam_permit(): void
    {
        $html = view('counselor.partials.financial-context', [
            'financial' => [
                'has_record' => true,
                'status' => 'Overdue',
                'amount' => 32500.0,
                'paid_amount' => 8788.0,
                'balance' => 23712.0,
                'due_date' => '2026-01-15',
                'days_overdue' => 324,
                'blocked_period' => 'Midterm',
                'installments' => $this->installments(),
            ],
            'financialCapturedAt' => null,
            'hasFinancialRisk' => true,
            'financialSnapshotMissing' => false,
        ])->render();

        $this->assertStringContainsString('Blocked exam permit: Midterm', $html);
        $this->assertStringContainsString('Prelim: Paid', $html);
        $this->assertStringContainsString('Midterm: Overdue', $html);
    }

    public function test_student_financial_overview_renders_the_period_tracker(): void
    {
        $html = view('student.partials.financial-overview', [
            'payment' => [
                'has_record' => true,
                'status' => 'Overdue',
                'amount' => 32500.0,
                'paid_amount' => 8788.0,
                'balance' => 23712.0,
                'due_date' => '2026-01-15',
                'days_overdue' => 324,
                'blocked_period' => 'Midterm',
                'installments' => $this->installments(),
            ],
        ])->render();

        $this->assertStringContainsString('Prelim: Paid', $html);
        $this->assertStringContainsString('Midterm: Overdue', $html);
        $this->assertStringContainsString('View My Payments', $html);
    }

    public function test_student_payment_table_renders_period_and_permit(): void
    {
        $records = collect($this->installments())->map(fn ($row) => (object) [
            'installment_period' => $row['period'],
            'amount' => $row['amount'],
            'paid_amount' => $row['paid_amount'],
            'balance' => $row['balance'],
            'effective_balance' => $row['balance'],
            'effective_status' => $row['status'],
            'permit_status' => $row['permit_status'],
            'due_date' => $row['due_date'],
            'last_payment_date' => $row['last_payment_date'],
            'is_overdue' => $row['status'] === 'Overdue',
        ]);

        $html = view('student.partials.payment-table', ['records' => $records])->render();

        $this->assertStringContainsString('Exam Period', $html);
        $this->assertStringContainsString('Midterm', $html);
        $this->assertStringContainsString('Permit: Blocked', $html);
    }
}
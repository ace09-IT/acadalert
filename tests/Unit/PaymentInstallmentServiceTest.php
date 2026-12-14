<?php

namespace Tests\Unit;

use App\Services\PaymentInstallmentService;
use Carbon\Carbon;
use Tests\TestCase;

class PaymentInstallmentServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_it_splits_a_total_into_four_exact_installments(): void
    {
        $service = new PaymentInstallmentService();

        $amounts = $service->splitAmount(100.01, [25, 25, 25, 25]);

        $this->assertSame([25.0, 25.0, 25.0, 25.01], $amounts);
        $this->assertSame(100.01, round(array_sum($amounts), 2));
    }

    public function test_it_distributes_paid_amount_oldest_first_and_preserves_an_overpayment(): void
    {
        $service = new PaymentInstallmentService();

        $this->assertSame(
            [25000.0, 5000.0, 0.0, 0.0],
            $service->distributePaid(30000, [25000, 25000, 25000, 25000])
        );

        $this->assertSame(
            [25000.0, 25000.0, 25000.0, 26000.0],
            $service->distributePaid(101000, [25000, 25000, 25000, 25000])
        );
    }

    public function test_it_builds_four_rows_and_anchors_the_first_open_period_to_the_parent_due_date(): void
    {
        Carbon::setTestNow('2026-12-05');

        $service = new PaymentInstallmentService();

        $rows = $service->buildForPayment((object) [
            'id' => 6,
            'student_id' => 6,
            'school_year' => '2024-2025',
            'semester' => '1st',
            'fee_type' => 'Tuition',
            'amount' => 32500,
            'paid_amount' => 8788,
            'due_date' => '2026-01-15',
            'last_payment_date' => '2026-08-01',
            'updated_by' => 1,
        ]);

        $this->assertCount(4, $rows);
        $this->assertSame(['Prelim', 'Midterm', 'Semi-Final', 'Finals'], array_column($rows, 'installment_period'));
        $this->assertSame(32500.0, round(array_sum(array_column($rows, 'amount')), 2));
        $this->assertSame(8788.0, round(array_sum(array_column($rows, 'paid_amount')), 2));

        $this->assertSame(8125.0, $rows[0]['amount']);
        $this->assertSame(8125.0, $rows[0]['paid_amount']);
        $this->assertSame(663.0, $rows[1]['paid_amount']);
        $this->assertSame('2026-01-15', $rows[1]['due_date']);
        $this->assertSame('Paid', $rows[0]['status']);
        $this->assertSame('Overdue', $rows[1]['status']);
        $this->assertSame('Overdue', $service->aggregateStatus($rows));
    }

    public function test_a_future_unpaid_installment_is_not_overdue(): void
    {
        Carbon::setTestNow('2026-01-01');

        $service = new PaymentInstallmentService();

        $rows = $service->buildForPayment((object) [
            'id' => 7,
            'student_id' => 7,
            'school_year' => '2024-2025',
            'semester' => '1st',
            'fee_type' => 'Tuition',
            'amount' => 20000,
            'paid_amount' => 7500,
            'due_date' => '2026-02-01',
            'last_payment_date' => '2025-12-01',
            'updated_by' => 1,
        ]);

        $this->assertSame('Paid', $rows[0]['status']);
        $this->assertSame('Partial', $rows[1]['status']);
        $this->assertSame('Partial', $service->aggregateStatus($rows));
    }

    public function test_permit_status_uses_the_due_date(): void
    {
        Carbon::setTestNow('2026-12-05');
        $service = new PaymentInstallmentService();

        $this->assertSame('Cleared', $service->permitStatus([
            'paid_amount' => 100,
            'balance' => 0,
            'due_date' => '2026-01-01',
        ]));

        $this->assertSame('Blocked', $service->permitStatus([
            'paid_amount' => 50,
            'balance' => 50,
            'due_date' => '2026-01-01',
        ]));

        $this->assertSame('Pending', $service->permitStatus([
            'paid_amount' => 0,
            'balance' => 100,
            'due_date' => '2027-01-01',
        ]));
    }
}
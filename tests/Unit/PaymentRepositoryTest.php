<?php

namespace Tests\Unit;

use App\Repositories\Api\AcademicStructureRepository;
use App\Repositories\Api\PaymentRepository;
use App\Repositories\Api\StudentRepository;
use App\Services\Api\MockApiClient;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Mockery;
use Tests\TestCase;

class PaymentRepositoryTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Mockery::close();

        parent::tearDown();
    }

    protected function repository(Collection $rows): PaymentRepository
    {
        $api = Mockery::mock(MockApiClient::class);
        $api->shouldReceive('whereIn')->andReturn($rows);

        return new PaymentRepository(
            $api,
            Mockery::mock(StudentRepository::class),
            Mockery::mock(AcademicStructureRepository::class)
        );
    }

    protected function payment(array $overrides = []): object
    {
        return (object) array_merge([
            'id' => 1,
            'student_id' => 1,
            'school_year' => '2024-2025',
            'semester' => '1st',
            'fee_type' => 'Tuition',
            'amount' => '20000.00',
            'paid_amount' => '20000.00',
            'balance' => '0.00',
            'due_date' => '2026-06-01',
            'last_payment_date' => '2026-05-01',
            'status' => 'Paid',
        ], $overrides);
    }

    public function test_it_marks_a_fully_paid_account_paid(): void
    {
        Carbon::setTestNow('2026-09-01');

        $repository = $this->repository(collect([$this->payment()]));

        $summary = $repository->statusesForStudents([1], '2024-2025')[1];

        $this->assertTrue($summary['has_record']);
        $this->assertSame('Paid', $summary['status']);
        $this->assertSame(0.0, $summary['balance']);
        $this->assertSame(0, $summary['days_overdue']);
    }

    public function test_it_marks_a_past_due_balance_overdue_even_when_the_stored_status_is_unpaid(): void
    {
        Carbon::setTestNow('2026-09-01');

        $repository = $this->repository(collect([
            $this->payment([
                'paid_amount' => '0.00',
                'balance' => '23712.00',
                'due_date' => '2026-05-28',
                'status' => 'Unpaid',
            ]),
        ]));

        $summary = $repository->statusesForStudents([1], '2024-2025')[1];

        $this->assertSame('Overdue', $summary['status']);
        $this->assertSame('Unpaid', $summary['stored_status']);
        $this->assertSame(96, $summary['days_overdue']);
    }

    public function test_it_marks_a_partial_balance_partial_and_a_future_balance_unpaid(): void
    {
        Carbon::setTestNow('2026-09-01');

        $repository = $this->repository(collect([
            $this->payment([
                'student_id' => 1,
                'paid_amount' => '5000.00',
                'balance' => '15000.00',
                'due_date' => '2026-10-01',
                'status' => 'Partial',
            ]),
            $this->payment([
                'id' => 2,
                'student_id' => 2,
                'paid_amount' => '0.00',
                'balance' => '20000.00',
                'due_date' => '2026-10-01',
                'status' => 'Unpaid',
            ]),
        ]));

        $summaries = $repository->statusesForStudents([1, 2], '2024-2025');

        $this->assertSame('Partial', $summaries[1]['status']);
        $this->assertSame('Unpaid', $summaries[2]['status']);
    }

    public function test_it_returns_no_record_for_a_student_without_payments(): void
    {
        $repository = $this->repository(collect([]));

        $summary = $repository->forStudent(99, '2024-2025');

        $this->assertFalse($summary['has_record']);
        $this->assertSame('No Record', $summary['status']);
        $this->assertSame(0.0, $summary['balance']);
        $this->assertNull($summary['due_date']);
        $this->assertSame(0, $summary['days_overdue']);
    }

    public function test_it_ignores_payments_from_other_school_years_or_semesters(): void
    {
        Carbon::setTestNow('2026-09-01');

        $repository = $this->repository(collect([
            $this->payment([
                'school_year' => '2023-2024',
                'paid_amount' => '0.00',
                'balance' => '20000.00',
                'status' => 'Unpaid',
            ]),
        ]));

        $summary = $repository->statusesForStudents([1], '2024-2025')[1];

        $this->assertFalse($summary['has_record']);
        $this->assertSame('No Record', $summary['status']);
    }

    public function test_it_aggregates_four_installments_and_names_the_blocked_period(): void
    {
        Carbon::setTestNow('2026-09-01');

        $api = Mockery::mock(MockApiClient::class);
        $api->shouldReceive('whereIn')
            ->with('payments', 'student_id', [1])
            ->andReturn(collect([
                $this->payment([
                    'amount' => '32500.00',
                    'paid_amount' => '8788.00',
                    'balance' => '23712.00',
                    'due_date' => '2026-01-15',
                    'status' => 'Partial',
                ]),
            ]));
        $api->shouldReceive('whereIn')
            ->with('payment_installments', 'student_id', [1])
            ->andReturn(collect([
                $this->installment(['installment_period' => 'Prelim', 'installment_order' => 1, 'amount' => '8125.00', 'paid_amount' => '8125.00', 'balance' => '0.00', 'due_date' => '2025-12-16', 'status' => 'Paid']),
                $this->installment(['installment_period' => 'Midterm', 'installment_order' => 2, 'amount' => '8125.00', 'paid_amount' => '663.00', 'balance' => '7462.00', 'due_date' => '2026-01-15', 'status' => 'Overdue']),
                $this->installment(['installment_period' => 'Semi-Final', 'installment_order' => 3, 'amount' => '8125.00', 'paid_amount' => '0.00', 'balance' => '8125.00', 'due_date' => '2026-02-14', 'status' => 'Overdue']),
                $this->installment(['installment_period' => 'Finals', 'installment_order' => 4, 'amount' => '8125.00', 'paid_amount' => '0.00', 'balance' => '8125.00', 'due_date' => '2026-03-16', 'status' => 'Overdue']),
            ]));

        $repository = new PaymentRepository(
            $api,
            Mockery::mock(StudentRepository::class),
            Mockery::mock(AcademicStructureRepository::class)
        );

        $summary = $repository->forStudent(1, '2024-2025');

        $this->assertSame('Overdue', $summary['status']);
        $this->assertSame('Overdue', $summary['stored_status']);
        $this->assertSame('Midterm', $summary['blocked_period']);
        $this->assertCount(4, $summary['installments']);
        $this->assertSame(['Prelim'], $summary['paid_periods']);
        $this->assertSame(['Midterm', 'Semi-Final', 'Finals'], $summary['overdue_periods']);
        $this->assertSame(23712.0, $summary['balance']);
    }

    protected function installment(array $overrides = []): object
    {
        return (object) array_merge([
            'id' => 1,
            'payment_id' => 1,
            'student_id' => 1,
            'school_year' => '2024-2025',
            'semester' => '1st',
            'fee_type' => 'Tuition',
            'installment_period' => 'Prelim',
            'installment_order' => 1,
            'amount' => '8125.00',
            'paid_amount' => '0.00',
            'balance' => '8125.00',
            'due_date' => '2026-01-15',
            'last_payment_date' => null,
            'status' => 'Unpaid',
        ], $overrides);
    }
}
<?php

namespace Tests\Feature;

use App\Http\Controllers\Student\DashboardController;
use App\Models\User;
use App\Repositories\Api\AcademicStructureRepository;
use App\Repositories\Api\PaymentRepository;
use App\Repositories\Api\StudentRepository;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Mockery;
use Tests\TestCase;

class StudentPaymentsPageTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Carbon::setTestNow('2026-12-05 10:00:00');

        $this->actingAs(new User([
            'name' => 'Queenie Macapagal',
            'email' => 'queenie.macapagal@udd.edu.ph',
            'role' => 'student',
        ]));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Mockery::close();

        parent::tearDown();
    }

    protected function student(): object
    {
        return (object) [
            'id' => 501,
            'first_name' => 'Queenie',
            'last_name' => 'Macapagal',
            'student_number' => 'UDD-501',
            'email' => 'queenie.macapagal@udd.edu.ph',
            'block_id' => 7,
            'status' => 'Active',
        ];
    }

    protected function placement(): array
    {
        return [
            'block_name' => 'Block 1A',
            'year_level_name' => '1st Year',
            'program_code' => 'BSIT',
            'program_name' => 'BS Information Technology',
            'program_id' => 2,
        ];
    }

    protected function summary(): array
    {
        return [
            'has_record' => true,
            'status' => 'Overdue',
            'stored_status' => 'Unpaid',
            'amount' => 32500.0,
            'paid_amount' => 8788.0,
            'balance' => 23712.0,
            'due_date' => '2026-01-15',
            'days_overdue' => 324,
            'last_payment_date' => '2026-08-01',
        ];
    }

    protected function paymentRows(): Collection
    {
        return collect([
            (object) [
                'id' => 1,
                'student_id' => 501,
                'school_year' => '2024-2025',
                'semester' => '1st',
                'fee_type' => 'Tuition',
                'amount' => '30000.00',
                'paid_amount' => '6288.00',
                'balance' => '23712.00',
                'due_date' => '2026-01-15',
                'last_payment_date' => '2026-08-01',
                'status' => 'Unpaid',
            ],
            (object) [
                'id' => 2,
                'student_id' => 501,
                'school_year' => '2024-2025',
                'semester' => '1st',
                'fee_type' => 'Miscellaneous',
                'amount' => '2500.00',
                'paid_amount' => '2500.00',
                'balance' => '0.00',
                'due_date' => '2026-01-15',
                'last_payment_date' => '2026-08-01',
                'status' => 'Paid',
            ],
            (object) [
                'id' => 3,
                'student_id' => 999,
                'school_year' => '2024-2025',
                'semester' => '1st',
                'fee_type' => 'Other student',
                'amount' => '1000.00',
                'paid_amount' => '0.00',
                'balance' => '1000.00',
                'due_date' => '2026-01-15',
                'last_payment_date' => null,
                'status' => 'Unpaid',
            ],
        ]);
    }

    protected function historyRows(): Collection
    {
        return collect([
            (object) [
                'payment_id' => 1,
                'action' => 'Payment Received',
                'old_status' => 'Unpaid',
                'new_status' => 'Partial',
                'amount_changed' => '6288.00',
                'notes' => 'Partial tuition payment',
                'created_at' => '2026-08-01 10:00:00',
            ],
        ]);
    }

    protected function viewData(): array
    {
        $student = $this->student();

        $students = Mockery::mock(StudentRepository::class);
        $students->shouldReceive('findByEmail')->andReturn($student);
        $students->shouldReceive('find')->andReturn($student);

        $structure = Mockery::mock(AcademicStructureRepository::class);
        $structure->shouldReceive('blockPlacement')->andReturn($this->placement());

        $payments = Mockery::mock(PaymentRepository::class);
        $payments->shouldReceive('forStudent')->andReturn($this->summary());
        $payments->shouldReceive('all')->andReturn($this->paymentRows());
        $payments->shouldReceive('history')->andReturn($this->historyRows());

        $this->app->instance(StudentRepository::class, $students);
        $this->app->instance(AcademicStructureRepository::class, $structure);

        $controller = new DashboardController();
        $request = Request::create('/student/payments', 'GET');

        return $controller->payments($request, $students, $payments)->getData();
    }

    public function test_the_student_payments_route_exists(): void
    {
        $this->assertTrue(Route::has('student.payments'));
    }

    public function test_the_payments_view_receives_summary_records_and_history(): void
    {
        $data = $this->viewData();

        $this->assertSame('Overdue', $data['summary']['status']);
        $this->assertCount(2, $data['records']);
        $this->assertSame('Overdue', $data['records'][0]->effective_status);
        $this->assertSame(23712.0, (float) $data['records'][0]->effective_balance);
        $this->assertSame('Paid', $data['records'][1]->effective_status);
        $this->assertSame(27.0, (float) $data['paidPercent']);
        $this->assertSame(1, $data['overdueCount']);
        $this->assertNotNull($data['nextDue']);
        $this->assertSame(1, (int) $data['nextDue']->id);
        $this->assertCount(1, $data['history']);
        $this->assertSame(
            'Queenie Macapagal',
            trim($data['studentInfo']->first_name . ' ' . $data['studentInfo']->last_name)
        );
    }

    public function test_the_summary_partial_renders_the_balances_and_progress(): void
    {
        $html = view('student.partials.payment-summary', [
            'summary' => $this->summary(),
            'statusBadge' => 'bg-danger',
            'statusTone' => 'danger',
        ])->render();

        $this->assertStringContainsString('Total Assessed', $html);
        $this->assertStringContainsString('32,500.00', $html);
        $this->assertStringContainsString('8,788.00', $html);
        $this->assertStringContainsString('23,712.00', $html);
        $this->assertStringContainsString('Overdue', $html);
        $this->assertStringContainsString('324 day(s) overdue', $html);
        $this->assertStringContainsString('Payment Progress', $html);
        $this->assertStringContainsString('27% settled', $html);
    }

    public function test_the_payment_table_partial_renders_each_fee_and_status(): void
    {
        $records = collect($this->viewData()['records']);

        $html = view('student.partials.payment-table', ['records' => $records])->render();

        $this->assertStringContainsString('Tuition', $html);
        $this->assertStringContainsString('Miscellaneous', $html);
        $this->assertStringContainsString('23,712.00', $html);
        $this->assertStringContainsString('Overdue', $html);
        $this->assertStringContainsString('Paid', $html);
        $this->assertStringContainsString('Total', $html);
    }

    public function test_the_dashboard_financial_overview_links_to_my_payments(): void
    {
        $html = view('student.partials.financial-overview', [
            'payment' => $this->summary(),
        ])->render();

        $this->assertStringContainsString('Financial Overview', $html);
        $this->assertStringContainsString('sp-finance-summary', $html);
        $this->assertStringContainsString('paid of', $html);
        $this->assertStringContainsString('View My Payments', $html);
        $this->assertStringContainsString(route('student.payments'), $html);
        $this->assertStringContainsString('23,712.00', $html);
        $this->assertStringContainsString('Overdue', $html);
    }

    public function test_the_payment_history_partial_renders_recent_activity(): void
    {
        $html = view('student.partials.payment-history', [
            'history' => $this->historyRows(),
            'index' => 3,
        ])->render();

        $this->assertStringContainsString('Recent Payment Activity', $html);
        $this->assertStringContainsString('Payment Received', $html);
        $this->assertStringContainsString('Partial', $html);
    }

    public function test_the_page_degrades_to_an_empty_state_when_the_payment_api_fails(): void
    {
        $student = $this->student();

        $students = Mockery::mock(StudentRepository::class);
        $students->shouldReceive('findByEmail')->andReturn($student);
        $students->shouldReceive('find')->andReturn($student);

        $structure = Mockery::mock(AcademicStructureRepository::class);
        $structure->shouldReceive('blockPlacement')->andReturn($this->placement());

        $payments = Mockery::mock(PaymentRepository::class);
        $payments->shouldReceive('forStudent')->andThrow(new \RuntimeException('payment API down'));

        $this->app->instance(StudentRepository::class, $students);
        $this->app->instance(AcademicStructureRepository::class, $structure);

        $controller = new DashboardController();
        $view = $controller->payments(
            Request::create('/student/payments', 'GET'),
            $students,
            $payments
        );

        $data = $view->getData();

        $this->assertSame('No Record', $data['summary']['status']);
        $this->assertCount(0, $data['records']);
        $this->assertCount(0, $data['history']);
        $this->assertSame(0.0, (float) $data['paidPercent']);
        $this->assertNull($data['nextDue']);
        $this->assertSame(0, $data['overdueCount']);
    }
}
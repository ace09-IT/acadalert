<?php

namespace Tests\Feature;

use App\Http\Controllers\AcademicHead\DashboardController;
use App\Models\User;
use App\Repositories\Api\AcademicStructureRepository;
use App\Repositories\Api\AttendanceSummaryRepository;
use App\Repositories\Api\GradeRepository;
use App\Repositories\Api\PaymentRepository;
use App\Repositories\Api\StudentRepository;
use App\Services\AcademicHeadNavigationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class AcademicHeadBlockRosterTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->actingAs(new User([
            'name' => 'Academic Head',
            'email' => 'head@test',
            'role' => 'academic_head',
        ]));

        $nav = Mockery::mock(AcademicHeadNavigationService::class);
        $nav->shouldReceive('resolveCurrentBlockId')->andReturn(0);
        $nav->shouldReceive('blockLabel')->andReturn(null);
        $nav->shouldReceive('latestReportId')->andReturn(null);
        $this->app->instance(AcademicHeadNavigationService::class, $nav);

        foreach (['risk_scores', 'cases', 'flags'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('risk_scores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->string('grading_period', 12);
            $table->string('school_year', 9);
            $table->integer('risk_score');
            $table->string('risk_level', 10);
            $table->timestamps();
        });

        Schema::create('cases', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->string('status', 20);
            $table->timestamps();
        });

        Schema::create('flags', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->string('grading_period', 12);
            $table->string('school_year', 9);
            $table->string('flag_type', 40);
            $table->boolean('is_acknowledged')->default(false);
            $table->timestamps();
        });

        foreach ([1, 2, 3] as $studentId) {
            DB::table('risk_scores')->insert([
                'student_id' => $studentId,
                'grading_period' => 'Midterm',
                'school_year' => '2024-2025',
                'risk_score' => 30,
                'risk_level' => 'Low',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    protected function viewWithThreeStudents(): \Illuminate\View\View
    {
        $structure = Mockery::mock(AcademicStructureRepository::class);
        $structure->shouldReceive('isBlockInDepartment')->andReturn(true);
        $structure->shouldReceive('blockWithProgramDetail')->andReturn((object) [
            'id' => 7,
            'name' => 'Block 1A',
            'program_code' => 'BSIT',
            'year_number' => 1,
        ]);

        $students = Mockery::mock(StudentRepository::class);
        $students->shouldReceive('forBlock')->andReturn(new Collection([
            (object) ['id' => 1, 'first_name' => 'Ana', 'last_name' => 'Reyes', 'student_number' => 'UDD-001', 'block_id' => 7, 'status' => 'Active'],
            (object) ['id' => 2, 'first_name' => 'Ben', 'last_name' => 'Cruz', 'student_number' => 'UDD-002', 'block_id' => 7, 'status' => 'Active'],
            (object) ['id' => 3, 'first_name' => 'Cara', 'last_name' => 'Lim', 'student_number' => 'UDD-003', 'block_id' => 7, 'status' => 'Active'],
        ]));

        $grades = Mockery::mock(GradeRepository::class);
        $grades->shouldReceive('averageGradeRows')->andReturn([
            1 => (object) ['student_id' => 1, 'avg_grade' => 70.0],
            2 => (object) ['student_id' => 2, 'avg_grade' => 88.0],
            3 => (object) ['student_id' => 3, 'avg_grade' => 80.0],
        ]);

        $attendance = Mockery::mock(AttendanceSummaryRepository::class);
        $attendance->shouldReceive('averageAttendanceRows')->andReturn([
            1 => (object) ['student_id' => 1, 'avg_attendance' => 72.0],
            2 => (object) ['student_id' => 2, 'avg_attendance' => 95.0],
            3 => (object) ['student_id' => 3, 'avg_attendance' => 88.0],
        ]);

        $payments = Mockery::mock(PaymentRepository::class);
        $payments->shouldReceive('statusesForStudents')->andReturn([
            1 => ['status' => 'Overdue', 'balance' => 23712.0, 'due_date' => '2026-05-28', 'days_overdue' => 183],
            2 => ['status' => 'Paid', 'balance' => 0.0, 'due_date' => null, 'days_overdue' => 0],
            3 => ['status' => 'No Record', 'balance' => 0.0, 'due_date' => null, 'days_overdue' => 0],
        ]);

        $this->app->instance(AcademicStructureRepository::class, $structure);
        $this->app->instance(StudentRepository::class, $students);
        $this->app->instance(GradeRepository::class, $grades);
        $this->app->instance(AttendanceSummaryRepository::class, $attendance);
        $this->app->instance(PaymentRepository::class, $payments);

        $request = Request::create('/academic-head/block/7', 'GET', [
            'period' => 'Midterm',
            'school_year' => '2024-2025',
        ]);
        $request->attributes->set('department_id', 3);

        return (new DashboardController())->block($request, 7);
    }

    public function test_the_roster_carries_each_students_payment_status(): void
    {
        $view = $this->viewWithThreeStudents();
        $students = collect($view->getData()['students']);

        $this->assertSame('Overdue', $students->firstWhere('id', 1)->payment_status);
        $this->assertSame('Paid', $students->firstWhere('id', 2)->payment_status);
        $this->assertSame('No Record', $students->firstWhere('id', 3)->payment_status);
        $this->assertSame(23712.0, (float) $students->firstWhere('id', 1)->payment_balance);
        $this->assertSame(183, (int) $students->firstWhere('id', 1)->payment_days_overdue);
    }

    public function test_the_payment_column_and_filter_render_on_the_roster(): void
    {
        $html = $this->viewWithThreeStudents()->render();

        $this->assertStringContainsString('data-label="Payment"', $html);
        $this->assertStringContainsString('data-payment="Overdue"', $html);
        $this->assertStringContainsString('data-payment="Paid"', $html);
        $this->assertStringContainsString('data-payment="No Record"', $html);

        // The filter control and its options (the actual filtering is JS).
        $this->assertStringContainsString('id="filterPayment"', $html);
        $this->assertStringContainsString('<option value="Overdue">Overdue</option>', $html);
        $this->assertStringContainsString('<option value="Unpaid">Unpaid</option>', $html);

        // The rendered payment cell carries the money and the overdue age.
        $this->assertStringContainsString('23,712.00', $html);
        $this->assertStringContainsString('183d overdue', $html);
    }
}
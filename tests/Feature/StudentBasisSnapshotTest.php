<?php

namespace Tests\Feature;

use App\Http\Controllers\AcademicHead\DashboardController;
use App\Models\User;
use App\Repositories\Api\AcademicStructureRepository;
use App\Repositories\Api\AttendanceSummaryRepository;
use App\Repositories\Api\GradeRepository;
use App\Repositories\Api\PaymentRepository;
use App\Repositories\Api\StudentRepository;
use App\Repositories\Api\SubjectRepository;
use App\Services\AcademicHeadNavigationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class StudentBasisSnapshotTest extends TestCase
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

        Schema::dropIfExists('risk_scores');
        Schema::create('risk_scores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->string('grading_period', 12);
            $table->string('school_year', 9);
            $table->string('semester', 4);
            $table->integer('risk_score');
            $table->string('risk_level', 10);
            $table->string('ai_risk_level', 10)->nullable();
            $table->json('risk_factors')->nullable();
            $table->string('financial_status', 20)->nullable();
            $table->decimal('financial_balance', 10, 2)->nullable();
            $table->json('financial_snapshot')->nullable();
            $table->text('ai_explanation')->nullable();
            $table->string('scoring_method', 10)->default('ai');
            $table->string('processing_status', 20)->default('completed');
            $table->timestamps();
        });

        DB::table('risk_scores')->insert([
            'student_id' => 501,
            'grading_period' => 'Midterm',
            'school_year' => '2024-2025',
            'semester' => '1st',
            'risk_score' => 88,
            'risk_level' => 'High',
            'ai_risk_level' => 'High',
            'risk_factors' => json_encode([
                'Overdue tuition balance of PHP 23,712',
                'Failing grades in 3 subjects',
            ]),
            'financial_status' => 'Overdue',
            'financial_balance' => 23712.00,
            'financial_snapshot' => json_encode([
                'has_record' => true,
                'status' => 'Overdue',
                'stored_status' => 'Unpaid',
                'amount' => 23712.0,
                'paid_amount' => 0.0,
                'balance' => 23712.0,
                'due_date' => '2026-05-28',
                'days_overdue' => 183,
                'last_payment_date' => null,
            ]),
            'ai_explanation' => 'Snapshot explanation for audit.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    protected function viewForStudent(int $studentId = 501): \Illuminate\View\View
    {
        $structure = Mockery::mock(AcademicStructureRepository::class);
        $structure->shouldReceive('isBlockInDepartment')->andReturn(true);
        $structure->shouldReceive('studentPlacements')->andReturn([
            $studentId => [
                'department_id' => 3,
                'block_id' => 7,
                'program_code' => 'BSIT',
                'year_number' => 1,
            ],
        ]);
        $structure->shouldReceive('blockWithProgramDetail')->andReturn((object) [
            'id' => 7,
            'name' => 'Block 1A',
            'program_code' => 'BSIT',
            'year_number' => 1,
        ]);

        $students = Mockery::mock(StudentRepository::class);
        $students->shouldReceive('find')->andReturn((object) [
            'id' => $studentId,
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
            'student_number' => 'UDD-001',
            'block_id' => 7,
        ]);

        $grades = Mockery::mock(GradeRepository::class);
        $grades->shouldReceive('subjectGradesForStudent')->andReturn(new Collection());

        $attendance = Mockery::mock(AttendanceSummaryRepository::class);
        $attendance->shouldReceive('subjectSummariesForStudent')->andReturn(new Collection());
        $attendance->shouldReceive('aggregateForStudent')->andReturn((object) [
            'overall_attendance' => 90.0,
            'total_absences' => 0,
            'total_lates' => 0,
        ]);

        $subjects = Mockery::mock(SubjectRepository::class);
        $subjects->shouldReceive('keyedById')->andReturn([]);

        // View Basis must read the snapshot, never the live payment API.
        $payments = Mockery::mock(PaymentRepository::class);
        $payments->shouldNotReceive('forStudent');

        $this->app->instance(AcademicStructureRepository::class, $structure);
        $this->app->instance(StudentRepository::class, $students);
        $this->app->instance(GradeRepository::class, $grades);
        $this->app->instance(AttendanceSummaryRepository::class, $attendance);
        $this->app->instance(SubjectRepository::class, $subjects);
        $this->app->instance(PaymentRepository::class, $payments);

        $request = Request::create('/academic-head/block/7/student/501/basis', 'GET', [
            'period' => 'Midterm',
            'school_year' => '2024-2025',
        ]);
        $request->attributes->set('department_id', 3);

        return (new DashboardController())->basis($request, 7, $studentId);
    }

    public function test_the_view_basis_page_renders_the_persisted_snapshot(): void
    {
        $view = $this->viewForStudent();
        $data = $view->getData();

        $this->assertSame('Overdue', $data['payment']['status']);
        $this->assertSame(23712.0, (float) $data['payment']['balance']);
        $this->assertSame(183, (int) $data['payment']['days_overdue']);
        $this->assertFalse($data['paymentSnapshotMissing']);
        $this->assertSame('Snapshot explanation for audit.', $data['aiExplanation']);

        $html = $view->render();

        $this->assertStringContainsString('Overdue', $html);
        $this->assertStringContainsString('23,712.00', $html);
        $this->assertStringContainsString('183 day(s) overdue', $html);
        $this->assertStringContainsString('As scored', $html);
        $this->assertStringContainsString('Snapshot explanation for audit.', $html);
    }

    public function test_a_legacy_score_without_a_snapshot_shows_a_not_recorded_notice(): void
    {
        DB::table('risk_scores')->where('student_id', 501)->update([
            'financial_status' => null,
            'financial_balance' => null,
            'financial_snapshot' => null,
            'ai_explanation' => null,
        ]);

        $view = $this->viewForStudent();
        $data = $view->getData();

        $this->assertTrue($data['paymentSnapshotMissing']);
        $this->assertSame('Not Recorded', $data['payment']['status']);

        $html = $view->render();

        $this->assertStringContainsString('Financial snapshot not recorded.', $html);
        $this->assertStringNotContainsString('23,712.00', $html);
    }
}
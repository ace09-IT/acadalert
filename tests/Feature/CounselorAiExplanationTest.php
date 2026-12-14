<?php

namespace Tests\Feature;

use App\Http\Controllers\Counselor\DashboardController;
use App\Repositories\Api\AcademicStructureRepository;
use App\Repositories\Api\AttendanceSummaryRepository;
use App\Repositories\Api\CalendarRepository;
use App\Repositories\Api\GradeRepository;
use App\Repositories\Api\ParentRepository;
use App\Repositories\Api\StaffRepository;
use App\Repositories\Api\StudentRepository;
use App\Services\RecommendationTextService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class CounselorAiExplanationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['cases', 'case_sessions', 'escalations', 'risk_scores', 'flags'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('cases', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('counselor_id');
            $table->string('status', 30);
            $table->string('priority', 20);
            $table->unsignedBigInteger('escalated_by')->nullable();
            $table->timestamp('escalated_at')->nullable();
            $table->string('school_year', 9);
            $table->integer('risk_score_at_escalation')->nullable();
            $table->string('risk_level_at_escalation', 10)->nullable();
            $table->text('intervention_recommendation')->nullable();
            $table->boolean('intervention_included')->default(false);
            $table->boolean('intervention_edited')->default(false);
            $table->unsignedBigInteger('intervention_source_id')->nullable();
            $table->timestamps();
        });

        Schema::create('case_sessions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('case_id');
            $table->date('session_date');
            $table->date('follow_up_date')->nullable();
            $table->string('session_type', 30)->nullable();
            $table->string('intervention_type', 20)->nullable();
            $table->text('notes')->nullable();
            $table->text('action_taken')->nullable();
            $table->timestamps();
        });

        Schema::create('escalations', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('case_id')->nullable();
            $table->string('grading_period', 12)->nullable();
            $table->string('school_year', 9)->nullable();
            $table->string('semester', 4)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('risk_scores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->string('grading_period', 12);
            $table->string('school_year', 9);
            $table->string('semester', 4)->nullable();
            $table->integer('risk_score');
            $table->string('risk_level', 10);
            $table->json('risk_factors')->nullable();
            $table->text('ai_explanation')->nullable();
            $table->string('financial_status', 20)->nullable();
            $table->decimal('financial_balance', 10, 2)->nullable();
            $table->json('financial_snapshot')->nullable();
            $table->timestamps();
        });

        Schema::create('flags', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->string('grading_period', 12)->nullable();
            $table->string('school_year', 9)->nullable();
            $table->string('semester', 4)->nullable();
            $table->string('flag_type', 30);
            $table->string('severity', 10)->default('medium');
            $table->text('message')->nullable();
            $table->boolean('is_acknowledged')->default(false);
            $table->integer('consecutive_periods_count')->default(0);
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    protected function seedCase(?string $aiExplanation = 'Focus on weekly tutoring and a parent conference this week.'): void
    {
        $now = now();

        DB::table('cases')->insert([
            'id' => 10,
            'student_id' => 501,
            'counselor_id' => 1,
            'status' => 'In Progress',
            'priority' => 'High',
            'escalated_by' => 1,
            'escalated_at' => $now,
            'school_year' => '2024-2025',
            'risk_score_at_escalation' => 80,
            'risk_level_at_escalation' => 'High',
            'intervention_recommendation' => null,
            'intervention_included' => 0,
            'intervention_edited' => 0,
            'intervention_source_id' => null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('escalations')->insert([
            'student_id' => 501,
            'case_id' => 10,
            'grading_period' => 'Midterm',
            'school_year' => '2024-2025',
            'semester' => '1st',
            'notes' => 'Escalated for failing grades.',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('risk_scores')->insert([
            'student_id' => 501,
            'grading_period' => 'Midterm',
            'school_year' => '2024-2025',
            'semester' => '1st',
            'risk_score' => 88,
            'risk_level' => 'High',
            'risk_factors' => json_encode([
                'Failing grades in 3 subjects',
                'Attendance below 80%',
            ]),
            'ai_explanation' => $aiExplanation,
            'financial_status' => 'Overdue',
            'financial_balance' => 23712.00,
            'financial_snapshot' => json_encode([
                'has_record' => true,
                'status' => 'Overdue',
                'stored_status' => 'Unpaid',
                'amount' => 30000.0,
                'paid_amount' => 6288.0,
                'balance' => 23712.0,
                'due_date' => '2025-01-15',
                'days_overdue' => 183,
                'last_payment_date' => null,
            ]),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    protected function bindRepositories(): void
    {
        $placement = [
            'department_id' => 3,
            'program_id' => 2,
            'program_code' => 'BSIT',
            'program_name' => 'BS Information Technology',
            'block_name' => 'Block 1A',
            'year_level_name' => '1st Year',
        ];

        $structure = Mockery::mock(AcademicStructureRepository::class);
        $structure->shouldReceive('isStudentPlaced')->andReturn(true);
        $structure->shouldReceive('studentPlacements')->andReturn([501 => $placement]);
        $structure->shouldReceive('blockPlacement')->andReturn($placement);
        $structure->shouldReceive('department')->andReturn((object) ['name' => 'College of Computing']);
        $this->app->instance(AcademicStructureRepository::class, $structure);

        $students = Mockery::mock(StudentRepository::class);
        $students->shouldReceive('find')->andReturn((object) [
            'id' => 501,
            'first_name' => 'Ana',
            'last_name' => 'Reyes',
            'student_number' => 'UDD-001',
            'email' => 'ana@example.test',
            'block_id' => 7,
            'status' => 'Active',
        ]);
        $this->app->instance(StudentRepository::class, $students);

        $staff = Mockery::mock(StaffRepository::class);
        $staff->shouldReceive('counselor')->andReturn(null);
        $staff->shouldReceive('userName')->andReturn('Academic Head');
        $this->app->instance(StaffRepository::class, $staff);

        $parents = Mockery::mock(ParentRepository::class);
        $parents->shouldReceive('forStudent')->andReturn(new Collection());
        $this->app->instance(ParentRepository::class, $parents);

        $grades = Mockery::mock(GradeRepository::class);
        $grades->shouldReceive('subjectGradesForStudent')->andReturn(new Collection());
        $this->app->instance(GradeRepository::class, $grades);

        $attendance = Mockery::mock(AttendanceSummaryRepository::class);
        $attendance->shouldReceive('aggregateForStudent')->andReturn((object) [
            'overall_attendance' => 90.0,
            'total_absences' => 1,
            'total_lates' => 2,
        ]);
        $attendance->shouldReceive('subjectSummariesForStudent')->andReturn(new Collection());
        $this->app->instance(AttendanceSummaryRepository::class, $attendance);

        $calendar = Mockery::mock(CalendarRepository::class);
        $calendar->shouldReceive('activePeriod')->andReturn('Midterm');
        $this->app->instance(CalendarRepository::class, $calendar);
    }

    protected function showCase(): \Illuminate\View\View
    {
        $controller = new DashboardController(new RecommendationTextService());
        $request = Request::create('/counselor/case/10', 'GET');

        return $controller->show($request, 10);
    }

    protected function seedFinancialFlag(): void
    {
        DB::table('flags')->insert([
            'student_id' => 501,
            'grading_period' => 'Midterm',
            'school_year' => '2024-2025',
            'semester' => '1st',
            'flag_type' => 'financial_risk',
            'severity' => 'medium',
            'message' => null,
            'is_acknowledged' => false,
            'consecutive_periods_count' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_the_case_view_receives_the_stored_ai_explanation(): void
    {
        $this->seedCase();
        $this->bindRepositories();

        $data = $this->showCase()->getData();

        $this->assertSame(
            'Focus on weekly tutoring and a parent conference this week.',
            $data['aiExplanation']
        );
        $this->assertContains('Failing grades in 3 subjects', $data['riskFactors']);
        $this->assertSame(88, $data['currentRiskScore']);
        $this->assertSame('High', $data['currentRisk']);
    }

    public function test_the_case_view_tolerates_a_missing_ai_explanation(): void
    {
        $this->seedCase(null);
        $this->bindRepositories();

        $this->assertNull($this->showCase()->getData()['aiExplanation']);
    }

    public function test_the_case_view_receives_the_financial_snapshot_and_flag(): void
    {
        $this->seedCase();
        $this->seedFinancialFlag();
        $this->bindRepositories();

        $data = $this->showCase()->getData();

        $this->assertSame('Overdue', $data['financial']['status']);
        $this->assertSame(23712.0, (float) $data['financial']['balance']);
        $this->assertTrue($data['hasFinancialRisk']);
        $this->assertNotNull($data['financialRiskFlag']);
        $this->assertSame('Overdue', $data['financialBefore']['status']);
        $this->assertSame('Overdue', $data['financialAfter']['status']);
        $this->assertFalse($data['financialSnapshotMissing']);
    }

    public function test_the_case_view_marks_a_missing_financial_snapshot(): void
    {
        $this->seedCase();
        DB::table('risk_scores')->update(['financial_snapshot' => null]);
        $this->bindRepositories();

        $data = $this->showCase()->getData();

        $this->assertTrue($data['financialSnapshotMissing']);
        $this->assertSame('Overdue', $data['financial']['status']);
        $this->assertFalse($data['financial']['has_record']);
    }

    public function test_the_ai_explanation_partial_renders_the_stored_text(): void
    {
        $html = view('counselor.partials.ai-explanation', [
            'aiExplanation' => 'Prioritize weekly tutoring and a parent conference.',
        ])->render();

        $this->assertStringContainsString('AI Explanation', $html);
        $this->assertStringContainsString('Prioritize weekly tutoring and a parent conference.', $html);
        $this->assertStringNotContainsString('No AI explanation recorded', $html);
    }

    public function test_the_ai_explanation_partial_falls_back_when_missing(): void
    {
        $html = view('counselor.partials.ai-explanation', [
            'aiExplanation' => null,
        ])->render();

        $this->assertStringContainsString('No AI explanation recorded for this grading period.', $html);
        $this->assertStringNotContainsString('bg-light', $html);
    }
}
<?php

namespace Tests\Feature;

use App\Http\Controllers\Counselor\DashboardController;
use App\Repositories\Api\AcademicStructureRepository;
use App\Repositories\Api\CalendarRepository;
use App\Services\RecommendationTextService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Mockery;
use ReflectionMethod;
use Tests\TestCase;

class CounselorFinancialContextTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        foreach (['cases', 'case_sessions', 'risk_scores', 'flags', 'audit_logs'] as $table) {
            Schema::dropIfExists($table);
        }

        Schema::create('cases', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->unsignedBigInteger('counselor_id');
            $table->string('status', 30);
            $table->string('priority', 20);
            $table->timestamp('escalated_at')->nullable();
            $table->integer('risk_score_at_escalation')->nullable();
            $table->timestamps();
        });

        Schema::create('case_sessions', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('case_id');
            $table->date('session_date');
            $table->date('follow_up_date')->nullable();
            $table->string('session_type', 30);
            $table->string('intervention_type', 20)->nullable();
            $table->text('notes');
            $table->text('action_taken')->nullable();
            $table->string('status_after_session', 30)->nullable();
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

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action', 50);
            $table->string('model_type', 50)->nullable();
            $table->text('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
        });

        $structure = Mockery::mock(AcademicStructureRepository::class);
        $structure->shouldReceive('studentPlacements')->andReturn([
            501 => [],
            502 => [],
            503 => [],
        ]);
        $structure->shouldReceive('studentIdsInDepartment')->andReturn([501, 502, 503]);
        $this->app->instance(AcademicStructureRepository::class, $structure);

        $calendar = Mockery::mock(CalendarRepository::class);
        $calendar->shouldReceive('activePeriod')->andReturn('Midterm');
        $this->app->instance(CalendarRepository::class, $calendar);
    }

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    protected function controller(): DashboardController
    {
        return new DashboardController(new RecommendationTextService());
    }

    public function test_the_financial_context_partial_renders_an_overdue_snapshot(): void
    {
        $html = view('counselor.partials.financial-context', [
            'financial' => [
                'has_record' => true,
                'status' => 'Overdue',
                'balance' => 23712.0,
                'due_date' => '2025-01-15',
                'days_overdue' => 183,
            ],
            'hasFinancialRisk' => true,
            'financialCapturedAt' => '2025-02-01 10:00:00',
            'financialSnapshotMissing' => false,
        ])->render();

        $this->assertStringContainsString('Financial Context', $html);
        $this->assertStringContainsString('Overdue', $html);
        $this->assertStringContainsString('23,712.00', $html);
        $this->assertStringContainsString('183', $html);
        $this->assertStringContainsString('Financial risk flag', $html);
        $this->assertStringContainsString('Log finance follow-up', $html);
    }

    public function test_the_financial_context_partial_marks_a_missing_snapshot(): void
    {
        $html = view('counselor.partials.financial-context', [
            'financial' => [
                'has_record' => false,
                'status' => 'No Record',
                'balance' => 0,
            ],
            'hasFinancialRisk' => false,
            'financialCapturedAt' => null,
            'financialSnapshotMissing' => true,
        ])->render();

        $this->assertStringContainsString('Financial snapshot not recorded', $html);
    }

    public function test_the_case_financial_badge_renders_the_flag_and_balance(): void
    {
        $case = (object) [
            'financial_status' => 'Overdue',
            'financial_balance' => 23712.0,
            'has_financial_risk' => true,
        ];

        $html = view('counselor.partials.case-financial-badge', ['case' => $case])->render();

        $this->assertStringContainsString('Overdue', $html);
        $this->assertStringContainsString('23,712.00', $html);
    }

    public function test_the_recommendation_actions_partial_highlights_a_finance_referral(): void
    {
        $html = view('counselor.partials.recommendation-actions', [
            'actions' => [[
                'action' => 'finance_referral',
                'details' => 'Refer to the Finance Office for a tuition payment plan.',
                'priority' => 'medium',
            ]],
            'forwardedText' => '[medium] Finance referral: Refer to the Finance Office for a tuition payment plan.',
        ])->render();

        $this->assertStringContainsString('Finance referral included', $html);
        $this->assertStringContainsString('Finance referral', $html);
        $this->assertStringContainsString('Refer to the Finance Office', $html);
    }

    public function test_the_recommendation_actions_partial_detects_finance_prose(): void
    {
        $html = view('counselor.partials.recommendation-actions', [
            'actions' => [],
            'forwardedText' => 'Coordinate with the Finance Office about the tuition balance.',
        ])->render();

        $this->assertStringContainsString('Finance referral included', $html);
    }

    public function test_the_financial_progress_partial_shows_a_resolved_balance(): void
    {
        $html = view('counselor.partials.financial-progress', [
            'financialBefore' => [
                'has_record' => true,
                'status' => 'Overdue',
                'balance' => 23712.0,
            ],
            'financialAfter' => [
                'has_record' => true,
                'status' => 'Paid',
                'balance' => 0.0,
            ],
            'improvement' => 0,
        ])->render();

        $this->assertStringContainsString('Financial issue resolved', $html);
        $this->assertStringContainsString('risk score will update', $html);
    }

    public function test_the_financial_progress_partial_flags_a_missing_baseline(): void
    {
        $html = view('counselor.partials.financial-progress', [
            'financialBefore' => [
                'has_record' => false,
                'status' => 'No Record',
                'balance' => 0,
            ],
            'financialAfter' => [
                'has_record' => false,
                'status' => 'No Record',
                'balance' => 0,
            ],
        ])->render();

        $this->assertStringContainsString('No financial baseline', $html);
    }

    protected function seedCaseload(): void
    {
        $now = now();

        foreach ([501, 502, 503] as $index => $studentId) {
            DB::table('cases')->insert([
                'id' => 10 + $index,
                'student_id' => $studentId,
                'counselor_id' => 1,
                'status' => 'In Progress',
                'priority' => 'High',
                'escalated_at' => $now,
                'risk_score_at_escalation' => 80,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        DB::table('risk_scores')->insert([
            [
                'student_id' => 501,
                'grading_period' => 'Midterm',
                'school_year' => '2024-2025',
                'semester' => '1st',
                'risk_score' => 88,
                'risk_level' => 'High',
                'financial_status' => 'Overdue',
                'financial_balance' => 23712.00,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'student_id' => 502,
                'grading_period' => 'Midterm',
                'school_year' => '2024-2025',
                'semester' => '1st',
                'risk_score' => 76,
                'risk_level' => 'High',
                'financial_status' => 'Overdue',
                'financial_balance' => 1000.00,
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'student_id' => 503,
                'grading_period' => 'Midterm',
                'school_year' => '2024-2025',
                'semester' => '1st',
                'risk_score' => 40,
                'risk_level' => 'Low',
                'financial_status' => 'Paid',
                'financial_balance' => 0.00,
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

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
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    protected function seedCaseForSession(): void
    {
        DB::table('cases')->insert([
            'id' => 10,
            'student_id' => 501,
            'counselor_id' => 1,
            'status' => 'In Progress',
            'priority' => 'High',
            'escalated_at' => now(),
            'risk_score_at_escalation' => 80,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_the_financial_filter_returns_flagged_and_overdue_students(): void
    {
        $this->seedCaseload();

        $controller = $this->controller();
        $method = new ReflectionMethod($controller, 'financialStudentIdsForFilter');
        $method->setAccessible(true);

        $risk = $method->invoke($controller, 'risk', [501, 502, 503]);
        sort($risk);
        $this->assertSame([501, 502], $risk);

        $overdue = $method->invoke($controller, 'overdue', [501, 502, 503]);
        sort($overdue);
        $this->assertSame([501, 502], $overdue);

        $this->assertSame([503], $method->invoke($controller, 'paid', [501, 502, 503]));
    }

    public function test_the_statistics_count_financial_risk_in_the_caseload(): void
    {
        $this->seedCaseload();

        $controller = $this->controller();
        $method = new ReflectionMethod($controller, 'getStatistics');
        $method->setAccessible(true);

        $stats = $method->invoke($controller, 1, null, 'Midterm', '2024-2025');

        $this->assertSame(2, $stats['financial_risk']);
        $this->assertSame(24712.0, (float) $stats['financial_balance']);
    }

    public function test_store_session_saves_the_financial_focus(): void
    {
        $this->seedCaseForSession();

        $request = Request::create('/counselor/case/10/session', 'POST', [
            'session_date' => '2026-12-01',
            'session_type' => 'In-person',
            'intervention_type' => 'Financial',
            'notes' => 'Discussed the payment plan with the student.',
            'action_taken' => 'Referred to Finance Office',
            'status_after_session' => 'In Progress',
        ]);

        $this->controller()->storeSession($request, 10);

        $session = DB::table('case_sessions')->where('case_id', 10)->first();

        $this->assertNotNull($session);
        $this->assertSame('Financial', $session->intervention_type);
    }

    public function test_store_session_rejects_an_unknown_focus(): void
    {
        $this->seedCaseForSession();

        $request = Request::create('/counselor/case/10/session', 'POST', [
            'session_date' => '2026-12-01',
            'session_type' => 'In-person',
            'intervention_type' => 'Bogus',
            'notes' => 'Discussed the payment plan with the student.',
            'status_after_session' => 'In Progress',
        ]);

        $this->expectException(ValidationException::class);

        $this->controller()->storeSession($request, 10);
    }
}
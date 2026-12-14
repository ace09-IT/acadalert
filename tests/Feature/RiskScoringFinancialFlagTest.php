<?php

namespace Tests\Feature;

use App\Http\Controllers\AcademicHead\RiskScoringController;
use App\Repositories\Api\AcademicStructureRepository;
use App\Services\RiskScoringService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class RiskScoringFinancialFlagTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('flags');
        Schema::create('flags', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->string('grading_period', 12);
            $table->string('school_year', 9);
            $table->string('semester', 4)->nullable();
            $table->string('flag_type', 40);
            $table->string('severity', 20);
            $table->text('message')->nullable();
            $table->boolean('is_acknowledged')->default(false);
            $table->timestamp('escalated_to_counselor_at')->nullable();
            $table->integer('consecutive_periods_count')->default(0);
            $table->timestamps();
        });

        // generateFlags() only reads risk_scores for High-risk rows; this test
        // uses Low-risk rows but the table is created so the controller can run.
        Schema::dropIfExists('risk_scores');
        Schema::create('risk_scores', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->string('grading_period', 12);
            $table->string('school_year', 9);
            $table->integer('risk_score');
            $table->string('risk_level', 10);
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    protected function scoringResult(): array
    {
        return [
            'success' => true,
            'message' => 'ok',
            'processed' => 2,
            'students' => [
                [
                    'student_id' => 1,
                    'risk_score' => 30,
                    'risk_level' => 'Low',
                    'financial_status' => 'Overdue',
                    'financial_balance' => 23712.0,
                ],
                [
                    'student_id' => 2,
                    'risk_score' => 20,
                    'risk_level' => 'Low',
                    'financial_status' => 'Paid',
                    'financial_balance' => 0.0,
                ],
            ],
        ];
    }

    protected function controller(): RiskScoringController
    {
        $structure = Mockery::mock(AcademicStructureRepository::class);
        $structure->shouldReceive('isBlockInDepartment')->andReturn(true);
        $this->app->instance(AcademicStructureRepository::class, $structure);

        $service = Mockery::mock(RiskScoringService::class);
        $service->shouldReceive('processBlock')->andReturn($this->scoringResult());

        return new RiskScoringController($service);
    }

    protected function request(): Request
    {
        $request = Request::create('/academic-head/block/7/run-scoring', 'POST', [
            'period' => 'Midterm',
            'school_year' => '2024-2025',
        ]);
        $request->attributes->set('department_id', 3);

        return $request;
    }

    public function test_an_overdue_student_gets_one_medium_financial_risk_flag(): void
    {
        $response = $this->controller()->runScoring($this->request(), 7);

        $this->assertTrue($response->getData(true)['success']);

        $flags = DB::table('flags')->where('flag_type', 'financial_risk')->get();

        $this->assertCount(1, $flags);
        $this->assertSame(1, (int) $flags->first()->student_id);
        $this->assertSame('medium', $flags->first()->severity);
        $this->assertSame(0, DB::table('flags')->where('flag_type', 'high_risk')->count());
    }

    public function test_the_financial_flag_is_not_duplicated_across_runs(): void
    {
        $controller = $this->controller();

        $controller->runScoring($this->request(), 7);
        $controller->runScoring($this->request(), 7);

        $this->assertSame(1, DB::table('flags')->where('flag_type', 'financial_risk')->count());
    }
}
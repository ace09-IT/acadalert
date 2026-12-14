<?php

namespace Tests\Feature;

use App\Http\Controllers\AcademicHead\ReportController;
use App\Models\User;
use App\Services\Reports\EndOfTermReportInsightService;
use App\Services\Reports\EndOfTermReportService;
use App\Services\Reports\ReportPdfCacheService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Tests\TestCase;

class ReportPdfInvalidationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        Schema::dropIfExists('end_of_term_reports');
        Schema::create('end_of_term_reports', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('department_id');
            $table->string('school_year', 9);
            $table->string('semester', 4);
            $table->string('grading_period', 12);
            $table->unsignedTinyInteger('period_number')->default(1);
            $table->unsignedInteger('total_monitored')->default(0);
            $table->unsignedInteger('low_count')->default(0);
            $table->unsignedInteger('moderate_count')->default(0);
            $table->unsignedInteger('high_count')->default(0);
            $table->decimal('low_percentage', 5, 2)->default(0);
            $table->decimal('moderate_percentage', 5, 2)->default(0);
            $table->decimal('high_percentage', 5, 2)->default(0);
            $table->string('previous_grading_period', 12)->nullable();
            $table->longText('snapshot');
            $table->string('digest', 64);
            $table->unsignedBigInteger('generated_by')->nullable();
            $table->timestamp('generated_at')->nullable();
            $table->boolean('is_shared')->default(false);
            $table->json('shared_roles')->nullable();
            $table->timestamp('shared_at')->nullable();
            $table->unsignedBigInteger('shared_by')->nullable();
            $table->timestamps();
        });

        Schema::dropIfExists('audit_logs');
        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action', 50);
            $table->string('model_type', 100)->nullable();
            $table->text('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    protected function user(): User
    {
        $user = new User();
        $user->id = 1;
        $user->name = 'Academic Head';
        $user->email = 'head@test';
        $user->role = 'academic_head';

        return $user;
    }

    protected function existingReport(): void
    {
        DB::table('end_of_term_reports')->insert([
            'id' => 1,
            'department_id' => 3,
            'school_year' => '2024-2025',
            'semester' => '1st',
            'grading_period' => 'Midterm',
            'digest' => str_repeat('a', 64),
            'snapshot' => '{}',
            'generated_by' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    public function test_deleting_a_report_removes_its_cached_pdf(): void
    {
        $this->existingReport();

        $cache = Mockery::mock(ReportPdfCacheService::class);
        $cache->shouldReceive('forget')->once()->with(1)->andReturn(1);

        $request = Request::create('/academic-head/reports/1', 'DELETE');
        $request->attributes->set('department_id', 3);

        $response = (new ReportController(null, $cache))->destroy($request, 1);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame(0, DB::table('end_of_term_reports')->count());
    }

    public function test_regenerating_a_report_forgets_the_old_pdf_and_warms_the_new_one(): void
    {
        $this->actingAs($this->user());
        $this->existingReport();

        $snapshot = [
            'meta' => [
                'department' => ['id' => 3, 'code' => 'CCS', 'name' => 'CCS'],
                'school_year' => '2024-2025',
                'semester' => '1st',
                'grading_period' => 'Midterm',
                'period_number' => 2,
                'period_count' => 3,
                'previous_period' => 'Prelim',
                'generated_at' => '2026-03-01 10:00:00',
                'generated_by' => ['id' => 1, 'name' => 'Academic Head'],
            ],
            'totals' => ['monitored' => 10],
            'counts_by_level' => ['Low' => 5, 'Moderate' => 3, 'High' => 2],
            'percentages_by_level' => ['Low' => 50.0, 'Moderate' => 30.0, 'High' => 20.0],
        ];

        $newDigest = str_repeat('b', 64);

        $service = Mockery::mock(EndOfTermReportService::class);
        $service->shouldReceive('buildSnapshot')->andReturn($snapshot);
        $service->shouldReceive('digest')->andReturn($newDigest);
        $service->shouldReceive('canonicalJson')->andReturn('{}');
        $service->shouldReceive('renderPdf')->once()->andReturn('%PDF-1.4 regenerated');

        $insights = Mockery::mock(EndOfTermReportInsightService::class);
        $insights->shouldReceive('forReport')->once()->andReturn([]);
        $this->app->instance(EndOfTermReportInsightService::class, $insights);

        $cache = Mockery::mock(ReportPdfCacheService::class);
        $cache->shouldReceive('forget')->once()->with(1)->andReturn(1);
        $cache->shouldReceive('put')->once()->with(1, $newDigest, '%PDF-1.4 regenerated');

        $request = Request::create('/academic-head/reports/generate', 'POST', [
            'school_year' => '2024-2025',
            'semester' => '1st',
            'grading_period' => 'Midterm',
        ]);
        $request->attributes->set('department_id', 3);

        $response = (new ReportController($service, $cache))->generate($request);

        $this->assertSame(302, $response->getStatusCode());
        $this->assertSame($newDigest, DB::table('end_of_term_reports')->where('id', 1)->value('digest'));
    }
}
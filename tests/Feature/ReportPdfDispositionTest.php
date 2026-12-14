<?php

namespace Tests\Feature;

use App\Http\Controllers\AcademicHead\ReportController;
use App\Repositories\Api\StaffRepository;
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

class ReportPdfDispositionTest extends TestCase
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
            $table->string('digest', 64);
            $table->longText('snapshot');
            $table->unsignedBigInteger('generated_by')->nullable();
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

        DB::table('end_of_term_reports')->insert([
            'id' => 1,
            'department_id' => 3,
            'school_year' => '2024-2025',
            'semester' => '1st',
            'grading_period' => 'Midterm',
            'digest' => str_repeat('a', 64),
            'snapshot' => json_encode([
                'meta' => [
                    'school_year' => '2024-2025',
                    'semester' => '1st',
                    'grading_period' => 'Midterm',
                    'department' => ['code' => 'CCS', 'name' => 'College of Computer Studies'],
                    'generated_by' => ['id' => 1, 'name' => 'Academic Head'],
                    'generated_at' => '2026-03-01 10:00:00',
                    'formula_version' => '1.0',
                    'ai_used' => false,
                    'computation' => 'deterministic-rule-based',
                    'external_service_calls' => 0,
                ],
                'counts_by_level' => ['Low' => 0, 'Moderate' => 0, 'High' => 0],
                'percentages_by_level' => ['Low' => 0, 'Moderate' => 0, 'High' => 0],
            ]),
            'generated_by' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // The snapshot already carries the generator name, so neither path should
        // need a Mock API lookup.
        $staff = Mockery::mock(StaffRepository::class);
        $staff->shouldNotReceive('userName');
        $this->app->instance(StaffRepository::class, $staff);

        // Insights are computed only on a cache miss.
        $insights = Mockery::mock(EndOfTermReportInsightService::class);
        $insights->shouldReceive('forReport')->once()->andReturn([]);
        $this->app->instance(EndOfTermReportInsightService::class, $insights);
    }

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    protected function controller(): ReportController
    {
        $service = Mockery::mock(EndOfTermReportService::class);
        $service->shouldReceive('renderPdf')->once()->andReturn('%PDF-1.4 fake');

        return new ReportController($service);
    }

    protected function body($response): string
    {
        if (method_exists($response, 'getFile') && $response->getFile() !== null) {
            return (string) $response->getFile()->getContent();
        }

        return (string) $response->getContent();
    }

    protected function request(array $query = []): Request
    {
        $request = Request::create('/academic-head/reports/1/pdf', 'GET', $query);
        $request->attributes->set('department_id', 3);

        return $request;
    }

    public function test_the_default_pdf_response_is_a_forced_download(): void
    {
        $response = $this->controller()->download($this->request(), 1);

        $this->assertStringContainsString('application/pdf', (string) $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('attachment;', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('filename=', (string) $response->headers->get('Content-Disposition'));
        $this->assertSame('%PDF-1.4 fake', $this->body($response));
    }

    public function test_inline_and_stream_serve_the_cached_pdf_without_rendering_twice(): void
    {
        $controller = $this->controller();

        $inline = $controller->download($this->request(['inline' => 1]), 1);
        $stream = $controller->download($this->request(['stream' => 1]), 1);
        $download = $controller->download($this->request(), 1);

        foreach ([$inline, $stream] as $response) {
            $this->assertStringStartsWith('inline;', (string) $response->headers->get('Content-Disposition'));
            $this->assertSame('%PDF-1.4 fake', $this->body($response));
        }

        $this->assertStringStartsWith('attachment;', (string) $download->headers->get('Content-Disposition'));
        $this->assertSame('%PDF-1.4 fake', $this->body($download));

        // renderPdf() and forReport() are `once()`: the 2nd and 3rd requests
        // were served from the disk cache without re-rendering.
        $cache = new ReportPdfCacheService();
        $this->assertTrue($cache->exists(1, str_repeat('a', 64)));
        $this->assertFileExists($cache->absolutePath(1, str_repeat('a', 64)));
    }
}
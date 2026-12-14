<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AcademicHeadNavigationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class AcademicHeadReportPrintButtonTest extends TestCase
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

        Schema::dropIfExists('risk_thresholds');
        Schema::create('risk_thresholds', function (Blueprint $table) {
            $table->id();
            $table->integer('low_threshold')->default(40);
            $table->integer('moderate_threshold')->default(70);
            $table->integer('high_threshold')->default(71);
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        Mockery::close();

        parent::tearDown();
    }

    protected function reportsView(): \Illuminate\View\View
    {
        $report = (object) [
            'id' => 42,
            'grading_period' => 'Midterm',
            'semester' => '1st',
            'school_year' => '2024-2025',
            'total_monitored' => 120,
            'high_count' => 15,
            'moderate_count' => 45,
            'low_count' => 60,
            'high_percentage' => 12.5,
            'previous_grading_period' => 'Prelim',
            'generated_at' => '2026-03-01 10:00:00',
            'generated_by_name' => 'Academic Head',
            'is_shared' => false,
        ];

        return view('academic-head.reports', [
            'department' => (object) ['code' => 'CCS', 'name' => 'College of Computer Studies'],
            'reports' => new Collection([$report]),
            'periodPlan' => [],
            'schoolYear' => '2024-2025',
            'semester' => '1st',
            'schoolYears' => ['2024-2025'],
            'periods' => ['Prelim', 'Midterm', 'Finals'],
        ]);
    }

    public function test_each_stored_report_row_has_a_print_button_that_opens_the_pdf_inline(): void
    {
        $html = $this->reportsView()->render();

        $this->assertStringContainsString('fa-print', $html);
        $this->assertStringContainsString('title="Print report (opens the PDF)"', $html);
        $this->assertStringContainsString('/academic-head/reports/42/pdf?inline=1', $html);
        $this->assertStringContainsString('target="_blank"', $html);
    }

    public function test_the_existing_view_pdf_and_delete_actions_remain(): void
    {
        $html = $this->reportsView()->render();

        $this->assertStringContainsString('fa-eye', $html);
        $this->assertStringContainsString('fa-file-pdf', $html);
        $this->assertStringContainsString('fa-trash', $html);
        $this->assertStringContainsString('/academic-head/reports/42/pdf', $html);

        // The Download PDF link must stay a clean attachment URL (no ?inline=1).
        $this->assertStringContainsString(
            'href="' . route('academic-head.reports.pdf', 42) . '"',
            $html
        );
    }
}
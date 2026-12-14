<?php

namespace App\Console\Commands;

use App\Repositories\Api\StaffRepository;
use App\Services\Reports\EndOfTermReportInsightService;
use App\Services\Reports\EndOfTermReportService;
use App\Services\Reports\ReportPdfCacheService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PrimeReportPdfsCommand extends Command
{
    protected $signature = 'reports:prime-pdfs
                            {--department= : Only prime reports for this department id}
                            {--force : Re-render even when a cached PDF already exists}';

    protected $description = 'Pre-generate and cache the PDF for stored end-of-term reports.';

    public function handle(
        EndOfTermReportService $reports,
        EndOfTermReportInsightService $insights,
        ReportPdfCacheService $cache,
        StaffRepository $staff
    ): int {
        $query = DB::table('end_of_term_reports')->orderBy('id');

        if ($this->option('department')) {
            $query->where('department_id', (int) $this->option('department'));
        }

        $rows = $query->get();

        if ($rows->isEmpty()) {
            $this->info('No stored end-of-term reports found.');

            return self::SUCCESS;
        }

        $bar = $this->output->createProgressBar($rows->count());
        $bar->start();

        $failed = 0;

        foreach ($rows as $report) {
            $reportId = (int) $report->id;
            $digest = (string) $report->digest;

            if (!$this->option('force') && $cache->exists($reportId, $digest)) {
                $bar->advance();
                continue;
            }

            try {
                $snapshot = json_decode((string) $report->snapshot, true);
                $snapshot = is_array($snapshot) ? $snapshot : [];

                $generatorName = (string) ($snapshot['meta']['generated_by']['name'] ?? '')
                    ?: ($staff->userName($report->generated_by) ?? 'Academic Head');

                $pdf = $reports->renderPdf($snapshot, $generatorName, $insights->forReport($snapshot));
                $cache->put($reportId, $digest, $pdf);
            } catch (\Throwable $e) {
                $failed++;
                Log::warning('reports:prime-pdfs failed for a stored report', [
                    'report_id' => $reportId,
                    'error' => $e->getMessage(),
                ]);
            }

            $bar->advance();
        }

        $bar->finish();
        $this->newLine(2);
        $this->info(sprintf(
            'Primed %d report(s)%s.',
            $rows->count(),
            $failed > 0 ? ' with ' . $failed . ' failure(s)' : ''
        ));

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
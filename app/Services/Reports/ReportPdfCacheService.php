<?php

namespace App\Services\Reports;

use Illuminate\Support\Facades\Storage;

/**
 * Disk cache for rendered end-of-term report PDFs.
 *
 * The PDF is deterministic for a given snapshot, so the cache key is the
 * report id + snapshot digest. A renderer version is appended so a change to
 * the PDF layout never serves a stale document: bump RENDER_VERSION whenever
 * PdfReportWriter / renderPdf output changes.
 */
class ReportPdfCacheService
{
    public const RENDER_VERSION = '1';

    protected const DIRECTORY = 'reports';

    public function path(int $reportId, string $digest): string
    {
        $safeDigest = preg_replace('/[^a-f0-9]/i', '', $digest) ?: 'nodigest';

        return self::DIRECTORY . '/report_' . $reportId . '_' . $safeDigest
            . '_v' . self::RENDER_VERSION . '.pdf';
    }

    public function exists(int $reportId, string $digest): bool
    {
        return Storage::disk('local')->exists($this->path($reportId, $digest));
    }

    public function absolutePath(int $reportId, string $digest): string
    {
        return Storage::disk('local')->path($this->path($reportId, $digest));
    }

    /**
     * Write the PDF atomically: a unique temp file is renamed into place, so a
     * concurrent reader never sees a partially written document.
     */
    public function put(int $reportId, string $digest, string $bytes): string
    {
        $disk = Storage::disk('local');
        $disk->makeDirectory(self::DIRECTORY);

        $path = $this->path($reportId, $digest);
        $tmp = $path . '.' . bin2hex(random_bytes(4)) . '.tmp';

        $disk->put($tmp, $bytes);

        if ($disk->exists($path)) {
            $disk->delete($path);
        }

        $disk->move($tmp, $path);

        return $path;
    }

    /** Delete every cached variant (digest / render version) for one report. */
    public function forget(int $reportId): int
    {
        $disk = Storage::disk('local');

        if (!$disk->exists(self::DIRECTORY)) {
            return 0;
        }

        $prefix = self::DIRECTORY . '/report_' . $reportId . '_';

        $deleted = 0;

        foreach ($disk->files(self::DIRECTORY) as $file) {
            if (str_starts_with($file, $prefix)) {
                $disk->delete($file);
                $deleted++;
            }
        }

        return $deleted;
    }
}
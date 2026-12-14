<?php

namespace Tests\Feature;

use App\Services\Reports\ReportPdfCacheService;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportPdfCacheServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
    }

    public function test_it_writes_and_reads_a_versioned_pdf(): void
    {
        $cache = new ReportPdfCacheService();
        $digest = str_repeat('a', 64);

        $this->assertFalse($cache->exists(7, $digest));

        $path = $cache->put(7, $digest, '%PDF-1.4 test');

        $this->assertSame(
            'reports/report_7_' . $digest . '_v' . ReportPdfCacheService::RENDER_VERSION . '.pdf',
            $path
        );
        $this->assertTrue($cache->exists(7, $digest));
        $this->assertSame('%PDF-1.4 test', Storage::disk('local')->get($path));
        $this->assertFileExists($cache->absolutePath(7, $digest));
    }

    public function test_forget_removes_every_variant_for_one_report_only(): void
    {
        $cache = new ReportPdfCacheService();

        $cache->put(1, str_repeat('a', 64), 'a');
        $cache->put(1, str_repeat('b', 64), 'b');
        $cache->put(2, str_repeat('c', 64), 'c');

        $this->assertSame(2, $cache->forget(1));

        $this->assertFalse($cache->exists(1, str_repeat('a', 64)));
        $this->assertFalse($cache->exists(1, str_repeat('b', 64)));
        $this->assertTrue($cache->exists(2, str_repeat('c', 64)));
    }

    public function test_a_non_hex_digest_is_sanitized(): void
    {
        $cache = new ReportPdfCacheService();

        $path = $cache->path(3, 'ZZZ-XXX');

        $this->assertSame(
            'reports/report_3_nodigest_v' . ReportPdfCacheService::RENDER_VERSION . '.pdf',
            $path
        );
        $this->assertStringNotContainsString('..', $path);
    }
}
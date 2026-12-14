<?php

namespace Tests\Feature;

use Tests\TestCase;

class ReportPrintModeTest extends TestCase
{
    protected function render(): string
    {
        return view('reports.partials.print-mode')->render();
    }

    public function test_the_print_stylesheet_hides_the_app_chrome_in_both_themes(): void
    {
        $html = $this->render();

        $this->assertStringContainsString('@media print', $html);
        $this->assertStringContainsString('nav.navbar', $html);
        $this->assertStringContainsString('#sidebar-wrapper', $html);
        $this->assertStringContainsString('[data-page-header]', $html);
        $this->assertStringContainsString('#page-content-wrapper', $html);

        // Ink-friendly overrides so dark and light themes print the same.
        $this->assertStringContainsString('color-scheme: light', $html);
        $this->assertStringContainsString('background: #fff', $html);
    }

    public function test_the_html_preview_no_longer_auto_prints(): void
    {
        $html = $this->render();

        // The Print button now opens the PDF directly; the preview keeps only
        // the CSS fallback for Ctrl+P.
        $this->assertStringContainsString('@media print', $html);
        $this->assertStringNotContainsString('window.print()', $html);
    }
}
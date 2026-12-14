<?php

namespace Tests\Feature;

use Tests\TestCase;

class StudentTuitionBannerTest extends TestCase
{
    protected function render(array $payment): string
    {
        return view('student.partials.tuition-banner', ['payment' => $payment])->render();
    }

    public function test_an_overdue_balance_renders_a_danger_banner_with_the_balance_and_age(): void
    {
        $html = $this->render([
            'status' => 'Overdue',
            'balance' => 23712.0,
            'days_overdue' => 183,
        ]);

        $this->assertStringContainsString('alert-danger', $html);
        $this->assertStringContainsString('Overdue tuition balance', $html);
        $this->assertStringContainsString('23,712.00', $html);
        $this->assertStringContainsString('183 day(s) overdue', $html);
        $this->assertStringContainsString('Contact my counselor', $html);
    }

    public function test_an_unpaid_balance_renders_a_warning_banner(): void
    {
        $html = $this->render([
            'status' => 'Unpaid',
            'balance' => 12000.0,
            'days_overdue' => 0,
        ]);

        $this->assertStringContainsString('alert-warning', $html);
        $this->assertStringContainsString('Unpaid tuition balance', $html);
        $this->assertStringContainsString('12,000.00', $html);
    }

    public function test_paid_partial_and_missing_records_render_no_banner(): void
    {
        foreach ([
            ['status' => 'Paid', 'balance' => 0.0],
            ['status' => 'Partial', 'balance' => 5000.0],
            ['status' => 'No Record', 'balance' => 0.0],
        ] as $payment) {
            $this->assertSame('', trim($this->render($payment)));
        }
    }
}
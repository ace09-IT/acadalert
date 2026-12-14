<?php

namespace Tests\Unit;

use App\Services\AIStudioApiService;
use App\Services\RiskThresholdService;
use Tests\TestCase;

class AIStudioRiskPromptTest extends TestCase
{
    protected function student(): array
    {
        return [
            'id' => 7,
            'name' => 'Juan Dela Cruz',
            'student_number' => 'UDD-2024-001',
            'subjects' => [
                ['subject_code' => 'IT101', 'subject_name' => 'Computing', 'numerical_grade' => 68.5],
            ],
            'avg_grade' => 68.5,
            'total_subjects' => 1,
            'failing_subjects' => 1,
            'attendance_rate' => 72.0,
            'absences' => 4,
            'lates' => 2,
            'payment_status' => 'Overdue',
            'outstanding_balance' => 23712.0,
            'tuition_amount' => 23712.0,
            'paid_amount' => 0.0,
            'payment_due_date' => '2026-05-28',
            'days_overdue' => 183,
            'previous_risk' => 'Moderate',
            'program' => 'BSIT',
        ];
    }

    protected function batchPrompt(array $bands = []): string
    {
        $service = app(AIStudioApiService::class);
        $method = new \ReflectionMethod($service, 'buildBatchRiskPrompt');
        $method->setAccessible(true);

        return $method->invoke($service, [$this->student()], $bands);
    }

    protected function singlePrompt(array $bands = []): string
    {
        $service = app(AIStudioApiService::class);
        $method = new \ReflectionMethod($service, 'buildRiskPrompt');
        $method->setAccessible(true);

        return $method->invoke($service, $this->student(), $bands);
    }

    public function test_the_batch_prompt_carries_the_configured_bands(): void
    {
        $prompt = $this->batchPrompt(['low_threshold' => 30, 'moderate_threshold' => 60, 'high_threshold' => 61]);

        $this->assertStringContainsString('- Low: 0-30', $prompt);
        $this->assertStringContainsString('- Moderate: 31-60', $prompt);
        $this->assertStringContainsString('- High: 61-100', $prompt);
        $this->assertStringNotContainsString('- Low: 0-40', $prompt);
        $this->assertStringNotContainsString('- High: 71-100', $prompt);
    }

    public function test_the_default_batch_prompt_renders_the_legacy_guidelines(): void
    {
        $prompt = $this->batchPrompt();

        $this->assertStringContainsString('- Low: 0-40', $prompt);
        $this->assertStringContainsString('- Moderate: 41-70', $prompt);
        $this->assertStringContainsString('- High: 71-100', $prompt);
        $this->assertStringContainsString('- High: 71-100', $this->batchPrompt(RiskThresholdService::DEFAULTS));
    }

    public function test_both_prompts_state_that_the_system_assigns_the_final_level(): void
    {
        $this->assertStringContainsString('assigned deterministically', $this->batchPrompt());
        $this->assertStringContainsString('assigned deterministically', $this->singlePrompt());
    }

    public function test_the_single_student_prompt_carries_the_configured_bands(): void
    {
        $prompt = $this->singlePrompt(['low_threshold' => 10, 'moderate_threshold' => 50, 'high_threshold' => 51]);

        $this->assertStringContainsString('- Low: 0-10', $prompt);
        $this->assertStringContainsString('- Moderate: 11-50', $prompt);
        $this->assertStringContainsString('- High: 51-100', $prompt);
    }

    public function test_the_prompt_still_carries_every_student_field_and_subject_grade(): void
    {
        $prompt = $this->batchPrompt();

        $this->assertStringContainsString('student_id: 7', $prompt);
        $this->assertStringContainsString('avg_grade: 68.5', $prompt);
        $this->assertStringContainsString('IT101 Computing: 68.5', $prompt);
        $this->assertStringContainsString('attendance_rate: 72', $prompt);
        $this->assertStringContainsString('previous_risk: Moderate', $prompt);
    }

    public function test_the_batch_prompt_carries_the_financial_status_and_weighting_guidance(): void
    {
        $prompt = $this->batchPrompt();

        $this->assertStringContainsString('payment_status: Overdue', $prompt);
        $this->assertStringContainsString('outstanding_balance: 23712', $prompt);
        $this->assertStringContainsString('payment_due_date: 2026-05-28', $prompt);
        $this->assertStringContainsString('days_overdue: 183', $prompt);
        $this->assertStringContainsString('CONTRIBUTING risk factor', $prompt);
        $this->assertStringContainsString('overdue tuition', $prompt);
        $this->assertStringContainsString('Paid or No Record', $prompt);
    }

    public function test_the_single_prompt_carries_the_financial_status(): void
    {
        $prompt = $this->singlePrompt();

        $this->assertStringContainsString('Payment status: Overdue', $prompt);
        $this->assertStringContainsString('Outstanding balance: 23712', $prompt);
        $this->assertStringContainsString('Payment due date: 2026-05-28', $prompt);
    }

    public function test_missing_payment_data_degrades_to_no_record_without_failing(): void
    {
        $student = $this->student();

        unset(
            $student['payment_status'],
            $student['outstanding_balance'],
            $student['tuition_amount'],
            $student['paid_amount'],
            $student['payment_due_date'],
            $student['days_overdue']
        );

        $service = app(AIStudioApiService::class);
        $method = new \ReflectionMethod($service, 'buildBatchRiskPrompt');
        $method->setAccessible(true);

        $prompt = $method->invoke($service, [$student], []);

        $this->assertStringContainsString('payment_status: No Record', $prompt);
        $this->assertStringContainsString('outstanding_balance: 0', $prompt);
    }
}
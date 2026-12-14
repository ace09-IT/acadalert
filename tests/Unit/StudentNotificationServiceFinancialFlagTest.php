<?php

namespace Tests\Unit;

use App\Services\StudentNotificationService;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class StudentNotificationServiceFinancialFlagTest extends TestCase
{
    public function test_the_financial_risk_flag_has_a_student_facing_message(): void
    {
        $message = StudentNotificationService::FLAG_MESSAGES['financial_risk'] ?? null;

        $this->assertNotNull($message);
        $this->assertStringContainsString('tuition', strtolower($message));
        $this->assertStringContainsString('finance office', strtolower($message));
    }

    public function test_a_stored_financial_risk_flag_surfaces_that_message(): void
    {
        Schema::dropIfExists('flags');
        Schema::create('flags', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->string('flag_type', 40);
            $table->text('message')->nullable();
            $table->boolean('is_acknowledged')->default(false);
            $table->timestamps();
        });

        DB::table('flags')->insert([
            'student_id' => 501,
            'flag_type' => 'financial_risk',
            'message' => null,
            'is_acknowledged' => false,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $alerts = (new StudentNotificationService())->forStudent(501);

        $this->assertCount(1, $alerts);
        $this->assertSame(
            StudentNotificationService::FLAG_MESSAGES['financial_risk'],
            $alerts->first()->message
        );
    }
}
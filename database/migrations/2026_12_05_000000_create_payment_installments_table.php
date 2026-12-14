<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_installments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained('students')->cascadeOnDelete();
            $table->string('school_year', 9);
            $table->string('semester', 10);
            $table->string('fee_type', 50);
            $table->string('installment_period', 20);
            $table->unsignedTinyInteger('installment_order');
            $table->decimal('amount', 10, 2);
            $table->decimal('paid_amount', 10, 2)->default(0);
            $table->decimal('balance', 10, 2)->storedAs('amount - paid_amount');
            $table->date('due_date');
            $table->date('last_payment_date')->nullable();
            $table->string('status', 12)->default('Unpaid');
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->unique(['payment_id', 'installment_period']);
            $table->index(['student_id', 'school_year', 'semester']);
            $table->index(['installment_period', 'status', 'due_date']);
            $table->index('payment_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_installments');
    }
};
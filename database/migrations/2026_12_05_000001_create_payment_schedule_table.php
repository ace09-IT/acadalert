<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_schedule', function (Blueprint $table) {
            $table->id();
            $table->string('school_year', 9);
            $table->string('semester', 10);
            $table->string('installment_period', 20);
            $table->unsignedTinyInteger('installment_order');
            $table->date('due_date');
            $table->decimal('amount_weight', 5, 2)->default(25.00);
            $table->timestamps();

            $table->unique(['school_year', 'semester', 'installment_period'], 'payment_schedule_period_unique');
            $table->index(['school_year', 'semester']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_schedule');
    }
};
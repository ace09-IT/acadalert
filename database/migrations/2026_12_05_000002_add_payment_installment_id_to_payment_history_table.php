<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payment_history', function (Blueprint $table) {
            $table->unsignedBigInteger('payment_installment_id')->nullable()->after('payment_id');

            $table->index('payment_installment_id');
            $table->foreign('payment_installment_id')
                ->references('id')
                ->on('payment_installments')
                ->onDelete('set null');
        });
    }

    public function down(): void
    {
        Schema::table('payment_history', function (Blueprint $table) {
            $table->dropForeign(['payment_installment_id']);
            $table->dropIndex(['payment_installment_id']);
            $table->dropColumn('payment_installment_id');
        });
    }
};
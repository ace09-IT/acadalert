<?php

namespace Tests\Feature;

use App\Http\Controllers\Admin\DashboardController;
use App\Models\User;
use App\Repositories\Api\PaymentRepository;
use App\Services\Api\MirrorWriter;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class PaymentInstallmentRecordingTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::dropIfExists('payment_history');
        Schema::dropIfExists('payment_installments');
        Schema::dropIfExists('payments');
        Schema::dropIfExists('audit_logs');

        Schema::create('payments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('student_id');
            $table->string('school_year', 9);
            $table->string('semester', 10);
            $table->string('fee_type', 50);
            $table->decimal('amount', 10, 2);
            $table->decimal('paid_amount', 10, 2)->default(0);
            $table->decimal('balance', 10, 2)->storedAs('amount - paid_amount');
            $table->date('due_date');
            $table->date('last_payment_date')->nullable();
            $table->string('status', 12);
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();
        });

        Schema::create('payment_installments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('payment_id');
            $table->unsignedBigInteger('student_id');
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
            $table->string('status', 12);
            $table->unsignedBigInteger('updated_by');
            $table->timestamps();
        });

        Schema::create('payment_history', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('payment_id')->nullable();
            $table->unsignedBigInteger('payment_installment_id')->nullable();
            $table->string('action', 30);
            $table->string('old_status', 12)->nullable();
            $table->string('new_status', 12);
            $table->decimal('amount_changed', 10, 2)->default(0);
            $table->unsignedBigInteger('performed_by');
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('action', 60);
            $table->string('model_type', 60)->nullable();
            $table->text('new_values')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamps();
        });

        DB::table('payments')->insert([
            'id' => 1,
            'student_id' => 1,
            'school_year' => '2024-2025',
            'semester' => '1st',
            'fee_type' => 'Tuition',
            'amount' => 32500,
            'paid_amount' => 8788,
            'due_date' => '2026-01-15',
            'last_payment_date' => '2026-08-01',
            'status' => 'Partial',
            'updated_by' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $installments = [
            [1, 'Prelim', 1, 8125, 8125, '2025-12-16', 'Paid'],
            [2, 'Midterm', 2, 8125, 663, '2026-01-15', 'Overdue'],
            [3, 'Semi-Final', 3, 8125, 0, '2026-02-14', 'Overdue'],
            [4, 'Finals', 4, 8125, 0, '2026-03-16', 'Overdue'],
        ];

        foreach ($installments as [$id, $period, $order, $amount, $paid, $due, $status]) {
            DB::table('payment_installments')->insert([
                'id' => $id,
                'payment_id' => 1,
                'student_id' => 1,
                'school_year' => '2024-2025',
                'semester' => '1st',
                'fee_type' => 'Tuition',
                'installment_period' => $period,
                'installment_order' => $order,
                'amount' => $amount,
                'paid_amount' => $paid,
                'due_date' => $due,
                'last_payment_date' => $paid > 0 ? '2026-08-01' : null,
                'status' => $status,
                'updated_by' => 1,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        $admin = new User();
        $admin->id = 1;
        $admin->name = 'Admin';
        Auth::guard()->setUser($admin);
    }

    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_recording_a_period_payment_updates_the_installment_and_parent(): void
    {
        $payment = (object) [
            'id' => 1,
            'student_id' => 1,
            'school_year' => '2024-2025',
            'semester' => '1st',
            'fee_type' => 'Tuition',
            'amount' => '32500.00',
            'paid_amount' => '8788.00',
            'balance' => '23712.00',
            'due_date' => '2026-01-15',
            'status' => 'Partial',
        ];

        $repository = Mockery::mock(PaymentRepository::class);
        $repository->shouldReceive('find')->once()->with(1)->andReturn($payment);
        $this->app->instance(PaymentRepository::class, $repository);

        $mirror = Mockery::mock(MirrorWriter::class);
        $mirror->shouldReceive('defer')->once();
        $mirror->shouldReceive('updatedFromLocal')->twice();
        $mirror->shouldReceive('createdFromLocal')->once();
        $mirror->shouldReceive('flush')->once();

        $request = Request::create('/admin/payments/1/record', 'POST', [
            'amount' => 500,
            'payment_date' => '2026-12-05',
            'installment_period' => 'Midterm',
            'reference' => 'OR-1',
            'notes' => 'Test payment',
        ]);

        $response = (new DashboardController($mirror))->recordPayment($request, 1);
        $payload = $response->getData(true);

        $this->assertTrue($payload['success'], json_encode($payload['message'] ?? $payload['debug'] ?? $payload));
        $this->assertSame(6962.0, (float) $payload['new_balance']);
        $this->assertSame('Overdue', $payload['new_status']);
        $this->assertSame(23212.0, (float) $payload['new_overall_balance']);
        $this->assertSame('Overdue', $payload['new_overall_status']);

        $midterm = DB::table('payment_installments')->where('id', 2)->first();
        $parent = DB::table('payments')->where('id', 1)->first();

        $this->assertSame(1163.0, (float) $midterm->paid_amount);
        $this->assertSame(9288.0, (float) $parent->paid_amount);
        $this->assertSame('Overdue', $parent->status);

        $history = DB::table('payment_history')->first();
        $this->assertSame(2, (int) $history->payment_installment_id);
        $this->assertSame('Payment Received', $history->action);
    }
}
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentSchedule extends Model
{
    protected $table = 'payment_schedule';

    protected $fillable = [
        'school_year', 'semester', 'installment_period',
        'installment_order', 'due_date', 'amount_weight',
    ];

    protected $casts = [
        'installment_order' => 'integer',
        'due_date' => 'date',
        'amount_weight' => 'decimal:2',
    ];
}
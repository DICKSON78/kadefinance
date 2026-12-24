<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StatutoryPayment extends Model
{
    protected $fillable = ['institution_id', 'payroll_month', 'body', 'amount', 'amounts', 'paid_on', 'payment_method', 'reference_no', 'created_by'];

    protected $casts = ['paid_on' => 'date', 'amounts' => 'array', 'amount' => 'float'];
}

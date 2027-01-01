<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class StatutoryPayment extends Model
{
    protected $fillable = ['institution_id', 'payroll_month', 'body', 'amount', 'amounts', 'paid_on', 'payment_method', 'reference_no', 'created_by', 'reversed_at', 'reversed_by', 'reversal_reason'];

    protected $casts = ['paid_on' => 'date', 'amounts' => 'array', 'amount' => 'float', 'reversed_at' => 'datetime'];

    public function scopeStanding(Builder $query): void
    {
        $query->whereNull('reversed_at');
    }
}

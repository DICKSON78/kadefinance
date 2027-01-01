<?php

namespace App\Models;

use App\Services\Payroll;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An advance paid back outside the salary. */
class StaffAdvancePayment extends Model
{
    protected $fillable = ['institution_id', 'advance_id', 'amount', 'paid_on', 'payment_method', 'created_by'];

    protected $casts = ['amount' => 'decimal:2', 'paid_on' => 'date'];

    protected static function booted(): void
    {
        static::created(fn (self $payment) => app(Payroll::class)->refreshDrafts(null, $payment->advance->employee_id));
    }

    public function advance(): BelongsTo
    {
        return $this->belongsTo(StaffAdvance::class, 'advance_id');
    }
}

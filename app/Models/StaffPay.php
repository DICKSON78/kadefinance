<?php

namespace App\Models;

use App\Services\Payroll;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** The basic salary of an employee from one day on. */
class StaffPay extends Model
{
    protected $fillable = ['institution_id', 'employee_id', 'basic_salary', 'effective_from', 'reason', 'created_by'];

    protected $casts = ['basic_salary' => 'float', 'effective_from' => 'date'];

    protected static function booted(): void
    {
        $refresh = fn (self $pay) => app(Payroll::class)->refreshDrafts(null, $pay->employee_id);
        static::saved($refresh);
        static::deleted($refresh);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class, 'employee_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

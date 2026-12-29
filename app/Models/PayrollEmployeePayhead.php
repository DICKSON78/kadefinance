<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class PayrollEmployeePayhead extends Model
{
    use HasFactory;

    protected $fillable = [
        'employee_id', 'payhead_id', 'amount', 'effective_from', 'effective_to', 'is_active', 'created_by',
    ];

    protected $casts = [
        'effective_from' => 'date',
        'effective_to' => 'date',
        'is_active' => 'boolean',
        'amount' => 'decimal:2',
    ];

    /**
     * The payheads an employee has between two days, one of each: the newest agreement counts.
     *
     * @return Collection<int, self>
     */
    public static function inForce(PayrollEmployee $employee, CarbonInterface $from, CarbonInterface $to): Collection
    {
        return self::where('employee_id', $employee->id)->where('is_active', true)
            ->where(fn ($query) => $query->whereNull('effective_from')->orWhereDate('effective_from', '<=', $to))
            ->where(fn ($query) => $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $from))
            ->whereHas('payhead', fn ($payhead) => $payhead->where('status', 'Active'))
            ->with('payhead')->oldest('effective_from')->oldest('id')->get()->keyBy('payhead_id')->values()->toBase();
    }

    public function employee()
    {
        return $this->belongsTo(PayrollEmployee::class, 'employee_id');
    }

    public function payhead()
    {
        return $this->belongsTo(PayrollPayhead::class, 'payhead_id');
    }
}

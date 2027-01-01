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
            ->with(['payhead.rates', 'payhead.percentageOf'])->oldest('effective_from')->oldest('id')->get()->keyBy('payhead_id')->values()->toBase();
    }

    /** How much it is today, in words: an amount, or the rule it is worked out by. */
    public function says(): string
    {
        $payhead = $this->payhead;
        $amount = (float) $this->amount > 0 ? (float) $this->amount : (float) $payhead?->default_amount;

        return match (true) {
            $payhead === null => '—',
            $payhead->category === 'stat-paye' => 'By the tax steps',
            (bool) $payhead->is_percentage => $payhead->percentIn(now()->format('Y-m')).'% of '.(str_starts_with((string) $payhead->category, 'stat-') ? 'the pay' : mb_strtolower($payhead->percentageOf?->name ?? 'basic salary')),
            $amount > 0 => 'TZS '.number_format($amount),
            default => 'No amount yet',
        };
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

<?php

namespace App\Models;

use App\Services\Payroll;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\ValidationException;

/**
 * Something paid or taken in one month only: overtime, a bonus, a correction, or what is due to someone who leaves.
 */
class PayrollExtra extends Model
{
    /**
     * times: paid by the hour, as so many times the hourly basic wage (Cap. 366, ss. 19, 20, 24 and 25).
     * tax: with the month's pay, spread over the year (lump sums), spread over the years of service (terminal), or none.
     * pension: NSSF counts pay for normal work, living allowances and pay in place of notice (Cap. 50, "wages").
     * levies: SDL and WCF.
     * quarter: for loss or damage, at most one quarter of the pay may be taken (s. 28(2)(e)).
     *
     * @var array<string, array{type: string, times?: float, tax: string, pension: bool, levies: bool, quarter?: bool}>
     */
    public const KINDS = [
        'Overtime' => ['type' => 'Earning', 'times' => 1.5, 'tax' => 'month', 'pension' => false, 'levies' => true],
        'Overtime at night' => ['type' => 'Earning', 'times' => 1.575, 'tax' => 'month', 'pension' => false, 'levies' => true],
        'Work on a rest day or holiday' => ['type' => 'Earning', 'times' => 2.0, 'tax' => 'month', 'pension' => false, 'levies' => true],
        'Night work allowance' => ['type' => 'Earning', 'times' => 0.05, 'tax' => 'month', 'pension' => true, 'levies' => true],
        'Bonus' => ['type' => 'Earning', 'tax' => 'year', 'pension' => false, 'levies' => true],
        'Commission' => ['type' => 'Earning', 'tax' => 'year', 'pension' => true, 'levies' => true],
        'Allowance' => ['type' => 'Earning', 'tax' => 'month', 'pension' => true, 'levies' => true],
        'Leave travel allowance' => ['type' => 'Earning', 'tax' => 'year', 'pension' => false, 'levies' => true],
        'Salary arrears' => ['type' => 'Earning', 'tax' => 'year', 'pension' => true, 'levies' => true],
        'Refund of expenses' => ['type' => 'Earning', 'tax' => 'none', 'pension' => false, 'levies' => false],
        'Deduction for overpayment or loss' => ['type' => 'Deduction', 'tax' => 'none', 'pension' => false, 'levies' => false, 'quarter' => true],
        'Pay given too much before' => ['type' => 'Deduction', 'tax' => 'none', 'pension' => false, 'levies' => false],
    ];

    /** @var array<string, array{type: string, tax: string, pension: bool, levies: bool}> Worked out when an employee leaves. */
    public const LEAVING = [
        'Severance pay' => ['type' => 'Earning', 'tax' => 'terminal', 'pension' => false, 'levies' => false],
        'Pay in place of notice' => ['type' => 'Earning', 'tax' => 'terminal', 'pension' => true, 'levies' => true],
        'Leave not taken' => ['type' => 'Earning', 'tax' => 'year', 'pension' => false, 'levies' => true],
        'Transport home' => ['type' => 'Earning', 'tax' => 'none', 'pension' => false, 'levies' => false],
        'Notice not worked' => ['type' => 'Deduction', 'tax' => 'none', 'pension' => false, 'levies' => false],
    ];

    /** Fifty overtime hours are allowed in four weeks (s. 19(3)); the longest month holds this many. */
    public const OVERTIME_LIMIT = 55;

    /** Average number of weeks in a month (First Schedule of the Act). */
    public const WEEKS = 4.333;

    protected $fillable = ['institution_id', 'employee_id', 'payroll_month', 'kind', 'hours', 'amount', 'note', 'created_by', 'carried_from'];

    protected $casts = ['hours' => 'float', 'amount' => 'decimal:2'];

    protected static function booted(): void
    {
        // A salary still in draft follows at once.
        $refresh = fn (self $extra) => app(Payroll::class)->refreshDrafts($extra->payroll_month, $extra->employee_id);
        static::saved($refresh);
        static::deleted($refresh);
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class, 'employee_id');
    }

    /** @return array{type: string, times?: float, tax: string, pension: bool, levies: bool} */
    public function rule(): array
    {
        return self::KINDS[$this->kind] ?? self::LEAVING[$this->kind];
    }

    public static function takes(string $kind): bool
    {
        return (self::KINDS[$kind]['type'] ?? null) === 'Deduction';
    }

    public static function byTheHour(string $kind): bool
    {
        return isset(self::KINDS[$kind]['times']);
    }

    public static function ensureHoursAllowed(PayrollEmployee $employee, string $month, string $kind, float $hours, ?int $except = null): void
    {
        $overtime = ['Overtime', 'Overtime at night'];
        if (! in_array($kind, $overtime, true)) {
            return;
        }
        $already = self::where('employee_id', $employee->id)->where('payroll_month', $month)->whereIn('kind', $overtime)->where('id', '!=', $except)->sum('hours');
        if ($already + $hours > self::OVERTIME_LIMIT) {
            throw ValidationException::withMessages(['hours' => "{$employee->full_name} would have ".($already + $hours).' overtime hours in the month. The law allows 50 in four weeks.']);
        }
    }

    public static function price(PayrollEmployee $employee, string $month, string $kind, float $hours): float
    {
        return round($employee->basicOn(CarbonImmutable::parse($month.'-01')->endOfMonth()) / (self::WEEKS * ($employee->weekly_hours ?: 45)) * self::KINDS[$kind]['times'] * $hours, 2);
    }
}

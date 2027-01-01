<?php

namespace App\Models;

use App\Services\Payroll;
use App\Support\PayRules;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Validation\Rule;

/** Something given in kind that is taxed like pay: a house, a car, a cheap loan. */
class StaffBenefit extends Model
{
    public const KINDS = ['House' => 'House', 'Car' => 'Car', 'Loan' => 'Loan at a low rate', 'Other' => 'Something else'];

    protected $fillable = ['institution_id', 'employee_id', 'kind', 'description', 'details', 'first_month', 'last_month', 'created_by'];

    protected $casts = ['details' => 'array'];

    protected static function booted(): void
    {
        $refresh = fn (self $benefit) => app(Payroll::class)->refreshDrafts(null, $benefit->employee_id);
        static::saved($refresh);
        static::deleted($refresh);
    }

    /** @return array<string, list<mixed>> */
    public static function rules(?string $kind): array
    {
        $number = fn (string $for, array $more = []): array => $kind === $for ? ['required', 'numeric', 'min:0', ...$more] : ['exclude'];

        return [
            'kind' => ['required', Rule::in(array_keys(self::KINDS))],
            'description' => [$kind === 'Other' ? 'required' : 'nullable', 'string', 'max:255'],
            'first_month' => ['required', 'date_format:Y-m'],
            'last_month' => ['nullable', 'date_format:Y-m', 'after_or_equal:first_month'],
            'details.market_rent' => $number('House'),
            'details.employer_cost' => $number('House'),
            'details.rent_paid' => $number('House'),
            'details.engine' => $number('Car', ['integer', 'max:20000']),
            'details.made_in' => $number('Car', ['integer', 'between:1950,2100']),
            'details.balance' => $number('Loan'),
            'details.rate' => $number('Loan', ['max:100']),
            'details.months' => $number('Loan', ['integer', 'min:1']),
            'details.value' => $number('Other', ['min:1']),
        ];
    }

    public function scopeInMonth(Builder $query, string $month): void
    {
        $query->where('first_month', '<=', $month)->where(fn (Builder $query) => $query->whereNull('last_month')->orWhere('last_month', '>=', $month));
    }

    public function employee(): BelongsTo
    {
        return $this->belongsTo(PayrollEmployee::class, 'employee_id');
    }

    public function label(): string
    {
        return $this->description && $this->kind === 'Other' ? $this->description : self::KINDS[$this->kind];
    }

    /** What the tax authority counts as income for one month. A house depends on the rest of the pay, so it comes last. */
    public function worth(string $month, float $pay, float $basic, ?float $statutoryRate): float
    {
        $of = fn (string $key): float => (float) ($this->details[$key] ?? 0);

        return round(max(0, match ($this->kind) {
            'House' => min($of('market_rent'), max(0.15 * $pay, $of('employer_cost'))) - $of('rent_paid'),
            'Car' => PayRules::car((int) $of('engine'), (int) $of('made_in'), CarbonImmutable::parse($month.'-01')->year) / 12,
            'Loan' => $statutoryRate !== null && ($of('balance') > 3 * $basic || $of('months') > 12) ? ($statutoryRate - $of('rate')) / 100 * $of('balance') / 12 : 0,
            default => $of('value'),
        }), 2);
    }
}

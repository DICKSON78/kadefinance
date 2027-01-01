<?php

namespace App\Models;

use App\Services\Payroll;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PayrollPayhead extends Model
{
    use HasFactory;

    protected $fillable = [
        'code', 'name', 'type', 'category', 'is_taxable', 'is_pf_applicable',
        'default_amount', 'is_percentage', 'percentage_of', 'percentage_value',
        'coa_id', 'status', 'institution_id', 'created_by',
    ];

    protected $casts = [
        'is_taxable' => 'boolean',
        'is_pf_applicable' => 'boolean',
        'is_percentage' => 'boolean',
        'default_amount' => 'decimal:2',
    ];

    /** What a payhead is, by what the payroll does with it. Those of the law come with the system. */
    public const CATEGORIES = [
        'Earning' => ['Allowance', 'House allowance', 'Transport allowance', 'Responsibility allowance', 'Other earning'],
        'Deduction' => ['Union fee', 'Health insurance', 'Savings', 'Other deduction'],
    ];

    protected static function booted(): void
    {
        static::updated(fn (self $payhead) => $payhead->wasChanged(['status', 'type', 'category', 'is_taxable', 'is_pf_applicable', 'default_amount', 'is_percentage', 'percentage_of', 'percentage_value'])
            && Tenant::runAs($payhead->institution_id, fn () => app(Payroll::class)->refreshDrafts()));
    }

    public function rates(): HasMany
    {
        return $this->hasMany(PayheadRate::class, 'payhead_id');
    }

    /** The percentage in force in a month. */
    public function percentIn(string $month): float
    {
        $newest = $this->rates->filter(fn (PayheadRate $rate) => $rate->starts_on->format('Y-m') <= $month)->sortByDesc('starts_on')->first();

        return (float) ($newest?->percentage_value ?? $this->percentage_value);
    }

    /** "NSSF Employee (10%)" says the percentage of the month it is written for. */
    public function nameIn(string $month): string
    {
        return $this->is_percentage && $this->relationLoaded('rates') && $this->rates->isNotEmpty() ? (string) preg_replace('/\([\d.]+%\)/', '('.$this->percentIn($month).'%)', $this->name) : $this->name;
    }

    /** Whose money it is. */
    public function side(): string
    {
        return match (true) {
            str_starts_with((string) $this->category, 'stat-emp-') => 'Paid by the employer',
            $this->type === 'Earning' => 'Added to the pay',
            default => 'Taken from the pay',
        };
    }

    public function plainName(): string
    {
        return (string) preg_replace('/\s*\([\d.]+%\)/', '', $this->name);
    }

    public function percentageOf()
    {
        return $this->belongsTo(PayrollPayhead::class, 'percentage_of');
    }

    public function coa()
    {
        return $this->belongsTo(Coa::class, 'coa_id');
    }
}

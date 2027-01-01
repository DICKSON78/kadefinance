<?php

namespace App\Models;

use App\Services\Payroll;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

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

    public function percentageOf()
    {
        return $this->belongsTo(PayrollPayhead::class, 'percentage_of');
    }

    public function coa()
    {
        return $this->belongsTo(Coa::class, 'coa_id');
    }
}

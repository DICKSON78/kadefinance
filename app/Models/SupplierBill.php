<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierBill extends Model
{
    protected $fillable = [
        'institution_id', 'branch_id', 'coa_id', 'supplier', 'bill_no', 'description', 'amount', 'paid',
        'bill_date', 'due_date', 'reversed_at', 'reversal_reason', 'created_by', 'vendor_id', 'loan_id', 'loan_adjustment_id',
    ];

    protected $casts = ['bill_date' => 'date', 'due_date' => 'date', 'reversed_at' => 'datetime', 'amount' => 'float', 'paid' => 'float'];

    /** @return BelongsTo<Coa, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Coa::class, 'coa_id');
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Loan, $this> The loan whose goods it is for. */
    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    /** @return HasMany<SupplierPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(SupplierPayment::class);
    }

    /** @param  Builder<self>  $query */
    public function scopeUnpaid(Builder $query): void
    {
        $query->whereNull('reversed_at')->whereColumn('paid', '<', 'amount');
    }

    public function left(): float
    {
        return $this->reversed_at ? 0.0 : round($this->amount - $this->paid, 2);
    }

    public function daysLate(): int
    {
        return $this->left() > 0 && $this->due_date->lt(today()) ? (int) $this->due_date->diffInDays(today()) : 0;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class SupplierBill extends Model
{
    protected $fillable = [
        'institution_id', 'branch_id', 'coa_id', 'supplier', 'bill_no', 'description', 'amount', 'paid',
        'bill_date', 'due_date', 'reversed_at', 'reversal_reason', 'created_by', 'loan_id', 'loan_adjustment_id',
        'vendor_id', 'tin', 'receipt_no', 'vat', 'vat_claimed', 'withholding', 'withholding_rate', 'vat_kept', 'vat_kept_rate', 'spread_months', 'recurring_entry_id',
    ];

    protected $attributes = ['paid' => 0, 'vat' => 0, 'vat_claimed' => false, 'withholding_rate' => 0, 'vat_kept_rate' => 0, 'spread_months' => 1];

    protected $casts = ['bill_date' => 'date', 'due_date' => 'date', 'reversed_at' => 'datetime', 'amount' => 'float', 'paid' => 'float', 'vat' => 'float', 'vat_claimed' => 'boolean', 'withholding_rate' => 'float', 'vat_kept_rate' => 'float', 'spread_months' => 'integer'];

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

    /** @return BelongsTo<Vendor, $this> */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** What it costs us: the amount, less the VAT that TRA gives back. */
    public function costAmount(): float
    {
        return round((float) $this->amount - ($this->vat_claimed ? (float) $this->vat : 0), 2);
    }

    /** @return MorphMany<Document, $this> */
    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->latest('id');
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

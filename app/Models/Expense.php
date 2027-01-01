<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class Expense extends Model
{
    protected $fillable = [
        'amount', 'description', 'expense_type_id', 'coa_id',
        'expense_date', 'payment_method', 'payee', 'reversed_at', 'reversal_reason', 'reference_no', 'journal_id',
        'institution_id', 'branch_id', 'created_by', 'vendor_id', 'tin', 'receipt_no', 'vat', 'vat_claimed', 'withholding', 'withholding_rate', 'vat_kept', 'vat_kept_rate', 'spread_months', 'recurring_entry_id', 'tax_withheld', 'vat_withheld',
    ];

    protected $attributes = ['vat' => 0, 'vat_claimed' => false, 'withholding_rate' => 0, 'vat_kept_rate' => 0, 'spread_months' => 1, 'tax_withheld' => 0, 'vat_withheld' => 0];

    protected $casts = ['expense_date' => 'date', 'reversed_at' => 'datetime', 'vat' => 'float', 'vat_claimed' => 'boolean', 'withholding_rate' => 'float', 'vat_kept_rate' => 'float', 'spread_months' => 'integer', 'tax_withheld' => 'float', 'vat_withheld' => 'float'];

    public function account()
    {
        return $this->belongsTo(Coa::class, 'coa_id');
    }

    /** What reaches the hand of whoever is paid. */
    public function handed(): float
    {
        return round((float) $this->amount - $this->tax_withheld - $this->vat_withheld, 2);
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

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function type()
    {
        return $this->belongsTo(ExpenseType::class, 'expense_type_id');
    }
}

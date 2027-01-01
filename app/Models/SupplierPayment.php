<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierPayment extends Model
{
    protected $fillable = ['institution_id', 'supplier_bill_id', 'amount', 'paid_on', 'payment_method', 'reference_no', 'created_by', 'tax_withheld', 'vat_withheld', 'reversed_at', 'reversal_reason'];

    protected $attributes = ['tax_withheld' => 0, 'vat_withheld' => 0];

    protected $casts = ['paid_on' => 'date', 'amount' => 'float', 'tax_withheld' => 'float', 'vat_withheld' => 'float', 'reversed_at' => 'datetime'];

    /** What reached the supplier. */
    public function handed(): float
    {
        return round($this->amount - $this->tax_withheld - $this->vat_withheld, 2);
    }

    /** @return BelongsTo<SupplierBill, $this> */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(SupplierBill::class, 'supplier_bill_id');
    }
}

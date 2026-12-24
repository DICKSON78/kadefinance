<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierPayment extends Model
{
    protected $fillable = ['institution_id', 'supplier_bill_id', 'amount', 'paid_on', 'payment_method', 'reference_no', 'created_by'];

    protected $casts = ['paid_on' => 'date', 'amount' => 'float'];

    /** @return BelongsTo<SupplierBill, $this> */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(SupplierBill::class, 'supplier_bill_id');
    }
}

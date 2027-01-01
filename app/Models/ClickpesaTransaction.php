<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ClickpesaTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id', 'billing_invoice_id', 'loan_id', 'vicoba_loan_id', 'client_id', 'order_reference',
        'amount', 'currency', 'phone', 'channel', 'status',
        'clickpesa_id', 'message', 'payload', 'initiated_by', 'paid_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'payload' => 'array',
        'paid_at' => 'datetime',
    ];

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public function loan()
    {
        return $this->belongsTo(Loan::class);
    }

    /** @return BelongsTo<VicobaLoan, $this> */
    public function vicobaLoan(): BelongsTo
    {
        return $this->belongsTo(VicobaLoan::class);
    }

    public function invoice()
    {
        return $this->belongsTo(BillingInvoice::class, 'billing_invoice_id');
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }
}

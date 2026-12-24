<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ClickpesaTransaction extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id', 'billing_invoice_id', 'loan_id', 'client_id', 'order_reference',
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

    public function invoice()
    {
        return $this->belongsTo(BillingInvoice::class, 'billing_invoice_id');
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }
}

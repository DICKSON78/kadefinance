<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Payments of many loans that came in one file, such as a bank or salary deduction list. */
class PaymentFile extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['total' => 'float'];

    public function repayments(): HasMany
    {
        return $this->hasMany(LoanRepayment::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

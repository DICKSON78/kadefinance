<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money that moved between us and a lending partner. */
class PartnerPayment extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['paid_on' => 'date', 'amount' => 'decimal:2', 'reversed_at' => 'datetime'];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(FundingPartner::class, 'funding_partner_id');
    }
}

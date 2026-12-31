<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Another lender who puts up a part of our loans and gets that part of what comes back. */
class FundingPartner extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['share_percent' => 'decimal:2', 'interest_percent' => 'decimal:2', 'fee_percent' => 'decimal:2', 'is_active' => 'boolean'];

    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    public function claims(): HasMany
    {
        return $this->hasMany(PartnerClaim::class);
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(LoanTransfer::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(PartnerPayment::class);
    }
}

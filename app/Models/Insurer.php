<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A company that carries the risk behind the insurance fee on a loan. */
class Insurer extends Model
{
    protected $fillable = [
        'institution_id', 'name', 'policy_no', 'covers', 'commission_pct',
        'contact_person', 'phone', 'email', 'is_active',
    ];

    protected $casts = ['is_active' => 'boolean', 'commission_pct' => 'float'];

    /** @return HasMany<Loan, $this> */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    /** @return HasMany<InsurerPayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(InsurerPayment::class);
    }

    /** @return HasMany<InsuranceClaim, $this> */
    public function claims(): HasMany
    {
        return $this->hasMany(InsuranceClaim::class);
    }

    /** Premiums collected for the insurer and not yet handed over. */
    public function premiumsOwed(): float
    {
        return round((float) $this->loans()->sum('insurance_premium') - (float) $this->payments()->sum('amount'), 2);
    }
}

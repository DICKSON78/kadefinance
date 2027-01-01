<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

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

    /** Given back to borrowers who ended early. @return HasManyThrough<ClientRefund, Loan, $this> */
    public function returned(): HasManyThrough
    {
        return $this->hasManyThrough(ClientRefund::class, Loan::class)->where('client_refunds.from_insurance', true)->whereNull('client_refunds.reversed_at');
    }

    /** Premiums collected for the insurer and not yet handed over. */
    public function premiumsOwed(): float
    {
        return round((float) $this->loans()->sum('insurance_premium') - (float) $this->returned()->sum('client_refunds.premium_part') - (float) $this->payments()->sum('amount'), 2);
    }
}

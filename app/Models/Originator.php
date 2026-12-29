<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Whoever brings borrowers to us, and may earn a commission for it. */
class Originator extends Model
{
    public const KINDS = ['Agent' => 'Agent', 'Dealer' => 'Shop or dealer', 'Partner' => 'Partner company', 'Staff' => 'Our staff', 'Other' => 'Other'];

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'commission_pct' => 'float'];

    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(OriginatorPayment::class);
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    /** Commission earned and not paid yet. */
    public function owed(): float
    {
        return round((float) $this->loans()->withoutGlobalScopes()->whereNotNull('disbursement_date')->sum('originator_commission') - (float) $this->payments()->whereNull('reversed_at')->sum('amount'), 2);
    }
}

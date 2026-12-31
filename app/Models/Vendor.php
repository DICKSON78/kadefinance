<?php

namespace App\Models;

use App\Support\MoneyPlaces;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A shop or dealer that we pay for the goods a borrower takes. */
class Vendor extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];

    /** @return HasMany<Loan, $this> */
    public function loans(): HasMany
    {
        return $this->hasMany(Loan::class);
    }

    /** @return HasMany<SupplierBill, $this> */
    public function bills(): HasMany
    {
        return $this->hasMany(SupplierBill::class);
    }

    /** @return array{payout_method: string, payout_provider: ?string, payout_account: ?string, payout_name: ?string} Where they are paid. */
    public function place(): array
    {
        return ['payout_method' => $this->payout_method, 'payout_provider' => $this->payout_provider, 'payout_account' => $this->payout_account, 'payout_name' => $this->payout_name];
    }

    public function placeName(): string
    {
        return $this->payout_method === 'Cash' ? 'Cash' : implode(', ', array_filter([MoneyPlaces::name($this->payout_method, $this->payout_provider), $this->payout_account, $this->payout_name]));
    }
}

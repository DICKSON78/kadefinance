<?php

namespace App\Models;

use App\Services\Currencies;
use App\Support\MoneyPlaces;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A place where the institution keeps money: a bank account, a mobile money line or a cash box. Its balance is what the books say. */
class BankAccount extends Model
{
    protected $fillable = ['name', 'kind', 'provider', 'account_number', 'bank_name', 'status', 'institution_id', 'branch_id', 'coa_id', 'is_main', 'created_by', 'currency', 'float_limit', 'keeper_id'];

    protected $casts = ['is_main' => 'boolean', 'float_limit' => 'float'];

    /** @return BelongsTo<User, $this> Who answers for the petty cash in it. */
    public function keeper(): BelongsTo
    {
        return $this->belongsTo(User::class, 'keeper_id');
    }

    /** @return BelongsTo<Coa, $this> */
    public function coa(): BelongsTo
    {
        return $this->belongsTo(Coa::class);
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return BelongsTo<Institution, $this> */
    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function isForeign(): bool
    {
        return ($this->currency ?? Currencies::HOME) !== Currencies::HOME;
    }

    public function isOpen(): bool
    {
        return $this->status === 'Active';
    }

    public function place(): string
    {
        return $this->provider ? MoneyPlaces::name($this->kind, $this->provider) : MoneyPlaces::METHODS[$this->kind];
    }
}

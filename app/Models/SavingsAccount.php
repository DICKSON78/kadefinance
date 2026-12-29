<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

class SavingsAccount extends Model
{
    use HasFactory;

    protected $fillable = [
        'account_no', 'client_id', 'product_id', 'balance', 'interest_accrued',
        'tenor_days', 'maturity_date', 'maturity_amount', 'interest_rate',
        'auto_renewal', 'auto_renewal_count', 'status',
        'opened_at', 'closed_at', 'institution_id', 'branch_id', 'created_by',
        'is_dormant', 'dormant_date', 'held_amount', 'held_reason',
        'overdraft_limit', 'interest_to_id', 'unclaimed_amount', 'unclaimed_on',
    ];

    protected $casts = [
        'maturity_date' => 'date',
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'auto_renewal' => 'boolean',
        'is_dormant' => 'boolean',
        'dormant_date' => 'date',
        'unclaimed_on' => 'date',
    ];

    /**
     * Active accounts on which the client did nothing since a date. Interest and charges do not count.
     *
     * @param  Builder<self>  $query
     */
    public function scopeUntouchedSince(Builder $query, \DateTimeInterface $date): void
    {
        $query->where('status', 'Active')
            ->where(fn (Builder $opened) => $opened->whereNull('opened_at')->orWhere('opened_at', '<', $date))
            ->whereDoesntHave('transactions', fn (Builder $transactions) => $transactions->withoutGlobalScopes()
                ->whereIn('type', SavingsTransaction::BY_CLIENT)->where('created_at', '>=', $date));
    }

    /** Savings of this account that stand behind loans today. */
    public function guaranteed(): float
    {
        return round(LoanGuarantee::withoutGlobalScopes()->where('savings_account_id', $this->id)->standing()->get()->sum(fn (LoanGuarantee $guarantee) => $guarantee->left()), 2);
    }

    /** What can still be promised or held. */
    public function freeToHold(): float
    {
        return round(max(0, (float) $this->balance - (float) $this->held_amount - $this->guaranteed()), 2);
    }

    /** What the bank side may still take or pay out: the balance and the overdraft, less what is held. */
    public function freeToSpend(): float
    {
        return round((float) $this->balance + (float) $this->overdraft_limit - (float) $this->held_amount - $this->guaranteed(), 2);
    }

    /** @return HasMany<ChargeApplication, $this> Charges whose day came but that are not paid yet. */
    public function chargesDue(): HasMany
    {
        return $this->hasMany(ChargeApplication::class, 'reference_id')->where('reference_type', 'savings_account')->where('status', ChargeApplication::DUE)->orderBy('due_on')->orderBy('id');
    }

    /** @return BelongsTo<SavingsAccount, $this> The account that gets the interest of this one. */
    public function interestTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'interest_to_id');
    }

    /** The last day of the product's lock-in, or null once the money is free. */
    public function lockedUntil(): ?Carbon
    {
        $days = (int) $this->product?->lock_in_period_days;
        $until = $days > 0 ? ($this->opened_at ?? $this->created_at)->copy()->startOfDay()->addDays($days) : null;

        return $until?->gt(today()) ? $until : null;
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function product()
    {
        return $this->belongsTo(SavingsProduct::class, 'product_id');
    }

    public function transactions()
    {
        return $this->hasMany(SavingsTransaction::class);
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }
}

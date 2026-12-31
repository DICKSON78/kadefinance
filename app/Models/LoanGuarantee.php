<?php

namespace App\Models;

use App\Services\Recoveries;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Savings that stand behind a loan. As the principal is repaid, less of them is held. */
class LoanGuarantee extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['amount' => 'decimal:2', 'released_at' => 'datetime'];

    /** @param  Builder<self>  $query */
    public function scopeStanding(Builder $query): void
    {
        $query->whereNull($query->qualifyColumn('released_at'))
            ->whereHas('loan', fn (Builder $loan) => $loan->withoutGlobalScopes()->whereIn('status', ['Pending', 'Approved', 'Disbursed', 'Active', 'Written_Off']));
    }

    /** What was used to pay the loan and not given back. */
    public function taken(): float
    {
        return (float) $this->takings()->withoutGlobalScopes()->where('type', 'Loan_Payment')->whereNull('reversed_at')->sum('amount');
    }

    /** What is held today. */
    public function left(): float
    {
        $loan = $this->loan()->withoutGlobalScopes()->first();
        if ($this->released_at || ! $loan) {
            return 0.0;
        }
        $most = max(0, (float) $this->amount - $this->taken());

        return match ($loan->status) {
            'Pending', 'Approved' => $most,
            'Disbursed', 'Active' => (float) $loan->disbursed_amount > 0 ? round(min($most, (float) $this->amount * $loan->outstanding_principal / (float) $loan->disbursed_amount), 2) : $most,
            'Written_Off' => min($most, app(Recoveries::class)->left($loan)),
            default => 0.0,
        };
    }

    public function loan(): BelongsTo
    {
        return $this->belongsTo(Loan::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(SavingsAccount::class, 'savings_account_id');
    }

    /** @return BelongsTo<FixedDeposit, $this> */
    public function deposit(): BelongsTo
    {
        return $this->belongsTo(FixedDeposit::class, 'fixed_deposit_id');
    }

    public function owner(): ?Client
    {
        return $this->account?->client ?? $this->deposit?->client;
    }

    /** The number of the account or deposit that is held. */
    public function place(): string
    {
        return (string) ($this->account?->account_no ?? $this->deposit?->deposit_no);
    }

    public function takings(): HasMany
    {
        return $this->hasMany(SavingsTransaction::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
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
    ];

    protected $casts = [
        'maturity_date' => 'date',
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'auto_renewal' => 'boolean',
        'is_dormant' => 'boolean',
        'dormant_date' => 'date',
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

<?php

namespace App\Models;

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
    ];

    protected $casts = [
        'maturity_date' => 'date',
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'auto_renewal' => 'boolean',
    ];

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

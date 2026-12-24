<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Subscription extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id', 'plan_id', 'start_date', 'trial_ends_at',
        'end_date', 'status', 'price_per_month', 'billing_months',
    ];

    protected $casts = [
        'start_date' => 'date',
        'trial_ends_at' => 'date',
        'end_date' => 'date',
        'price_per_month' => 'decimal:2',
        'billing_months' => 'integer',
    ];

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public function plan()
    {
        return $this->belongsTo(Plan::class);
    }

    public function invoices()
    {
        return $this->hasMany(BillingInvoice::class);
    }

    /** Usable now: a trial through its last day, a paid plan through its grace days. */
    public function isActive(): bool
    {
        return in_array($this->status, ['Trial', 'Active']) && ! $this->isLapsed();
    }

    public function isLapsed(): bool
    {
        $last = $this->status === 'Trial' ? $this->trial_ends_at : $this->end_date?->copy()->addDays(config('saas.grace_days'));

        return $last !== null && $last->lt(today());
    }

    /** The paid period ended, but access continues while payment is awaited. */
    public function isInGrace(): bool
    {
        return $this->status === 'Active' && $this->end_date?->lt(today()) && ! $this->isLapsed();
    }

    public function isTrialExpired(): bool
    {
        return $this->status === 'Trial' && $this->isLapsed();
    }
}

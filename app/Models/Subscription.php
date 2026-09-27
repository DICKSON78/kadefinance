<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Subscription extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id', 'plan_id', 'start_date', 'trial_ends_at',
        'end_date', 'status', 'price_per_month',
    ];

    protected $casts = [
        'start_date' => 'date',
        'trial_ends_at' => 'date',
        'end_date' => 'date',
        'price_per_month' => 'decimal:2',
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

    public function isActive(): bool
    {
        return in_array($this->status, ['Trial', 'Active']) && ($this->end_date === null || $this->end_date->isFuture());
    }

    public function isTrialExpired(): bool
    {
        return $this->status === 'Trial' && $this->trial_ends_at && $this->trial_ends_at->isPast();
    }
}
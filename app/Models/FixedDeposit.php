<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FixedDeposit extends Model
{
    use HasFactory;

    protected $fillable = [
        'deposit_no', 'client_id', 'product_id', 'principal_amount', 'interest_rate',
        'tenor_days', 'start_date', 'maturity_date', 'expected_interest', 'maturity_amount',
        'auto_renewal', 'status', 'closed_date', 'early_close_penalty',
        'interest_paid', 'renewed_from_id',
        'institution_id', 'branch_id', 'created_by',
    ];

    protected $casts = [
        'start_date' => 'date',
        'maturity_date' => 'date',
        'closed_date' => 'date',
        'auto_renewal' => 'boolean',
    ];

    /** Simple interest for the days held, up to maturity. */
    public function interestEarnedBy(Carbon $date): float
    {
        $days = max(0, (int) $this->start_date->diffInDays($date->copy()->startOfDay()->min($this->maturity_date)));

        return round($this->principal_amount * $this->interest_rate / 100 * $days / 365);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function product()
    {
        return $this->belongsTo(SavingsProduct::class, 'product_id');
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FixedDeposit extends Model
{
    use HasFactory;

    protected $fillable = [
        'deposit_no', 'client_id', 'product_id', 'principal_amount', 'interest_rate',
        'tenor_days', 'start_date', 'maturity_date', 'expected_interest', 'maturity_amount',
        'auto_renewal', 'status', 'closed_date', 'early_close_penalty',
        'institution_id', 'branch_id', 'created_by',
    ];

    protected $casts = [
        'start_date' => 'date',
        'maturity_date' => 'date',
        'closed_date' => 'date',
        'auto_renewal' => 'boolean',
    ];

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
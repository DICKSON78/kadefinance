<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LoanRestructure extends Model
{
    protected $fillable = [
        'loan_id', 'type', 'reason', 'old_tenor', 'new_tenor',
        'old_interest_rate', 'new_interest_rate', 'old_outstanding',
        'new_principal', 'arrears_forgiven', 'interest_carried', 'charges_carried', 'interest_forgiven', 'charges_forgiven', 'fee', 'status',
        'approved_by', 'approved_at', 'institution_id', 'branch_id', 'created_by',
    ];

    protected $casts = ['approved_at' => 'datetime'];

    public function loan()
    {
        return $this->belongsTo(Loan::class);
    }
}

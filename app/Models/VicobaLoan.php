<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VicobaLoan extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id', 'group_id', 'meeting_id', 'member_id', 'client_id', 'loan_no',
        'principal', 'interest_rate', 'interest_amount', 'total_payable', 'balance',
        'term_weeks', 'weekly_installment', 'status', 'disbursed_at', 'due_at',
        'closed_at', 'created_by', 'interest_paid', 'written_off', 'purpose', 'guarantors',
    ];

    protected $casts = [
        'principal' => 'decimal:2',
        'interest_rate' => 'decimal:2',
        'interest_amount' => 'decimal:2',
        'total_payable' => 'decimal:2',
        'balance' => 'decimal:2',
        'weekly_installment' => 'decimal:2',
        'disbursed_at' => 'date',
        'due_at' => 'date',
        'closed_at' => 'datetime',
        'interest_paid' => 'decimal:2',
        'written_off' => 'decimal:2',
        'guarantors' => 'array',
    ];

    public function group()
    {
        return $this->belongsTo(Group::class);
    }

    public function member()
    {
        return $this->belongsTo(VicobaMember::class, 'member_id');
    }

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function repayments()
    {
        return $this->hasMany(VicobaLoanRepayment::class, 'loan_id');
    }

    public function getPaidAttribute()
    {
        return ($this->relationLoaded('repayments') ? $this->repayments : $this->repayments())->sum('amount');
    }

    public function getExpectedPaidAttribute()
    {
        if ($this->status === 'Closed') {
            return $this->total_payable;
        }

        $weeks = max(0, (int) $this->disbursed_at->diffInWeeks(now()));

        return min($this->total_payable, round($this->weekly_installment * $weeks, 2));
    }

    public function getArrearsAttribute()
    {
        return max(0, round(max(0, $this->expected_paid - (float) $this->paid), 2));
    }

    public function getIsOverdueAttribute()
    {
        return $this->status === 'Open' && $this->arrears > 0;
    }
}

<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class VicobaLoan extends Model
{
    use HasFactory;

    protected $fillable = [
        'institution_id', 'group_id', 'meeting_id', 'member_id', 'client_id', 'loan_no',
        'principal', 'interest_rate', 'interest_amount', 'total_payable', 'balance',
        'term_weeks', 'weekly_installment', 'status', 'disbursed_at', 'due_at',
        'closed_at', 'created_by', 'interest_paid', 'written_off', 'purpose', 'guarantors', 'fund', 'recovered',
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
        'recovered' => 'decimal:2',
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

    /** What should have been paid by a day. A meeting can be written down later than it was held. */
    public function dueBy(CarbonInterface $day): float
    {
        return $this->status === 'Closed' ? (float) $this->total_payable
            : min((float) $this->total_payable, round((float) $this->weekly_installment * max(0, (int) $this->disbursed_at->diffInWeeks($day)), 2));
    }

    public function lateBy(CarbonInterface $day): float
    {
        return max(0, round($this->dueBy($day) - (float) $this->paid, 2));
    }

    public function getExpectedPaidAttribute()
    {
        return $this->dueBy(now());
    }

    public function getArrearsAttribute()
    {
        return $this->lateBy(now());
    }

    /** Money of the social fund, lent in an emergency. */
    public function isEmergency(): bool
    {
        return $this->fund === 'social_fund';
    }

    public function getIsOverdueAttribute()
    {
        return $this->status === 'Open' && $this->arrears > 0;
    }
}

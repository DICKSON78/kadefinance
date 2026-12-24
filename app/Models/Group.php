<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Group extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'code', 'description',
        'institution_id', 'branch_id', 'center_id', 'is_active',
        'is_vicoba', 'loan_fund', 'social_fund', 'vicoba_config',
        'cycle_number', 'cycle_status', 'cycle_started_at', 'last_share_out_at', 'council_profile',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_vicoba' => 'boolean',
        'loan_fund' => 'decimal:2',
        'social_fund' => 'decimal:2',
        'vicoba_config' => 'array',
        'council_profile' => 'array',
        'cycle_started_at' => 'date',
        'last_share_out_at' => 'date',
    ];

    protected function getConfigAttribute()
    {
        return array_merge([
            'share_value' => 1000,
            'social_fund_amount' => 1000,
            'fine_amount' => 500,
            'max_loan_multiple' => 3,
            'interest_rate' => 10,
            'cycle_months' => 12,
            'cycle_weeks' => 52,
            'meeting_day' => 'Saturday',
        ], $this->vicoba_config ?? []);
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function center()
    {
        return $this->belongsTo(Center::class);
    }

    public function members()
    {
        return $this->belongsToMany(Client::class, 'group_members')
            ->withPivot('id', 'role', 'is_active', 'member_no', 'share_capital', 'social_fund', 'joined_at')
            ->using(VicobaMember::class)
            ->withTimestamps();
    }

    public function meetings()
    {
        return $this->hasMany(VicobaMeeting::class);
    }

    public function fundLedger()
    {
        return $this->hasMany(VicobaFundLedger::class);
    }

    public function vicobaMembers()
    {
        return $this->hasMany(VicobaMember::class, 'group_id');
    }

    public function loans()
    {
        return $this->hasMany(Loan::class, 'client_id')
            ->where('client_type', 'group');
    }

    public function vicobaLoans()
    {
        return $this->hasMany(VicobaLoan::class, 'group_id');
    }

    public function openVicobaLoans()
    {
        return $this->hasMany(VicobaLoan::class, 'group_id')->where('status', 'Open');
    }

    public function getOpenLoansBalanceAttribute()
    {
        return $this->openVicobaLoans()->sum('balance');
    }

    public function getOpenLoansArrearsAttribute()
    {
        return $this->openVicobaLoans()->get()->sum(fn ($l) => $l->arrears);
    }

    public function getMembersShareCapitalAttribute()
    {
        return $this->vicobaMembers()->sum('share_capital');
    }

    /**
     * Interest paid by one member must not hide what another still owes, so the open loans decide.
     */
    public function getOutstandingInternalLoansAttribute()
    {
        $disbursed = $this->fundLedger()->where('type', 'Loan_Given')->sum('amount');
        $repaid = $this->fundLedger()->where('type', 'Loan_Returned')->sum('amount');

        return max(0, (float) $this->openVicobaLoans()->sum('balance'), $disbursed - $repaid);
    }
}

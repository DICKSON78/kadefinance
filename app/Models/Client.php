<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Client extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'client_no', 'first_name', 'middle_name', 'last_name', 'gender',
        'phone', 'phone2', 'email', 'date_of_birth',
        'id_type', 'id_number', 'address',
        'region_id', 'district_id', 'occupation', 'employer',
        'profile_photo', 'institution_id', 'branch_id', 'sector_id', 'is_active',
        'marital_status', 'dependents', 'monthly_income', 'monthly_expenses',
        'estimated_assets', 'other_loan_details', 'is_pep',
        'consent_shared', 'consent_date',
        'has_disability', 'is_formally_employed',
    ];

    protected $casts = [
        'date_of_birth' => 'date',
        'is_active' => 'boolean',
        'dependents' => 'integer',
        'is_pep' => 'boolean',
        'consent_shared' => 'boolean',
        'has_disability' => 'boolean',
        'is_formally_employed' => 'boolean',
        'consent_date' => 'date',
    ];

    public function getFullNameAttribute()
    {
        return trim(implode(' ', array_filter([
            $this->first_name, $this->middle_name, $this->last_name,
        ])));
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function region()
    {
        return $this->belongsTo(Region::class);
    }

    public function district()
    {
        return $this->belongsTo(District::class);
    }

    public function sector()
    {
        return $this->belongsTo(Sector::class);
    }

    public function loans()
    {
        return $this->hasMany(Loan::class);
    }

    public function activeLoans()
    {
        return $this->loans()->whereIn('status', ['Approved', 'Disbursed', 'Active']);
    }

    public function savingsAccounts()
    {
        return $this->hasMany(SavingsAccount::class);
    }

    public function groups()
    {
        return $this->belongsToMany(Group::class, 'group_members')
            ->withPivot(['role', 'member_no', 'share_capital', 'social_fund'])
            ->withTimestamps();
    }

    public function centers()
    {
        return $this->belongsToMany(Center::class, 'center_members')->withTimestamps();
    }

    public function fixedDeposits()
    {
        return $this->hasMany(FixedDeposit::class);
    }

    public function recurringDeposits()
    {
        return $this->hasMany(RecurringDeposit::class);
    }
}

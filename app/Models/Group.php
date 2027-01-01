<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Group extends Model
{
    use HasFactory;

    protected $fillable = [
        'name', 'code', 'description',
        'institution_id', 'branch_id', 'center_id', 'is_active',
        'is_vicoba', 'loan_fund', 'social_fund', 'vicoba_config',
        'cycle_number', 'cycle_status', 'cycle_started_at', 'last_share_out_at', 'council_profile',
        'bank_money', 'mobile_money', 'borrowed', 'constitution', 'changed_after_meeting_id',
        'office_money', 'controller', 'reminded_for', 'quarter_sent',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_vicoba' => 'boolean',
        'loan_fund' => 'decimal:2',
        'social_fund' => 'decimal:2',
        'vicoba_config' => 'array',
        'council_profile' => 'array',
        'constitution' => 'array',
        'bank_money' => 'decimal:2',
        'mobile_money' => 'decimal:2',
        'borrowed' => 'decimal:2',
        'office_money' => 'decimal:2',
        'controller' => 'array',
        'reminded_for' => 'date',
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
            'meeting_every' => 'week',
            'meeting_time' => null,
            'meeting_place' => null,
            'min_shares' => 0,
            'max_shares' => 0,
            'late_fine' => 0,
            'other_fines' => [],
            'fines_to' => 'social_fund',
            'interest_per' => 'loan',
            'loans_need_request' => false,
            'guarantors_needed' => 0,
            'leader_months' => 12,
            'emergency_max' => 0,
            'emergency_weeks' => 12,
            'emergency_rate' => 0,
            'social_at_end' => 'keep',
        ], $this->vicoba_config ?? []);
    }

    /** Cash that should be in the money box: what the group holds, less what is at the bank or on the phone. */
    public function getBoxMoneyAttribute(): float
    {
        return round((float) $this->loan_fund + (float) $this->social_fund - (float) $this->bank_money - (float) $this->mobile_money - (float) $this->office_money, 2);
    }

    /** What lies in the box, at the bank, on the phone or with us. */
    public function held(string $place): float
    {
        return $place === 'box' ? $this->box_money : (float) $this->{$place.'_money'};
    }

    /** Whether members already bought shares or owe loans under the rules as they are. */
    public function isRunning(): bool
    {
        return $this->is_vicoba && $this->cycle_status === 'Active' && ((float) $this->members_share_capital > 0 || $this->openVicobaLoans()->exists());
    }

    /** The next day the group meets, counted from its last meeting. */
    public function nextMeeting(): CarbonImmutable
    {
        $config = $this->config;
        $last = $this->meetings()->max('meeting_date');
        $from = CarbonImmutable::parse($last ?: today()->subDay());
        $earliest = match ($config['meeting_every']) {
            '2weeks' => $last ? $from->addDays(8) : $from->addDay(),
            'month' => $last ? $from->startOfMonth()->addMonth() : $from->addDay(),
            default => $from->addDay(),
        };
        $earliest = $earliest->max(CarbonImmutable::today());

        return $earliest->englishDayOfWeek === $config['meeting_day'] ? $earliest : $earliest->next($config['meeting_day']);
    }

    /** @return HasMany<VicobaFine, $this> */
    public function vicobaFines(): HasMany
    {
        return $this->hasMany(VicobaFine::class);
    }

    /** @return HasMany<VicobaLoanRequest, $this> */
    public function loanRequests(): HasMany
    {
        return $this->hasMany(VicobaLoanRequest::class);
    }

    /** @return HasMany<VicobaShareOut, $this> */
    public function shareOuts(): HasMany
    {
        return $this->hasMany(VicobaShareOut::class);
    }

    /** @return HasMany<VicobaRuleChange, $this> */
    public function ruleChanges(): HasMany
    {
        return $this->hasMany(VicobaRuleChange::class);
    }

    /** @return HasMany<VicobaControlReport, $this> */
    public function controlReports(): HasMany
    {
        return $this->hasMany(VicobaControlReport::class);
    }

    /** @return HasMany<VicobaTerm, $this> */
    public function terms(): HasMany
    {
        return $this->hasMany(VicobaTerm::class);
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
        // Loans that have their own record say exactly what is owed; the ledger is only for groups from before that.
        if ($this->vicobaLoans()->exists()) {
            return (float) $this->openVicobaLoans()->sum('balance');
        }

        $disbursed = $this->fundLedger()->where('type', 'Loan_Given')->sum('amount');
        $repaid = $this->fundLedger()->where('type', 'Loan_Returned')->sum('amount');

        return max(0, $disbursed - $repaid);
    }
}

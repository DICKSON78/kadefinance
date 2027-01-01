<?php

namespace App\Models;

use App\Services\Currencies;
use App\Services\GoodsLoans;
use App\Services\LoanClasses;
use App\Services\Signings;
use App\Support\LoanPeriods;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\DB;

class Loan extends Model
{
    use HasFactory;

    /** Why an application was refused, in words that go into the letter to the applicant. */
    public const REFUSALS = [
        'income' => 'The income does not cover the installments', 'debts' => 'Too much is owed already', 'late' => 'Earlier loans were paid late', 'security' => 'There is too little collateral or no suitable guarantor', 'papers' => 'Papers are missing or do not agree',
        'identity' => 'The identity could not be proved', 'purpose' => 'We do not lend for this purpose', 'rules' => 'The application does not meet the terms of the product', 'withdrawn' => 'The applicant took the application back', 'other' => 'Another reason',
    ];

    /** The same reasons for an applicant who reads Swahili. */
    public const REFUSALS_SW = [
        'income' => 'Kipato hakitoshi kulipa rejesho', 'debts' => 'Tayari kuna madeni mengi', 'late' => 'Mikopo ya nyuma ililipwa kwa kuchelewa', 'security' => 'Dhamana haitoshi au hakuna mdhamini anayefaa', 'papers' => 'Kuna nyaraka zinazokosekana au zisizolingana',
        'identity' => 'Utambulisho haukuthibitika', 'purpose' => 'Hatukopeshi kwa matumizi haya', 'rules' => 'Maombi hayakidhi masharti ya aina hii ya mkopo', 'withdrawn' => 'Mwombaji aliondoa maombi yake', 'other' => 'Sababu nyingine',
    ];

    /** Days to tell an applicant why (regulation 40, GN 679 of 2019). */
    public const TELL_DAYS = 7;

    public const TOLD_HOW = ['SMS', 'Letter given by hand', 'Phone call', 'At the office', 'Email'];

    protected $fillable = [
        'refused_on', 'refusal_told_on', 'refusal_told_how',
        'refusal_reason',
        'loan_no', 'product_id', 'client_id', 'client_type',
        'applied_amount', 'approved_amount', 'disbursed_amount',
        'tenor', 'tenor_unit', 'interest_rate', 'purpose',
        'base_rate_id', 'rate_margin', 'installment_fee', 'installment_fee_pct',
        'rate_frequency', 'interest_method', 'amortization_type',
        'grace_period_principal', 'grace_period_interest', 'penalty_rate', 'penalty_type',
        'status', 'application_date', 'approval_date', 'approved_by',
        'disbursement_date', 'disbursed_by', 'maturity_date', 'closed_date',
        'processing_fee', 'insurance_fee', 'insurance_choice', 'insurance_chosen_at', 'insurance_chosen_by', 'own_insurer', 'own_policy_no', 'own_policy_until', 'other_fees', 'insurer_id', 'insurance_premium', 'total_deductions',
        'guarantor1_id', 'guarantor2_id', 'collateral_details',
        'sector_id', 'institution_id', 'branch_id',
        'loan_officer_id', 'notes', 'created_by',
        'days_overdue', 'classification', 'is_non_accrual',
        'non_accrual_date', 'suspense_months', 'is_dormant', 'dormant_date',
        'written_off_at', 'written_off_amount', 'write_off_reason', 'written_off_by',
        'is_restructured', 'restructured_at', 'restructure_count',
        'group_id', 'repayment_source', 'monthly_income', 'monthly_expenses', 'other_installments', 'payout_method', 'payout_provider', 'payout_account', 'payout_name',
        'approval_note', 'papers_note', 'refinances_loan_id', 'refinanced_amount',
        'funding_partner_id', 'partner_share', 'partner_interest_share', 'partner_fee_share', 'min_cover', 'credit_line_id', 'originator_id', 'originator_commission', 'sales_share', 'expected_sales', 'sales_near_pct', 'sales_breach_pct',
        'pay_order', 'pay_order_late', 'pays_oldest_first', 'penalty_grace_days', 'round_to', 'day_count', 'broken_interest', 'prepay_pct', 'down_payment_pct', 'deposit_pct',
        'security_deposit', 'first_due_on', 'frozen_on', 'freeze_reason', 'gives', 'currency', 'fx_rate', 'vendor_id',
    ];

    /** Why and on which day the class changes; read when it is saved. */
    public ?string $classReason = null;

    public ?string $classedOn = null;

    /** Whatever approves a loan: when loans are signed here, all have signed before it counts as approved. */
    protected static function booted(): void
    {
        static::saving(function (Loan $loan): void {
            if ($loan->status === 'Approved' && in_array($loan->getOriginal('status'), [null, 'Pending', 'Approved_Level1'], true)) {
                app(Signings::class)->ensureMayApprove($loan);
            }
        });

        static::updated(function (Loan $loan): void {
            if ($loan->classification && $loan->wasChanged('classification')) {
                app(LoanClasses::class)->note($loan, $loan->getOriginal('classification'));
                $loan->classReason = $loan->classedOn = null;
            }
        });
    }

    protected $casts = [
        'application_date' => 'date',
        'approval_date' => 'date',
        'disbursement_date' => 'date',
        'maturity_date' => 'date', 'own_policy_until' => 'date', 'insurance_chosen_at' => 'datetime',
        'closed_date' => 'date',
        'non_accrual_date' => 'date',
        'dormant_date' => 'date',
        'written_off_at' => 'date', 'refused_on' => 'date', 'refusal_told_on' => 'date',
        'restructured_at' => 'date',
        'first_due_on' => 'date',
        'frozen_on' => 'date',
        'pays_oldest_first' => 'boolean',
        'broken_interest' => 'boolean',
        'is_non_accrual' => 'boolean',
        'is_dormant' => 'boolean',
        'is_restructured' => 'boolean',
    ];

    /** Owed in another currency than the books are kept in. */
    public function isForeign(): bool
    {
        return ($this->currency ?? Currencies::HOME) !== Currencies::HOME;
    }

    /** The rate that the amount asked for and paid out was worked out with; what is owed has followed the rate since. */
    public function rateAtPayout(): float
    {
        $first = $this->isForeign() && $this->disbursement_date
            ? $this->adjustments->filter(fn (LoanAdjustment $change) => $change->kind === LoanAdjustment::RESTATE && ! $change->cancelled_at)->sortBy('sequence')->first() : null;

        return (float) ($first?->state_before['loan']['fx_rate'] ?? $this->fx_rate);
    }

    /** Shillings of this loan as people agreed on them, e.g. "USD 1,000.00". */
    public function say(float|string|null $shillings, ?float $rate = null): string
    {
        return $this->isForeign() ? Currencies::write($this->currency, (float) $shillings, $rate ?? (float) $this->fx_rate) : 'TZS '.number_format((float) $shillings);
    }

    public function product()
    {
        return $this->belongsTo(LoanProduct::class, 'product_id');
    }

    public function documents(): MorphMany
    {
        return $this->morphMany(Document::class, 'documentable')->latest('id');
    }

    public function group()
    {
        return $this->belongsTo(Group::class);
    }

    public function sector()
    {
        return $this->belongsTo(Sector::class);
    }

    /** What the borrower keeps each month after living costs and other loans; null when it was never asked. */
    public function monthlyCapacity(): ?float
    {
        return $this->monthly_income === null
            ? null
            : (float) $this->monthly_income - (float) $this->monthly_expenses - (float) $this->other_installments + $this->coBorrowersCapacity();
    }

    /** What the people who borrow together with the client keep each month. */
    public function coBorrowersCapacity(): float
    {
        return round((float) $this->coBorrowers->sum(fn (Client $person) => max(0, (float) $person->monthly_income - (float) $person->monthly_expenses)), 2);
    }

    /** Others who owe this loan with the client, each for all of it. */
    public function coBorrowers(): BelongsToMany
    {
        return $this->belongsToMany(Client::class, 'loan_co_borrowers')->withPivot('relationship')->withTimestamps();
    }

    public function originator(): BelongsTo
    {
        return $this->belongsTo(Originator::class);
    }

    /** The largest installment, brought to a month whatever the tenor unit is. */
    public function monthlyInstallment(): float
    {
        return round((float) $this->schedules->max('total') * LoanPeriods::perMonth($this->tenor_unit), 2);
    }

    /** The share of what is left each month that this loan takes; null when income was never asked. */
    public function installmentShare(): ?float
    {
        $left = $this->monthlyCapacity();

        return $left === null ? null : ($left > 0 ? round($this->monthlyInstallment() / $left * 100, 1) : 999.0);
    }

    public function insurer()
    {
        return $this->belongsTo(Insurer::class);
    }

    public function claims()
    {
        return $this->hasMany(InsuranceClaim::class);
    }

    /** The running loan this one clears when it is paid out (a top-up). */
    public function refinances()
    {
        return $this->belongsTo(self::class, 'refinances_loan_id');
    }

    /** Everything kept back when the loan is paid out. */
    public function deductions(): float
    {
        return (float) $this->processing_fee + (float) $this->insurance_fee + (float) $this->other_fees + (float) $this->refinanced_amount + (float) $this->security_deposit;
    }

    public function fundingPartner()
    {
        return $this->belongsTo(FundingPartner::class);
    }

    /** The part of a principal that a lending partner put up; the rest is ours. */
    public function partnerPrincipal(float $principal): float
    {
        return round($principal * (float) $this->partner_share / 100, 2);
    }

    /** The part of an interest the partner earns: its share, less what we keep for looking after the loan. */
    public function partnerInterest(float $interest): float
    {
        return round($interest * (float) $this->partner_share / 100 * (float) $this->partner_interest_share / 100, 2);
    }

    /** The part of a fee or late charge the partner gets. */
    public function partnerFees(float $fees): float
    {
        return round($fees * (float) $this->partner_share / 100 * (float) $this->partner_fee_share / 100, 2);
    }

    /** What the borrower answered to the terms, latest first. */
    public function offers(): HasMany
    {
        return $this->hasMany(LoanOffer::class)->latest('id');
    }

    /** What each decision on the loan was based on, latest first. */
    public function decisions(): HasMany
    {
        return $this->hasMany(LoanDecision::class)->latest('id');
    }

    /** Each time the loan was sold to an investor, latest first. */
    public function transfers(): HasMany
    {
        return $this->hasMany(LoanTransfer::class)->latest('id');
    }

    public function charges()
    {
        return $this->hasMany(ChargeApplication::class, 'reference_id')->where('reference_type', 'loan');
    }

    /** Calls, visits and promises made about late installments, latest first. */
    public function followUps()
    {
        return $this->hasMany(Collection::class)->latest('last_action_date')->latest('id');
    }

    public function collectionCase(): HasOne
    {
        return $this->hasOne(CollectionCase::class)->whereNull('closed_on')->latestOfMany();
    }

    /** Each move from one class of risk to another, latest first. */
    public function classChanges(): HasMany
    {
        return $this->hasMany(LoanClassChange::class)->latest('changed_on')->latest('id');
    }

    public function officerChanges(): HasMany
    {
        return $this->hasMany(LoanOfficerChange::class)->latest('id');
    }

    public function client()
    {
        return $this->belongsTo(Client::class, 'client_id');
    }

    public function institution()
    {
        return $this->belongsTo(Institution::class);
    }

    public function branch()
    {
        return $this->belongsTo(Branch::class);
    }

    public function guarantor1()
    {
        return $this->belongsTo(Guarantor::class, 'guarantor1_id');
    }

    public function guarantor2()
    {
        return $this->belongsTo(Guarantor::class, 'guarantor2_id');
    }

    public function loanOfficer()
    {
        return $this->belongsTo(User::class, 'loan_officer_id');
    }

    /** The first installment that is not fully paid. */
    public function nextInstallment(): HasOne
    {
        return $this->hasOne(RepaymentSchedule::class)->ofMany(['installment_no' => 'min'], fn ($query) => $query->where('balance', '>', 0));
    }

    public function schedules()
    {
        return $this->hasMany(RepaymentSchedule::class);
    }

    public function repayments()
    {
        return $this->hasMany(LoanRepayment::class);
    }

    /** @return BelongsTo<Vendor, $this> The seller who is paid for the goods. */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }

    /** @return HasMany<LoanGood, $this> */
    public function goods(): HasMany
    {
        return $this->hasMany(LoanGood::class);
    }

    /** @return HasMany<GatewayPayout, $this> */
    public function gatewayPayouts(): HasMany
    {
        return $this->hasMany(GatewayPayout::class);
    }

    public function givesGoods(): bool
    {
        return $this->gives === GoodsLoans::GOODS;
    }

    /** Money received after the loan was written off. */
    /** @return HasMany<MoneySending, $this> */
    public function sendings(): HasMany
    {
        return $this->hasMany(MoneySending::class);
    }

    public function recoveries()
    {
        return $this->hasMany(LoanRecovery::class);
    }

    public function skipRequests(): HasMany
    {
        return $this->hasMany(SkipRequest::class)->latest('id');
    }

    public function letters(): HasMany
    {
        return $this->hasMany(Letter::class)->latest('id');
    }

    public function pauses()
    {
        return $this->hasMany(LoanPause::class);
    }

    /** Waivers, shared-out arrears, further payouts and other changes that are not payments. */
    public function adjustments(): HasMany
    {
        return $this->hasMany(LoanAdjustment::class);
    }

    public function payouts(): HasMany
    {
        return $this->hasMany(LoanPayout::class)->orderBy('planned_on')->orderBy('id');
    }

    public function cheques(): HasMany
    {
        return $this->hasMany(LoanCheque::class)->orderBy('dated');
    }

    public function standingOrders(): HasMany
    {
        return $this->hasMany(StandingOrder::class);
    }

    public function creditLine(): BelongsTo
    {
        return $this->belongsTo(CreditLine::class);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(LoanSale::class)->latest('ends_on');
    }

    public function salesChecks(): HasMany
    {
        return $this->hasMany(LoanSalesCheck::class)->latest('ends_on');
    }

    public function collaterals()
    {
        return $this->hasMany(Collateral::class);
    }

    public function guarantees(): HasMany
    {
        return $this->hasMany(LoanGuarantee::class);
    }

    public function collateralSales(): HasMany
    {
        return $this->hasMany(CollateralSale::class);
    }

    public function refunds(): HasMany
    {
        return $this->hasMany(ClientRefund::class);
    }

    public function provisions()
    {
        return $this->hasMany(LoanProvision::class);
    }

    public function restructures()
    {
        return $this->hasMany(LoanRestructure::class);
    }

    /**
     * The terms agreed for this loan, in the form RepaymentScheduleCalculator takes.
     *
     * @return array<string, mixed>
     */
    public function terms(): array
    {
        return $this->only([
            'interest_rate', 'rate_frequency', 'interest_method', 'amortization_type',
            'tenor', 'tenor_unit', 'grace_period_principal', 'grace_period_interest',
            'round_to', 'day_count', 'broken_interest', 'down_payment_pct', 'first_due_on', 'installment_fee', 'installment_fee_pct',
        ]);
    }

    public function baseRate(): BelongsTo
    {
        return $this->belongsTo(BaseRate::class);
    }

    /** e.g. "24.00% per year, declining balance" */
    public function getRateDescriptionAttribute(): string
    {
        return number_format((float) $this->interest_rate, 2).'% '.(LoanProduct::RATE_PERIODS[$this->rate_frequency] ?? 'per month')
            .', '.($this->interest_method === 'flat' ? 'flat' : 'declining balance').($this->base_rate_id ? ', follows '.($this->baseRate?->name ?? 'a base rate') : '');
    }

    public function getPenaltyDescriptionAttribute(): string
    {
        return match (true) {
            (float) $this->penalty_rate <= 0 => 'None',
            $this->penalty_type === 'flat' => $this->say($this->penalty_rate).' once per late installment',
            default => number_format((float) $this->penalty_rate, 2).'% per 30 days on the unpaid principal of a late installment',
        };
    }

    /**
     * Principal, interest and fees owed. Penalties are extra income and never
     * reduce the debt, so they are left out of every figure here.
     */
    public function getTotalDueAttribute()
    {
        $schedule = $this->scheduleTotals();

        return $schedule->installments > 0
            ? (float) $schedule->due
            : (float) $this->applied_amount;
    }

    /** Brings what is owed with the loans, so a list does not ask for each one again. */
    public function scopeWithOwed(Builder $query): void
    {
        $query->withCount('schedules as owed_installments')
            ->withSum('schedules as owed_due', DB::raw('principal + interest + fees'))
            ->withSum('schedules as owed_paid', DB::raw('paid_principal + paid_interest + paid_fees'))
            ->withSum('schedules as owed_principal', DB::raw('principal - paid_principal'));
    }

    /** Somebody with the right to it said yes, and it was not refused or withdrawn later. */
    public function isGranted(): bool
    {
        return in_array($this->status, ['Approved', 'Disbursed', 'Active', 'Paid', 'Written_Off'], true);
    }

    public function isRunning(): bool
    {
        return in_array($this->status, ['Disbursed', 'Active'], true);
    }

    public function getOutstandingBalanceAttribute()
    {
        $schedule = $this->scheduleTotals();

        if ($schedule->installments > 0) {
            return max(0, round($schedule->due - $schedule->paid, 2));
        }

        $paid = $this->repayments()->selectRaw('COALESCE(SUM(amount - penalty), 0) as paid')->value('paid');

        return max(0, round($this->applied_amount - $paid, 2));
    }

    public function getOutstandingPrincipalAttribute()
    {
        $schedule = $this->scheduleTotals();

        return $schedule->installments > 0
            ? max(0, round($schedule->principal_due, 2))
            : max(0, round($this->applied_amount - $this->repayments()->sum('principal'), 2));
    }

    public function getTotalPaidAttribute()
    {
        return $this->repayments()->sum('amount');
    }

    private function scheduleTotals(): object
    {
        if (array_key_exists('owed_installments', $this->attributes)) {
            return (object) ['installments' => $this->attributes['owed_installments'], 'due' => $this->attributes['owed_due'] ?? 0, 'paid' => $this->attributes['owed_paid'] ?? 0, 'principal_due' => $this->attributes['owed_principal'] ?? 0];
        }

        return $this->schedules()->toBase()->selectRaw(
            'COUNT(*) as installments,
             COALESCE(SUM(principal + interest + fees), 0) as due,
             COALESCE(SUM(paid_principal + paid_interest + paid_fees), 0) as paid,
             COALESCE(SUM(principal - paid_principal), 0) as principal_due'
        )->first();
    }

    /**
     * A restructured loan stays at least Substandard until four installments in a row are paid
     * in full under the new terms (GN 679 of 2019, reg. 44; SACCOS reg. 40).
     */
    public function inRestructureWatch(): bool
    {
        if (! $this->is_restructured) {
            return false;
        }

        // Installments created by the restructure start on the day it was approved.
        $since = $this->schedules->sortBy('due_date')
            ->filter(fn (RepaymentSchedule $row) => ! $this->restructured_at || ($row->start_date ?? $row->due_date)?->gte($this->restructured_at));

        return $since->takeWhile(fn (RepaymentSchedule $row) => $row->isFullyPaid())->count() < 4;
    }

    public function isActive()
    {
        return in_array($this->status, ['Approved', 'Disbursed', 'Active']);
    }

    public function isOverdue()
    {
        if (! $this->isActive()) {
            return false;
        }

        return $this->schedules()
            ->whereIn('status', ['Pending', 'Partially_Paid'])
            ->where('due_date', '<', now()->toDateString())
            ->exists();
    }

    public function daysOverdue(?\DateTimeInterface $on = null): int
    {
        if (! $this->isActive()) {
            return 0;
        }
        $earliest = $this->schedules()
            ->whereIn('status', ['Pending', 'Partially_Paid'])
            ->where('due_date', '<', ($on = Carbon::parse($on ?? today())->startOfDay())->toDateString())
            ->min('due_date');

        return $earliest ? (int) abs($on->diffInDays($earliest)) : 0;
    }
}

<?php

namespace App\Providers;

use App\Http\Controllers\Auth\LoginController;
use App\Http\Middleware\ClientPages;
use App\Models\AccountingPeriod;
use App\Models\ApprovalRequest;
use App\Models\AppRule;
use App\Models\AssetDepreciation;
use App\Models\AuditFinding;
use App\Models\AuditLog;
use App\Models\AuditSeal;
use App\Models\BankAccount;
use App\Models\BankMatch;
use App\Models\BankReconciliation;
use App\Models\BankStatement;
use App\Models\BankStatementLine;
use App\Models\BaseRate;
use App\Models\BillingInvoice;
use App\Models\Branch;
use App\Models\BranchTransfer;
use App\Models\Budget;
use App\Models\BureauReport;
use App\Models\Campaign;
use App\Models\Center;
use App\Models\CenterMeeting;
use App\Models\CenterMeetingAttendance;
use App\Models\CenterMember;
use App\Models\Charge;
use App\Models\ChargeApplication;
use App\Models\ClickpesaTransaction;
use App\Models\Client;
use App\Models\ClientCheck;
use App\Models\ClientMove;
use App\Models\ClientRefund;
use App\Models\Coa;
use App\Models\Collateral;
use App\Models\CollateralSale;
use App\Models\CollateralShortfall;
use App\Models\CollateralValuation;
use App\Models\Collection;
use App\Models\CollectionCase;
use App\Models\Complaint;
use App\Models\ComplianceDuty;
use App\Models\ComplianceDutyRecord;
use App\Models\ComplianceFiling;
use App\Models\CreditLine;
use App\Models\CreditScore;
use App\Models\CrmContact;
use App\Models\CrmTask;
use App\Models\DecisionRule;
use App\Models\Department;
use App\Models\Dividend;
use App\Models\Document;
use App\Models\DunningRule;
use App\Models\ExchangeRate;
use App\Models\Expense;
use App\Models\ExtraForm;
use App\Models\ExtraRow;
use App\Models\FamilyMember;
use App\Models\FixedAsset;
use App\Models\FixedDeposit;
use App\Models\FormDraft;
use App\Models\FundingPartner;
use App\Models\GatewayPayout;
use App\Models\GeneralLedgerBalance;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Guarantor;
use App\Models\Holiday;
use App\Models\IdentityLookup;
use App\Models\IncomeTaxYear;
use App\Models\Institution;
use App\Models\InstitutionApps;
use App\Models\Insurance;
use App\Models\InsuranceClaim;
use App\Models\Insurer;
use App\Models\InsurerPayment;
use App\Models\InterestPosting;
use App\Models\InterestTax;
use App\Models\InterestTaxPayment;
use App\Models\JobApplicant;
use App\Models\JobOpening;
use App\Models\JournalEntry;
use App\Models\JournalRule;
use App\Models\Lead;
use App\Models\LeadStage;
use App\Models\Letter;
use App\Models\LetterTemplate;
use App\Models\Loan;
use App\Models\LoanAdjustment;
use App\Models\LoanCategory;
use App\Models\LoanCheque;
use App\Models\LoanClassChange;
use App\Models\LoanDecision;
use App\Models\LoanFundAccount;
use App\Models\LoanFundTransaction;
use App\Models\LoanGood;
use App\Models\LoanGuarantee;
use App\Models\LoanOffer;
use App\Models\LoanOfficerChange;
use App\Models\LoanPause;
use App\Models\LoanPayout;
use App\Models\LoanProduct;
use App\Models\LoanProvision;
use App\Models\LoanRecovery;
use App\Models\LoanRepayment;
use App\Models\LoanRestructure;
use App\Models\LoanSale;
use App\Models\LoanSalesCheck;
use App\Models\LoanTransfer;
use App\Models\MailFile;
use App\Models\Mailing;
use App\Models\MailLabel;
use App\Models\MoneyMove;
use App\Models\MoneySending;
use App\Models\OfficeCabinet;
use App\Models\OfficeFile;
use App\Models\OfficeFileLoan;
use App\Models\OfficeFolder;
use App\Models\OfficePaper;
use App\Models\OfficePaperStep;
use App\Models\OfficePaperVersion;
use App\Models\OfficerTarget;
use App\Models\OnlineMeeting;
use App\Models\OnlineMeetingPerson;
use App\Models\OnlineMeetingTask;
use App\Models\Originator;
use App\Models\OriginatorPayment;
use App\Models\OutgoingMessage;
use App\Models\PartnerClaim;
use App\Models\PartnerPayment;
use App\Models\PayeBand;
use App\Models\PayheadRate;
use App\Models\PaymentFile;
use App\Models\PayrollEmployee;
use App\Models\PayrollEmployeePayhead;
use App\Models\PayrollExtra;
use App\Models\PayrollLeave;
use App\Models\PayrollPayhead;
use App\Models\PayrollRun;
use App\Models\PayrollSalary;
use App\Models\PayrollSalaryBreakdown;
use App\Models\Plan;
use App\Models\PrepaidCost;
use App\Models\PrepaidRelease;
use App\Models\ProvisioningRule;
use App\Models\RecurringDeposit;
use App\Models\RecurringEntry;
use App\Models\ReferralReward;
use App\Models\RepaymentSchedule;
use App\Models\SavedReport;
use App\Models\SavingsAccount;
use App\Models\SavingsPerson;
use App\Models\SavingsProduct;
use App\Models\SavingsProductRate;
use App\Models\SavingsTransaction;
use App\Models\Scopes\BranchScope;
use App\Models\Scopes\InstitutionScope;
use App\Models\Security;
use App\Models\ShareAccount;
use App\Models\ShareMovement;
use App\Models\ShareProduct;
use App\Models\Signing;
use App\Models\SkipRequest;
use App\Models\StaffAdvance;
use App\Models\StaffAdvancePayment;
use App\Models\StaffAppraisal;
use App\Models\StaffAttendance;
use App\Models\StaffBenefit;
use App\Models\StaffClaim;
use App\Models\StaffLoan;
use App\Models\StaffPay;
use App\Models\StaffRecord;
use App\Models\StandingOrder;
use App\Models\StatutoryPayment;
use App\Models\StrLog;
use App\Models\Subscription;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\SupportVisitor;
use App\Models\Survey;
use App\Models\SurveyReply;
use App\Models\SystemLog;
use App\Models\TaxPayment;
use App\Models\TillMovement;
use App\Models\TillSession;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VicobaAttendance;
use App\Models\VicobaCertificate;
use App\Models\VicobaControlReport;
use App\Models\VicobaFine;
use App\Models\VicobaFundLedger;
use App\Models\VicobaLoan;
use App\Models\VicobaLoanRepayment;
use App\Models\VicobaLoanRequest;
use App\Models\VicobaMeeting;
use App\Models\VicobaMeetingItem;
use App\Models\VicobaMember;
use App\Models\VicobaRuleChange;
use App\Models\VicobaShareMove;
use App\Models\VicobaShareOut;
use App\Models\VicobaTerm;
use App\Models\VicobaTransfer;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Models\WithheldTax;
use App\Models\YearClosing;
use App\Rules\NotCommonPassword;
use App\Services\Approvals;
use App\Services\Currencies;
use App\Services\Messenger;
use App\Services\MoneyAccounts;
use App\Services\Payslips;
use App\Services\SmsService;
use App\Support\Abilities;
use App\Support\AppAccess;
use App\Support\AppRegistry;
use App\Support\ListPage;
use App\Support\Lists;
use App\Support\SupportVisit;
use App\Support\Tenant;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /** Models that belong to a single institution (tenant). */
    /** @var array<class-string<Model>, string> How each record is tied to a branch (see BranchScope). */
    private const BRANCH_RECORDS = [
        Branch::class => 'id',
        Client::class => 'branch_id',
        Group::class => 'branch_id',
        Center::class => 'branch_id',
        Loan::class => 'branch_id',
        SavingsAccount::class => 'branch_id',
        ShareAccount::class => 'branch_id',
        FixedDeposit::class => 'branch_id',
        RecurringDeposit::class => 'branch_id',
        LoanRepayment::class => 'loan',
        LoanRecovery::class => 'loan',
        LoanPause::class => 'loan',
        LoanAdjustment::class => 'loan',
        LoanPayout::class => 'loan',
        LoanCheque::class => 'loan',
        StandingOrder::class => 'account',
        LoanGuarantee::class => 'loan',
        CollateralSale::class => 'loan',
        ClientRefund::class => 'loan',
        CollateralShortfall::class => 'loan',
        CreditLine::class => 'branch_id',
        CrmContact::class => 'client',
        Letter::class => 'branch_id',
        SkipRequest::class => 'loan',
        PartnerClaim::class => 'loan',
        LoanTransfer::class => 'loan',
        LoanOffer::class => 'loan',
        LoanDecision::class => 'loan',
        MoneySending::class => 'loan',
        FamilyMember::class => 'client',
        BureauReport::class => 'client',
        ClientCheck::class => 'client',
        Lead::class => 'branch_id',
        LoanSale::class => 'loan',
        LoanSalesCheck::class => 'loan',
        RepaymentSchedule::class => 'loan',
        Collection::class => 'loan',
        CollectionCase::class => 'loan',
        SurveyReply::class => 'client',
        OutgoingMessage::class => 'client',
        LoanOfficerChange::class => 'loan',
        LoanClassChange::class => 'loan',
        Collateral::class => 'loan',
        InsuranceClaim::class => 'loan',
        SavingsTransaction::class => 'account',
        ShareMovement::class => 'account',
        CenterMeeting::class => 'center',
        CreditScore::class => 'client',
    ];

    protected static array $tenantModels = [
        ReferralReward::class,
        AppRule::class,
        VicobaCertificate::class,
        OnlineMeeting::class,
        OnlineMeetingPerson::class,
        OnlineMeetingTask::class,
        OfficeCabinet::class,
        OfficeFolder::class,
        OfficeFile::class,
        OfficeFileLoan::class,
        Department::class,
        OfficePaper::class,
        OfficePaperStep::class,
        OfficePaperVersion::class,
        FormDraft::class,
        MailFile::class,
        MailLabel::class,
        ShareProduct::class,
        ShareAccount::class,
        ShareMovement::class,
        Dividend::class,
        ApprovalRequest::class,
        Signing::class,
        Branch::class,
        Center::class,
        Client::class,
        Group::class,
        Guarantor::class,
        AuditLog::class,
        LoanFundAccount::class,
        LoanProduct::class,
        Loan::class,
        Collateral::class,
        Security::class,
        CreditLine::class,
        LeadStage::class,
        CrmTask::class,
        CrmContact::class,
        OfficerTarget::class,
        PaymentFile::class,
        LetterTemplate::class,
        Letter::class,
        SkipRequest::class,
        YearClosing::class,
        LoanCategory::class,
        PartnerClaim::class,
        LoanTransfer::class,
        LoanOffer::class,
        LoanDecision::class,
        FamilyMember::class,
        DecisionRule::class,
        BureauReport::class,
        ClientCheck::class,
        ComplianceFiling::class,
        ComplianceDuty::class,
        ComplianceDutyRecord::class,
        Lead::class,
        Originator::class,
        Vendor::class,
        TaxPayment::class,
        WithheldTax::class,
        IncomeTaxYear::class,
        PrepaidCost::class,
        PrepaidRelease::class,
        RecurringEntry::class,
        LoanGood::class,
        GatewayPayout::class,
        IdentityLookup::class, ExchangeRate::class,
        OriginatorPayment::class,
        LoanSale::class,
        LoanSalesCheck::class,
        Charge::class,
        Complaint::class,
        FixedDeposit::class,
        RecurringDeposit::class,
        SavingsProduct::class,
        SavingsProductRate::class,
        SavingsPerson::class,
        SavingsAccount::class,
        LoanRepayment::class,
        LoanRecovery::class,
        LoanPause::class,
        LoanAdjustment::class,
        LoanPayout::class,
        LoanCheque::class,
        StandingOrder::class,
        Holiday::class,
        LoanGuarantee::class,
        CollateralSale::class,
        ClientRefund::class,
        CollateralShortfall::class,
        CollateralValuation::class,
        FundingPartner::class,
        PartnerPayment::class,
        WebhookEndpoint::class,
        WebhookDelivery::class,
        RepaymentSchedule::class,
        LoanFundTransaction::class,
        Collection::class,
        CollectionCase::class,
        DunningRule::class,
        ClientMove::class,
        LoanOfficerChange::class,
        LoanClassChange::class,
        BranchTransfer::class,
        TillMovement::class,
        JournalRule::class,
        Campaign::class,
        OutgoingMessage::class,
        SavedReport::class,
        Mailing::class,
        Survey::class,
        SurveyReply::class,
        ExtraForm::class,
        ExtraRow::class,
        SavingsTransaction::class,
        PayrollRun::class,
        PayrollSalary::class,
        PayrollSalaryBreakdown::class,
        PayrollEmployeePayhead::class,
        PayrollLeave::class,
        CenterMeeting::class,
        CenterMeetingAttendance::class,
        GroupMember::class,
        CenterMember::class,
        VicobaMember::class,
        InterestPosting::class,
        Subscription::class,
        BillingInvoice::class,
        CreditScore::class,
        InstitutionApps::class,
        BankReconciliation::class,
        BankStatement::class,
        BankStatementLine::class,
        BankMatch::class,
        MoneyMove::class,
        MoneySending::class,
        AuditFinding::class,
        AuditSeal::class,
        Coa::class,
        AccountingPeriod::class,
        JournalEntry::class,
        GeneralLedgerBalance::class,
        BankAccount::class,
        Expense::class,
        ProvisioningRule::class,
        LoanProvision::class,
        LoanRestructure::class,
        PayeBand::class,
        PayheadRate::class,
        PayrollEmployee::class,
        PayrollPayhead::class,
        StrLog::class,
        SystemLog::class,
        VicobaMeeting::class,
        VicobaMeetingItem::class,
        VicobaFundLedger::class,
        VicobaLoan::class,
        VicobaLoanRepayment::class,
        VicobaLoanRequest::class,
        VicobaFine::class,
        VicobaAttendance::class,
        VicobaShareMove::class,
        VicobaTransfer::class,
        VicobaTerm::class,
        VicobaRuleChange::class,
        VicobaControlReport::class,
        VicobaShareOut::class,
        ClickpesaTransaction::class,
        ChargeApplication::class,
        BaseRate::class,
        InterestTax::class,
        InterestTaxPayment::class,
        Insurer::class,
        InsurerPayment::class,
        InsuranceClaim::class,
        Document::class,
        StaffAttendance::class,
        StaffAdvance::class,
        StaffLoan::class,
        StaffPay::class,
        StaffBenefit::class,
        StaffClaim::class,
        StaffAppraisal::class,
        JobOpening::class,
        JobApplicant::class,
        PayrollExtra::class,
        StaffAdvancePayment::class,
        StaffRecord::class,
        FixedAsset::class,
        TillSession::class,
        SupplierBill::class,
        SupplierPayment::class,
        Budget::class,
        StatutoryPayment::class,
        AssetDepreciation::class,
        Insurance\Product::class,
        Insurance\Customer::class,
        Insurance\Intermediary::class,
        Insurance\Reinsurer::class,
        Insurance\Treaty::class,
        Insurance\TreatyShare::class,
        Insurance\Policy::class,
        Insurance\PolicyItem::class,
        Insurance\Beneficiary::class,
        Insurance\Transaction::class,
        Insurance\Instalment::class,
        Insurance\Receipt::class,
        Insurance\Claim::class,
        Insurance\ClaimRule::class,
        Insurance\LossReport::class,
        Insurance\ClaimShare::class,
        Insurance\ClaimMovement::class,
        Insurance\ClaimCession::class,
        Insurance\Cession::class,
        Insurance\Settlement::class,
        Insurance\Closing::class,
    ];

    public function register(): void
    {
        // One for the whole request: it knows when it is running work somebody agreed to.
        $this->app->scoped(Approvals::class);
        $this->app->scoped(AppAccess::class);
        $this->app->scoped(Currencies::class);
        $this->app->singleton(SmsService::class);
        // One, for it remembers whose mail account is in use.
        $this->app->singleton(Messenger::class);
    }

    public function boot(): void
    {
        Builder::macro('listing', fn (bool $search = true, string $pageName = 'page'): ListPage => Lists::page($this, $search, $pageName));
        foreach ([Institution::class, Subscription::class, InstitutionApps::class, Plan::class] as $about) {
            $about::saved(fn () => Tenant::forget());
            $about::deleted(fn () => Tenant::forget());
        }
        Builder::macro('searched', fn (?string $text): Builder => Lists::search($this, $text));

        RateLimiter::for('login', function (Request $request) {
            $email = Str::lower(trim((string) $request->string('email')));

            // One address against one account, one address against many accounts, and many addresses against one account.
            // The last is loose, so that a stranger cannot easily keep somebody out by guessing wrongly on purpose.
            return [
                Limit::perMinute(5)->by('login:'.$email.'|'.$request->ip()),
                Limit::perMinute(30)->by('login-from:'.$request->ip()),
                Limit::perHour(100)->by('login-to:'.$email),
            ];
        });
        RateLimiter::for('register', fn (Request $request) => [Limit::perMinute(6)->by('register:'.$request->ip()), Limit::perHour(30)->by('register-hour:'.$request->ip())]);
        RateLimiter::for('forgot', fn (Request $request) => [
            Limit::perMinute(5)->by('forgot:'.$request->ip()),
            Limit::perHour(5)->by('forgot-to:'.Str::lower(trim((string) $request->string('email')))),
        ]);
        RateLimiter::for('reset', fn (Request $request) => [Limit::perMinute(6)->by('reset:'.$request->ip()), Limit::perHour(20)->by('reset-hour:'.$request->ip())]);

        Password::defaults(fn () => Password::min(10)->mixedCase()->numbers()->rules([new NotCommonPassword]));

        // Before the key is checked, so that guessing keys is slowed down too.
        RateLimiter::for('api', fn (Request $request) => Limit::perMinute(120)->by($request->bearerToken() ? sha1($request->bearerToken()).'|'.$request->ip() : $request->ip()));

        RateLimiter::for('find', fn (Request $request) => Limit::perMinute(90)->by('find:'.$request->user()?->id));

        // Pages open to everybody.
        RateLimiter::for('apply', fn (Request $request) => [Limit::perMinute(5)->by('apply:'.$request->ip()), Limit::perDay(40)->by('apply-day:'.$request->ip())]);
        RateLimiter::for('client-code', fn (Request $request) => Limit::perMinute(10)->by('client-code:'.$request->ip()));
        RateLimiter::for('client-pay', fn (Request $request) => Limit::perMinute(3)->by('client-pay:'.($request->session()->get(ClientPages::SESSION)['client'] ?? $request->ip())));

        // By account, not by address: whoever is here already knows the password.
        RateLimiter::for('login-code', function (Request $request) {
            $account = 'code:'.($request->session()->get(LoginController::WAITING)['id'] ?? $request->ip());

            return [Limit::perMinute(5)->by($account.':minute'), Limit::perHour(30)->by($account.':hour')];
        });

        $this->registerPermissions();
        $this->shareNavigation();
        $this->limitToBranch();

        foreach (static::$tenantModels as $model) {
            $model::addGlobalScope(new InstitutionScope);

            $model::creating(function (Model $model) {
                $id = Tenant::currentId();

                if ($id && $model->institution_id === null) {
                    $model->institution_id = $id;
                }
            });
        }
    }

    /** Staff limited to one branch neither see nor create the records of another. */
    protected function limitToBranch(): void
    {
        foreach (self::BRANCH_RECORDS as $model => $path) {
            $model::addGlobalScope(new BranchScope($path));

            if ($path === 'branch_id') {
                $model::creating(function (Model $record): void {
                    $record->branch_id = BranchScope::branchId() ?? $record->branch_id;
                });
            }
        }
    }

    /** What the application shell shows around every page: the user's apps and the current one. */
    protected function shareNavigation(): void
    {
        View::composer(['payroll.index', 'payroll._salary_rows', 'hr.staff.show', 'hr.me'], fn ($view) => $view->with('slipLanguage', once(fn () => Payslips::language())));
        View::composer(['layouts.app', 'loans.overview'], function ($view) {
            $user = Auth::user();
            $apps = $user ? AppRegistry::visibleTo($user) : [];
            $current = $user?->isSuperAdmin() ? 'saas' : AppRegistry::forRoute(Route::currentRouteName());

            $view->with([
                'apps' => $apps,
                'currentApp' => $apps[$current] ?? null,
                'currentAppKey' => isset($apps[$current]) ? $current : null,
                'tenant' => Tenant::institution(),
                'visitRoles' => $user instanceof SupportVisitor ? SupportVisit::roles($user->institution) : collect(),
                'moneyAccounts' => $user && Tenant::currentId() ? app(MoneyAccounts::class)->choices(Tenant::currentId(), $user) : collect(),
            ]);
        });
    }

    /** Register every ability in config/permissions.php as a Gate. */
    protected function registerPermissions(): void
    {
        // The platform owner runs the platform and its own people, and has no part in the work of an institution.
        Gate::before(fn (User $user, string $ability): ?bool => $user->isSuperAdmin() ? in_array($ability, ['platform.manage', 'settings.manage', 'users.manage'], true) : null);

        foreach (array_keys(config('permissions')) as $ability) {
            Gate::define($ability, fn (User $user): bool => in_array($ability, Abilities::of($user), true));
        }

        // Everyone on the staff list has a page of their own, whatever their role is.
        Gate::define('hr.self', fn (User $user): bool => $user->exists && PayrollEmployee::where('user_id', $user->id)->exists());

        Gate::define('till.open', fn (User $user): bool => $user->can('till.use') || $user->can('till.review'));

        Gate::define('loans.approve', function (User $user, ?Loan $loan = null): bool {
            $roles = $user->roleCodes();

            if (in_array('director', $roles, true)) {
                return true;
            }

            return in_array('loans.approve', Abilities::of($user), true)
                && ($loan === null || $loan->created_by !== $user->id);
        });
    }
}

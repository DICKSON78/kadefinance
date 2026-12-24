<?php

namespace App\Providers;

use App\Http\Controllers\Auth\LoginController;
use App\Models\AccountingPeriod;
use App\Models\AssetDepreciation;
use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\BankReconciliation;
use App\Models\BillingInvoice;
use App\Models\Branch;
use App\Models\Budget;
use App\Models\Center;
use App\Models\CenterMeeting;
use App\Models\CenterMeetingAttendance;
use App\Models\CenterMember;
use App\Models\Charge;
use App\Models\ChargeApplication;
use App\Models\ClickpesaTransaction;
use App\Models\Client;
use App\Models\Coa;
use App\Models\Collateral;
use App\Models\Collection;
use App\Models\Complaint;
use App\Models\CreditScore;
use App\Models\Document;
use App\Models\Expense;
use App\Models\FixedAsset;
use App\Models\FixedDeposit;
use App\Models\GeneralLedgerBalance;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Guarantor;
use App\Models\Institution;
use App\Models\InstitutionApps;
use App\Models\Insurance;
use App\Models\InsuranceClaim;
use App\Models\Insurer;
use App\Models\InsurerPayment;
use App\Models\InterestPosting;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanFundAccount;
use App\Models\LoanFundTransaction;
use App\Models\LoanProduct;
use App\Models\LoanProvision;
use App\Models\LoanRepayment;
use App\Models\LoanRestructure;
use App\Models\PayeBand;
use App\Models\PayrollEmployee;
use App\Models\PayrollEmployeePayhead;
use App\Models\PayrollLeave;
use App\Models\PayrollPayhead;
use App\Models\PayrollRun;
use App\Models\PayrollSalary;
use App\Models\PayrollSalaryBreakdown;
use App\Models\ProvisioningRule;
use App\Models\RecurringDeposit;
use App\Models\RepaymentSchedule;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\SavingsTransaction;
use App\Models\Scopes\BranchScope;
use App\Models\Scopes\InstitutionScope;
use App\Models\StaffAdvance;
use App\Models\StaffAdvancePayment;
use App\Models\StaffAttendance;
use App\Models\StaffRecord;
use App\Models\StatutoryPayment;
use App\Models\StrLog;
use App\Models\Subscription;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\SystemLog;
use App\Models\TillSession;
use App\Models\User;
use App\Models\VicobaFundLedger;
use App\Models\VicobaMeeting;
use App\Models\VicobaMeetingItem;
use App\Models\VicobaMember;
use App\Services\SmsService;
use App\Support\AppRegistry;
use App\Support\Tenant;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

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
        FixedDeposit::class => 'branch_id',
        RecurringDeposit::class => 'branch_id',
        LoanRepayment::class => 'loan',
        RepaymentSchedule::class => 'loan',
        Collection::class => 'loan',
        Collateral::class => 'loan',
        InsuranceClaim::class => 'loan',
        SavingsTransaction::class => 'account',
        CenterMeeting::class => 'center',
        CreditScore::class => 'client',
    ];

    protected static array $tenantModels = [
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
        Charge::class,
        Complaint::class,
        FixedDeposit::class,
        RecurringDeposit::class,
        SavingsProduct::class,
        SavingsAccount::class,
        LoanRepayment::class,
        RepaymentSchedule::class,
        LoanFundTransaction::class,
        Collection::class,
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
        PayrollEmployee::class,
        PayrollPayhead::class,
        StrLog::class,
        SystemLog::class,
        VicobaMeeting::class,
        VicobaMeetingItem::class,
        VicobaFundLedger::class,
        ClickpesaTransaction::class,
        ChargeApplication::class,
        Insurer::class,
        InsurerPayment::class,
        InsuranceClaim::class,
        Document::class,
        StaffAttendance::class,
        StaffAdvance::class,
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
        Insurance\ClaimShare::class,
        Insurance\ClaimMovement::class,
        Insurance\ClaimCession::class,
        Insurance\Cession::class,
        Insurance\Settlement::class,
        Insurance\Closing::class,
    ];

    public function register(): void
    {
        $this->app->singleton(SmsService::class);
    }

    public function boot(): void
    {
        RateLimiter::for('login', function (Request $request) {
            return Limit::perMinute(5)->by($request->input('email') ?: $request->ip());
        });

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
        View::composer(['layouts.app', 'dashboard.index'], function ($view) {
            $user = Auth::user();
            $apps = $user ? AppRegistry::visibleTo($user) : [];
            $current = AppRegistry::forRoute(Route::currentRouteName());

            $view->with([
                'apps' => $apps,
                'currentApp' => $apps[$current] ?? null,
                'currentAppKey' => isset($apps[$current]) ? $current : null,
                'tenant' => Tenant::institution(),
                'tenants' => $user?->isSuperAdmin() ? Institution::withoutGlobalScopes()->orderBy('name')->get(['id', 'name']) : collect(),
            ]);
        });
    }

    /** Register every ability in config/permissions.php as a Gate. */
    protected function registerPermissions(): void
    {
        Gate::before(fn (User $user): ?bool => $user->isSuperAdmin() ? true : null);

        foreach (config('permissions') as $ability => $roles) {
            Gate::define($ability, fn (User $user): bool => array_intersect($user->roleCodes(), $roles) !== []);
        }

        // Everyone on the staff list has a page of their own, whatever their role is.
        Gate::define('hr.self', fn (User $user): bool => PayrollEmployee::where('user_id', $user->id)->exists());

        Gate::define('till.open', fn (User $user): bool => $user->can('till.use') || $user->can('till.review'));

        Gate::define('loans.approve', function (User $user, ?Loan $loan = null): bool {
            $roles = $user->roleCodes();

            if (in_array('director', $roles, true)) {
                return true;
            }

            return array_intersect($roles, config('permissions')['loans.approve']) !== []
                && ($loan === null || $loan->created_by !== $user->id);
        });
    }
}

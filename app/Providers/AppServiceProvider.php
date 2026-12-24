<?php

namespace App\Providers;

use App\Models\AccountingPeriod;
use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\BankReconciliation;
use App\Models\BillingInvoice;
use App\Models\Branch;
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
use App\Models\Expense;
use App\Models\FixedDeposit;
use App\Models\GeneralLedgerBalance;
use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Guarantor;
use App\Models\Institution;
use App\Models\InstitutionApps;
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
use App\Models\Scopes\InstitutionScope;
use App\Models\StrLog;
use App\Models\Subscription;
use App\Models\SystemLog;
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

        $this->registerPermissions();
        $this->shareNavigation();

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

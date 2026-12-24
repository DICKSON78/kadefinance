<?php

use App\Http\Controllers\Accounting\CoaController;
use App\Http\Controllers\Accounting\FixedAssetController;
use App\Http\Controllers\Accounting\JournalController;
use App\Http\Controllers\AccountingPeriodController;
use App\Http\Controllers\AlertController;
use App\Http\Controllers\AppStoreController;
use App\Http\Controllers\AreaAnalysisController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BotReturnController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\BranchPerformanceController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CenterController;
use App\Http\Controllers\ChargeController;
use App\Http\Controllers\ClickpesaWebhookController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\CollateralController;
use App\Http\Controllers\ComplianceController;
use App\Http\Controllers\CouncilLoanController;
use App\Http\Controllers\CreditController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\FixedDepositController;
use App\Http\Controllers\GenderEngagementController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\GuarantorController;
use App\Http\Controllers\Hr\AdvanceController;
use App\Http\Controllers\Hr\AttendanceController;
use App\Http\Controllers\Hr\LeaveController;
use App\Http\Controllers\Hr\MyWorkController;
use App\Http\Controllers\Hr\StaffController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\InstitutionController;
use App\Http\Controllers\Insurance\ClaimController;
use App\Http\Controllers\Insurance\CustomerController as InsuredController;
use App\Http\Controllers\Insurance\IntermediaryController;
use App\Http\Controllers\Insurance\OverviewController;
use App\Http\Controllers\Insurance\PolicyController;
use App\Http\Controllers\Insurance\PremiumController;
use App\Http\Controllers\Insurance\ProductController as InsuranceProductController;
use App\Http\Controllers\Insurance\ReinsuranceController;
use App\Http\Controllers\Insurance\ReportController as InsuranceReportController;
use App\Http\Controllers\InsuranceController;
use App\Http\Controllers\LateLoanController;
use App\Http\Controllers\LoanController;
use App\Http\Controllers\LoanFundController;
use App\Http\Controllers\LoanProductController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\NotificationLogController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\ProvisionController;
use App\Http\Controllers\RecordController;
use App\Http\Controllers\RecurringDepositController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\SaasController;
use App\Http\Controllers\SavingsAccountController;
use App\Http\Controllers\SavingsProductController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SupplierBillController;
use App\Http\Controllers\SystemLogController;
use App\Http\Controllers\TillController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VicobaController;
use App\Models\Plan;
use App\Models\User;
use App\Support\AppRegistry;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
*/
Route::get('/', function () {
    return view('landing', [
        'apps' => AppRegistry::forInstitutions(),
        'plans' => Plan::where('is_active', true)->whereNull('institution_id')->where('monthly_price', '>', 0)->orderBy('monthly_price')->get(),
    ]);
})->name('landing');
Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:login')->name('login.post');
Route::get('/login/code', [LoginController::class, 'showCodeForm'])->name('login.code');
Route::post('/login/code', [LoginController::class, 'code'])->middleware('throttle:login-code')->name('login.code.post');
Route::get('/register', [RegisterController::class, 'showRegisterForm'])->name('register');
Route::post('/register', [RegisterController::class, 'register'])->name('register.post');
Route::get('/locations/{level}/{parent}', LocationController::class)->whereIn('level', ['district', 'ward', 'street'])->whereNumber('parent')->middleware('throttle:120,1')->name('locations');

// ============ Password reset ============
Route::get('/forgot-password', [ForgotPasswordController::class, 'showLinkRequestForm'])->name('password.request');
Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLink'])->name('password.email');
Route::get('/reset-password/{token}', [ForgotPasswordController::class, 'showResetForm'])->name('password.reset');
Route::post('/reset-password', [ForgotPasswordController::class, 'reset'])->name('password.store');

// ============ Email verification ============
Route::get('/email/verify/{user}/{hash}', function (User $user, string $hash) {
    if (! hash_equals(sha1($user->email), $hash)) {
        abort(403);
    }
    if (! $user->hasVerifiedEmail()) {
        $user->forceFill(['email_verified_at' => now()])->save();
    }

    return redirect()->route('login')->with('status', 'Your email address has been verified. Please sign in to continue.');
})->middleware('signed')->name('verification.verify');

// ============ Legal pages ============
Route::view('/terms', 'legal.terms')->name('terms');
Route::view('/privacy', 'legal.privacy')->name('privacy');

// ============ Clickpesa webhook (public; CSRF exempt) ============
Route::post('/clickpesa/webhook', [ClickpesaWebhookController::class, 'handle']);

Route::middleware(['auth', 'trial', 'log.activity', 'app'])->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    // ============ Dashboard ============
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // ============ Home & App Store ============
    Route::get('/home', [AppStoreController::class, 'home'])->name('home');
    Route::get('/apps', [AppStoreController::class, 'index'])->name('app.store.index')->middleware('can:apps.manage');
    Route::post('/apps/{appKey}/toggle', [AppStoreController::class, 'toggle'])->name('app.store.toggle')->middleware('can:apps.manage');

    // ============ Wateja (Clients) ============
    Route::get('/clients', [ClientController::class, 'index'])->name('clients.index');
    Route::get('/clients/create', [ClientController::class, 'create'])->name('clients.create')->middleware('can:clients.manage');

    // ============ Vikundi (Groups) ============
    Route::get('/clients/groups', [GroupController::class, 'index'])->name('clients.groups');
    Route::get('/clients/groups/create', [GroupController::class, 'create'])->name('clients.groups.create')->middleware('can:clients.manage');
    Route::post('/clients/groups', [GroupController::class, 'store'])->name('clients.groups.store')->middleware('can:clients.manage');
    Route::get('/clients/groups/{group}', [GroupController::class, 'show'])->name('clients.groups.show');
    Route::get('/clients/groups/{group}/edit', [GroupController::class, 'edit'])->name('clients.groups.edit')->middleware('can:clients.manage');
    Route::put('/clients/groups/{group}', [GroupController::class, 'update'])->name('clients.groups.update')->middleware('can:clients.manage');
    Route::delete('/clients/groups/{group}', [GroupController::class, 'destroy'])->name('clients.groups.destroy')->middleware('can:clients.manage');
    Route::post('/clients/groups/{group}/members', [GroupController::class, 'addMember'])->name('clients.groups.members.add')->middleware('can:clients.manage');
    Route::delete('/clients/groups/{group}/members/{client}', [GroupController::class, 'removeMember'])->name('clients.groups.members.remove')->middleware('can:clients.manage');

    // ============ Wadhamini (Guarantors) ============
    Route::get('/clients/guarantors', [GuarantorController::class, 'index'])->name('clients.guarantors');
    Route::post('/clients/guarantors', [GuarantorController::class, 'store'])->name('clients.guarantors.store')->middleware('can:clients.manage');
    Route::put('/clients/guarantors/{guarantor}', [GuarantorController::class, 'update'])->name('clients.guarantors.update')->middleware('can:clients.manage');
    Route::delete('/clients/guarantors/{guarantor}', [GuarantorController::class, 'destroy'])->name('clients.guarantors.destroy')->middleware('can:clients.manage');

    Route::post('/clients', [ClientController::class, 'store'])->name('clients.store')->middleware('can:clients.manage');
    Route::get('/clients/{client}', [ClientController::class, 'show'])->name('clients.show');
    Route::get('/clients/{client}/edit', [ClientController::class, 'edit'])->name('clients.edit')->middleware('can:clients.manage');
    Route::put('/clients/{client}', [ClientController::class, 'update'])->name('clients.update')->middleware('can:clients.manage');
    Route::delete('/clients/{client}', [ClientController::class, 'destroy'])->name('clients.destroy')->middleware('can:clients.manage');

    // ============ Centers ============
    Route::get('/centers', [CenterController::class, 'index'])->name('centers.index');
    Route::get('/centers/create', [CenterController::class, 'create'])->name('centers.create')->middleware('can:clients.manage');
    Route::post('/centers', [CenterController::class, 'store'])->name('centers.store')->middleware('can:clients.manage');
    Route::get('/centers/{center}/edit', [CenterController::class, 'edit'])->name('centers.edit')->middleware('can:clients.manage');
    Route::put('/centers/{center}', [CenterController::class, 'update'])->name('centers.update')->middleware('can:clients.manage');
    Route::post('/centers/{center}/toggle', [CenterController::class, 'toggle'])->name('centers.toggle')->middleware('can:clients.manage');
    Route::post('/centers/{center}/members', [CenterController::class, 'addMember'])->name('centers.members.add')->middleware('can:clients.manage');
    Route::delete('/centers/{center}/members/{client}', [CenterController::class, 'removeMember'])->name('centers.members.remove')->middleware('can:clients.manage');
    Route::get('/centers/{center}/meetings', [CenterController::class, 'meetings'])->name('centers.meetings');
    Route::post('/centers/{center}/meetings', [CenterController::class, 'storeMeeting'])->name('centers.meetings.store')->middleware('can:clients.manage');
    Route::get('/centers/meetings/{meeting}/attendance', [CenterController::class, 'attendance'])->name('centers.attendance');
    Route::post('/centers/meetings/{meeting}/attendance', [CenterController::class, 'saveAttendance'])->name('centers.attendance.save')->middleware('can:clients.manage');
    Route::post('/centers/meetings/{meeting}/collect', [CenterController::class, 'collect'])->name('centers.collect')->middleware(['can:loans.repay', 'till']);
    Route::get('/centers/{center}', [CenterController::class, 'show'])->name('centers.show');

    // ============ Mikopo (Loans) ============
    Route::get('/loans', [LoanController::class, 'index'])->name('loans.index');
    Route::get('/loans/applications', [LoanController::class, 'applications'])->name('loans.applications');
    Route::get('/loans/create', [LoanController::class, 'create'])->name('loans.create')->middleware('can:loans.apply');
    Route::get('/loans/products', [LoanProductController::class, 'index'])->name('loans.products');
    Route::get('/loans/products/create', [LoanProductController::class, 'create'])->name('loans.products.create')->middleware('can:loans.products');
    Route::post('/loans/products', [LoanProductController::class, 'store'])->name('loans.products.store')->middleware('can:loans.products');
    Route::get('/loans/products/{product}', [LoanProductController::class, 'show'])->name('loans.products.show');
    Route::get('/loans/products/{product}/edit', [LoanProductController::class, 'edit'])->name('loans.products.edit')->middleware('can:loans.products');
    Route::put('/loans/products/{product}', [LoanProductController::class, 'update'])->name('loans.products.update')->middleware('can:loans.products');
    Route::delete('/loans/products/{product}', [LoanProductController::class, 'destroy'])->name('loans.products.destroy')->middleware('can:loans.products');
    Route::get('/loans/repayments', [LoanController::class, 'repayments'])->name('loans.repayments');
    Route::post('/loans/repayments/{repayment}/reverse', [LoanController::class, 'reverseRepayment'])->name('loans.repayments.reverse')->middleware('can:loans.reverse');
    Route::get('/loans/collaterals', [CollateralController::class, 'index'])->name('loans.collaterals');
    Route::post('/loans/{loan}/collaterals', [CollateralController::class, 'store'])->name('loans.collaterals.store')->middleware('can:loans.apply');
    Route::post('/loans/collaterals/{collateral}/release', [CollateralController::class, 'release'])->name('loans.collaterals.release')->middleware('can:loans.approve');
    Route::get('/loans/schedule-preview', [LoanController::class, 'schedulePreview'])->name('loans.schedule-preview')->middleware('can:loans.apply');
    Route::get('/loans/active', [LoanController::class, 'active'])->name('loans.active');
    Route::get('/loans/pending', [LoanController::class, 'pending'])->name('loans.pending');
    Route::get('/loans/completed', [LoanController::class, 'completed'])->name('loans.completed');
    Route::get('/loans/disbursements', [LoanController::class, 'disbursements'])->name('loans.disbursements');
    Route::get('/loans/late', [LateLoanController::class, 'index'])->name('loans.late')->middleware('can:loans.follow_up');
    Route::post('/loans/{loan}/follow-ups', [LateLoanController::class, 'store'])->name('loans.follow_ups.store')->middleware('can:loans.follow_up');
    // The controller asks for `loans.repay` or `savings.transact`, depending on what is charged.
    Route::post('/charges/apply', [ChargeController::class, 'apply'])->name('charges.apply');
    Route::get('/loans/calculator', [LoanController::class, 'calculator'])->name('loans.calculator');

    Route::post('/loans', [LoanController::class, 'store'])->name('loans.store')->middleware('can:loans.apply');
    Route::get('/loans/{loan}', [LoanController::class, 'show'])->name('loans.show');
    Route::get('/loans/{loan}/agreement', [LoanController::class, 'agreement'])->name('loans.agreement');
    Route::get('/loans/{loan}/edit', [LoanController::class, 'edit'])->name('loans.edit')->middleware('can:loans.apply');
    Route::put('/loans/{loan}', [LoanController::class, 'update'])->name('loans.update')->middleware('can:loans.apply');
    Route::post('/loans/{loan}/approve', [LoanController::class, 'approve'])->name('loans.approve')->middleware('can:loans.approve,loan');
    Route::post('/loans/{loan}/reject', [LoanController::class, 'reject'])->name('loans.reject')->middleware('can:loans.approve,loan');
    Route::post('/loans/{loan}/disburse', [LoanController::class, 'disburse'])->name('loans.disburse')->middleware(['can:loans.disburse', 'till']);
    Route::post('/loans/{loan}/repay', [LoanController::class, 'repay'])->name('loans.repay')->middleware(['can:loans.repay', 'till']);
    Route::get('/loans/{loan}/restructures', [LoanController::class, 'restructures'])->name('loans.restructures')->middleware('can:loans.restructure');
    Route::post('/loans/{loan}/restructures', [LoanController::class, 'storeRestructure'])->name('loans.restructure.store')->middleware('can:loans.restructure');
    Route::post('/loans/{loan}/write-off', [LoanController::class, 'writeOff'])->name('loans.writeoff')->middleware('can:loans.writeoff');
    Route::delete('/loans/{loan}', [LoanController::class, 'destroy'])->name('loans.destroy')->middleware('can:loans.apply');

    // ============ Akiba (Savings) — App: Savings ============
    Route::middleware('app:savings')->group(function () {
        Route::get('/savings', [SavingsAccountController::class, 'index'])->name('savings.index')->middleware('can:savings.view');
        Route::get('/savings/accounts/create', [SavingsAccountController::class, 'create'])->name('savings.create')->middleware('can:savings.transact');
        Route::post('/savings/accounts', [SavingsAccountController::class, 'store'])->name('savings.store')->middleware('can:savings.transact');
        Route::get('/savings/accounts/{account}', [SavingsAccountController::class, 'show'])->name('savings.show')->middleware('can:savings.view');
        Route::post('/savings/accounts/{account}/deposit', [SavingsAccountController::class, 'deposit'])->name('savings.deposit')->middleware(['can:savings.transact', 'till']);
        Route::post('/savings/accounts/{account}/withdraw', [SavingsAccountController::class, 'withdraw'])->name('savings.withdraw')->middleware(['can:savings.transact', 'till']);
        Route::post('/savings/accounts/{account}/pay-loan', [SavingsAccountController::class, 'payLoan'])->name('savings.pay_loan')->middleware('can:savings.transact');
        Route::post('/savings/accounts/{account}/hold', [SavingsAccountController::class, 'hold'])->name('savings.hold')->middleware('can:savings.hold');
        Route::post('/savings/transactions/{transaction}/reverse', [SavingsAccountController::class, 'reverse'])->name('savings.reverse')->middleware('can:savings.reverse');
        Route::post('/savings/accounts/{account}/close', [SavingsAccountController::class, 'close'])->name('savings.close')->middleware('can:savings.transact');
        Route::get('/savings/accounts/{account}/transactions', [SavingsAccountController::class, 'transactions'])->name('savings.transactions')->middleware('can:savings.view');
        Route::get('/savings/accounts/{account}/transfer', [SavingsAccountController::class, 'transferForm'])->name('savings.transfer')->middleware('can:savings.transact');
        Route::post('/savings/accounts/{account}/transfer', [SavingsAccountController::class, 'transfer'])->name('savings.transfer.post')->middleware('can:savings.transact');

        // Savings Dashboard / Interest
        Route::get('/savings/dashboard', [SavingsAccountController::class, 'dashboard'])->name('savings.dashboard')->middleware('can:savings.view');
        Route::get('/savings/post-interest', [SavingsAccountController::class, 'postInterestForm'])->name('savings.post_interest')->middleware('can:savings.interest');
        Route::post('/savings/post-interest', [SavingsAccountController::class, 'postInterest'])->name('savings.post_interest.post')->middleware('can:savings.interest');
        Route::get('/savings/interest-history', [SavingsAccountController::class, 'interestHistory'])->name('savings.interest_history')->middleware('can:savings.interest');

        // Bidhaa za Akiba
        Route::get('/savings/products', [SavingsProductController::class, 'index'])->name('savings.products')->middleware('can:savings.view');
        Route::get('/savings/products/create', [SavingsProductController::class, 'create'])->name('savings.products.create')->middleware('can:savings.products');
        Route::post('/savings/products', [SavingsProductController::class, 'store'])->name('savings.products.store')->middleware('can:savings.products');
        Route::get('/savings/products/{product}', [SavingsProductController::class, 'show'])->name('savings.products.show')->middleware('can:savings.view');
        Route::get('/savings/products/{product}/edit', [SavingsProductController::class, 'edit'])->name('savings.products.edit')->middleware('can:savings.products');
        Route::put('/savings/products/{product}', [SavingsProductController::class, 'update'])->name('savings.products.update')->middleware('can:savings.products');

        // Amana za Muda (Fixed Deposits)
        Route::get('/savings/fixed-deposits', [FixedDepositController::class, 'index'])->name('savings.fixed_deposits')->middleware('can:savings.view');
        Route::get('/savings/fixed-deposits/create', [FixedDepositController::class, 'create'])->name('savings.fixed_deposits.create')->middleware('can:savings.transact');
        Route::post('/savings/fixed-deposits', [FixedDepositController::class, 'store'])->name('savings.fixed_deposits.store')->middleware(['can:savings.transact', 'till']);
        Route::get('/savings/fixed-deposits/{deposit}', [FixedDepositController::class, 'show'])->name('savings.fixed_deposits.show')->middleware('can:savings.view');
        Route::post('/savings/fixed-deposits/{deposit}/close', [FixedDepositController::class, 'close'])->name('savings.fixed_deposits.close')->middleware(['can:savings.transact', 'till']);

        // Amana za Mara kwa Mara (Recurring Deposits)
        Route::get('/savings/recurring-deposits', [RecurringDepositController::class, 'index'])->name('savings.recurring_deposits')->middleware('can:savings.view');
        Route::get('/savings/recurring-deposits/create', [RecurringDepositController::class, 'create'])->name('savings.recurring_deposits.create')->middleware('can:savings.transact');
        Route::post('/savings/recurring-deposits', [RecurringDepositController::class, 'store'])->name('savings.recurring_deposits.store')->middleware('can:savings.transact');
        Route::get('/savings/recurring-deposits/{deposit}', [RecurringDepositController::class, 'show'])->name('savings.recurring_deposits.show')->middleware('can:savings.view');
        Route::post('/savings/recurring-deposits/{deposit}/pay', [RecurringDepositController::class, 'pay'])->name('savings.recurring_deposits.pay')->middleware(['can:savings.transact', 'till']);
        Route::post('/savings/recurring-deposits/{deposit}/close', [RecurringDepositController::class, 'close'])->name('savings.recurring_deposits.close')->middleware(['can:savings.transact', 'till']);
    });

    // ============ Cashier till ============
    Route::middleware('app:accounting')->group(function () {
        Route::get('/accounting/till', [TillController::class, 'index'])->name('accounting.till')->middleware('can:till.open');
        Route::post('/accounting/till', [TillController::class, 'open'])->name('accounting.till.open')->middleware('can:till.use');
        Route::post('/accounting/till/rule', [TillController::class, 'rule'])->name('accounting.till.rule')->middleware('can:settings.manage');
        Route::get('/accounting/till/{session}', [TillController::class, 'show'])->name('accounting.till.show')->middleware('can:till.open');
        Route::post('/accounting/till/{session}/close', [TillController::class, 'close'])->name('accounting.till.close')->middleware('can:till.use');
        Route::post('/accounting/till/{session}/review', [TillController::class, 'review'])->name('accounting.till.review')->middleware('can:till.review');
    });

    // ============ Uhasibu (Accounting) — App: Accounting ============
    Route::middleware(['can:accounting.manage', 'app:accounting'])->group(function () {
        Route::get('/accounting/coa', [CoaController::class, 'index'])->name('accounting.coa');
        Route::post('/accounting/coa', [CoaController::class, 'store'])->name('accounting.coa.store');
        Route::put('/accounting/coa/{coa}', [CoaController::class, 'update'])->name('accounting.coa.update');
        Route::delete('/accounting/coa/{coa}', [CoaController::class, 'destroy'])->name('accounting.coa.destroy');

        Route::get('/accounting/expenses', [ExpenseController::class, 'index'])->name('accounting.expenses');
        Route::post('/accounting/expenses', [ExpenseController::class, 'store'])->name('accounting.expenses.store');
        Route::post('/accounting/expenses/{expense}/reverse', [ExpenseController::class, 'reverse'])->name('accounting.expenses.reverse');

        Route::get('/accounting/bills', [SupplierBillController::class, 'index'])->name('accounting.bills');
        Route::post('/accounting/bills', [SupplierBillController::class, 'store'])->name('accounting.bills.store');
        Route::post('/accounting/bills/{bill}/pay', [SupplierBillController::class, 'pay'])->name('accounting.bills.pay');
        Route::post('/accounting/bills/{bill}/reverse', [SupplierBillController::class, 'reverse'])->name('accounting.bills.reverse');
        Route::get('/accounting/budget', [BudgetController::class, 'index'])->name('accounting.budget');
        Route::post('/accounting/budget', [BudgetController::class, 'store'])->name('accounting.budget.store');

        Route::get('/accounting/journals', [JournalController::class, 'index'])->name('accounting.journals');
        Route::get('/accounting/journals/create', [JournalController::class, 'create'])->name('accounting.journals.create');
        Route::post('/accounting/journals', [JournalController::class, 'store'])->name('accounting.journals.store');
        Route::get('/accounting/journals/{journal}', [JournalController::class, 'show'])->name('accounting.journals.show');
        Route::get('/accounting/journals/{journal}/edit', [JournalController::class, 'edit'])->name('accounting.journals.edit');
        Route::put('/accounting/journals/{journal}', [JournalController::class, 'update'])->name('accounting.journals.update');
        Route::post('/accounting/journals/{journal}/post', [JournalController::class, 'post'])->name('accounting.journals.post');
        Route::post('/accounting/journals/{journal}/void', [JournalController::class, 'void'])->name('accounting.journals.void');

        Route::get('/accounting/trial-balance', [JournalController::class, 'trialBalance'])->name('accounting.trial_balance');
        Route::get('/accounting/income-statement', [JournalController::class, 'incomeStatement'])->name('accounting.income_statement');
        Route::get('/accounting/balance-sheet', [JournalController::class, 'balanceSheet'])->name('accounting.balance_sheet');
        Route::get('/accounting/ledger', [JournalController::class, 'generalLedger'])->name('accounting.ledger');
        Route::get('/accounting/cash-flow', [JournalController::class, 'cashFlow'])->name('accounting.cash_flow');
        Route::get('/accounting/reconciliation', [JournalController::class, 'reconciliationIndex'])->name('accounting.reconciliation.index');
        Route::get('/accounting/reconciliation/create', [JournalController::class, 'reconciliation'])->name('accounting.reconciliation.create');
        Route::post('/accounting/reconciliation', [JournalController::class, 'reconciliationStore'])->name('accounting.reconciliation.store');
        Route::get('/accounting/reconciliation/{recon}/edit', [JournalController::class, 'reconciliationEdit'])->name('accounting.reconciliation.edit');
        Route::put('/accounting/reconciliation/{recon}', [JournalController::class, 'reconciliationUpdate'])->name('accounting.reconciliation.update');
        Route::delete('/accounting/reconciliation/{recon}', [JournalController::class, 'reconciliationDestroy'])->name('accounting.reconciliation.destroy');

        // Charges
        Route::get('/accounting/charges', [ChargeController::class, 'index'])->name('accounting.charges');
        Route::post('/accounting/charges', [ChargeController::class, 'store'])->name('accounting.charges.store');
        Route::get('/accounting/charges/{charge}', [ChargeController::class, 'show'])->name('accounting.charges.show');
        Route::post('/accounting/charges/{charge}/toggle', [ChargeController::class, 'toggle'])->name('accounting.charges.toggle');

        // Loan Fund
        Route::get('/accounting/loan-fund', [LoanFundController::class, 'index'])->name('accounting.loan_fund');
        Route::post('/accounting/loan-fund/accounts', [LoanFundController::class, 'storeAccount'])->name('accounting.loan_fund.accounts.store');
        Route::post('/accounting/loan-fund/deposit', [LoanFundController::class, 'deposit'])->name('accounting.loan_fund.deposit');
        Route::post('/accounting/loan-fund/withdraw', [LoanFundController::class, 'withdraw'])->name('accounting.loan_fund.withdraw');
        Route::get('/accounting/loan-fund/history', [LoanFundController::class, 'history'])->name('accounting.loan_fund.history');

        // Provisions
        Route::get('/accounting/provisions', [ProvisionController::class, 'index'])->name('accounting.provisions');
        Route::post('/accounting/provisions/calculate', [ProvisionController::class, 'calculate'])->name('accounting.provisions.calculate');
        Route::post('/accounting/provisions/post', [ProvisionController::class, 'post'])->name('accounting.provisions.post');
        Route::post('/accounting/provisions/rules', [ProvisionController::class, 'rules_save'])->name('accounting.provisions.rules_store');

        // Accounting Periods
        Route::get('/accounting/assets', [FixedAssetController::class, 'index'])->name('accounting.assets');
        Route::post('/accounting/assets', [FixedAssetController::class, 'store'])->name('accounting.assets.store');
        Route::post('/accounting/assets/depreciation', [FixedAssetController::class, 'depreciate'])->name('accounting.assets.depreciate');
        Route::put('/accounting/assets/{asset}', [FixedAssetController::class, 'update'])->name('accounting.assets.update');
        Route::post('/accounting/assets/{asset}/dispose', [FixedAssetController::class, 'dispose'])->name('accounting.assets.dispose');
        Route::get('/accounting/periods', [AccountingPeriodController::class, 'index'])->name('accounting.periods');
        Route::post('/accounting/periods', [AccountingPeriodController::class, 'create'])->name('accounting.periods.store');
        Route::post('/accounting/periods/current', [AccountingPeriodController::class, 'current'])->name('accounting.periods.current');
        Route::post('/accounting/periods/{period}/close', [AccountingPeriodController::class, 'close'])->name('accounting.periods.close');
        Route::post('/accounting/periods/{period}/lock', [AccountingPeriodController::class, 'lock'])->name('accounting.periods.lock');
        Route::post('/accounting/periods/{period}/open', [AccountingPeriodController::class, 'open'])->name('accounting.periods.open');
    });

    // ============ Ripoti (Reports) — App: Reports ============
    Route::middleware(['can:insurance.view', 'app:insurance'])->group(function () {
        Route::get('/insurance', [InsuranceController::class, 'index'])->name('insurance.index');
        Route::get('/insurance/loans', [InsuranceController::class, 'loans'])->name('insurance.loans');
        Route::get('/insurance/claims', [InsuranceController::class, 'claims'])->name('insurance.claims');
        Route::post('/insurance/claims', [InsuranceController::class, 'storeClaim'])->name('insurance.claims.store');
        Route::middleware('can:insurance.manage')->group(function () {
            Route::post('/insurance/claims/{claim}/decide', [InsuranceController::class, 'decideClaim'])->name('insurance.claims.decide');
            Route::post('/insurance/claims/{claim}/settle', [InsuranceController::class, 'settleClaim'])->name('insurance.claims.settle');
            Route::get('/insurance/insurers', [InsuranceController::class, 'insurers'])->name('insurance.insurers');
            Route::post('/insurance/insurers', [InsuranceController::class, 'saveInsurer'])->name('insurance.insurers.store');
            Route::put('/insurance/insurers/{insurer}', [InsuranceController::class, 'saveInsurer'])->name('insurance.insurers.update');
            Route::post('/insurance/insurers/{insurer}/payments', [InsuranceController::class, 'payInsurer'])->name('insurance.insurers.pay');
        });
    });

    // ============ Kampuni ya bima (Insurance company) ============
    Route::middleware(['can:ins.view', 'app:insurer'])->prefix('insurer')->name('ins.')->group(function () {
        Route::get('/', [OverviewController::class, 'index'])->name('index');
        Route::put('/company', [OverviewController::class, 'company'])->name('company')->middleware('can:ins.setup');

        Route::get('/customers', [InsuredController::class, 'index'])->name('customers.index');
        Route::get('/customers/create', [InsuredController::class, 'create'])->name('customers.create')->middleware('can:ins.underwrite');
        Route::post('/customers', [InsuredController::class, 'store'])->name('customers.store')->middleware('can:ins.underwrite');
        Route::get('/customers/{customer}', [InsuredController::class, 'show'])->name('customers.show');
        Route::get('/customers/{customer}/edit', [InsuredController::class, 'edit'])->name('customers.edit')->middleware('can:ins.underwrite');
        Route::put('/customers/{customer}', [InsuredController::class, 'update'])->name('customers.update')->middleware('can:ins.underwrite');

        Route::get('/quotations', [PolicyController::class, 'quotes'])->name('quotes');
        Route::get('/renewals', [PolicyController::class, 'renewals'])->name('renewals');
        Route::get('/policies', [PolicyController::class, 'index'])->name('policies.index');
        Route::get('/policies/{policy}', [PolicyController::class, 'show'])->whereNumber('policy')->name('policies.show');
        Route::get('/policies/{policy}/document', [PolicyController::class, 'document'])->name('policies.document');
        Route::middleware('can:ins.underwrite')->group(function () {
            Route::get('/policies/create', [PolicyController::class, 'create'])->name('policies.create');
            Route::post('/policies', [PolicyController::class, 'store'])->name('policies.store');
            Route::get('/policies/{policy}/edit', [PolicyController::class, 'edit'])->name('policies.edit');
            Route::put('/policies/{policy}', [PolicyController::class, 'update'])->name('policies.update');
            Route::post('/policies/{policy}/decide', [PolicyController::class, 'decide'])->name('policies.decide');
            Route::post('/policies/{policy}/issue', [PolicyController::class, 'issue'])->name('policies.issue');
            Route::post('/policies/{policy}/endorse', [PolicyController::class, 'endorse'])->name('policies.endorse');
            Route::post('/policies/{policy}/cancel', [PolicyController::class, 'cancel'])->name('policies.cancel');
            Route::post('/policies/{policy}/renew', [PolicyController::class, 'renew'])->name('policies.renew');
        });

        Route::get('/premium', [PremiumController::class, 'index'])->name('premium');
        Route::get('/receipts/{receipt}', [PremiumController::class, 'show'])->name('receipts.show');
        Route::post('/policies/{policy}/receipts', [PremiumController::class, 'store'])->name('receipts.store')->middleware('can:ins.cash');
        Route::post('/receipts/{receipt}/reverse', [PremiumController::class, 'reverse'])->name('receipts.reverse')->middleware('can:ins.books');
        Route::post('/premium/taxes', [PremiumController::class, 'payTax'])->name('taxes.pay')->middleware('can:ins.books');

        Route::get('/commission', [IntermediaryController::class, 'commission'])->name('commission')->middleware('can:ins.books');
        Route::post('/commission', [IntermediaryController::class, 'pay'])->name('commission.pay')->middleware('can:ins.books');
        Route::get('/intermediaries', [IntermediaryController::class, 'index'])->name('intermediaries');
        Route::post('/intermediaries', [IntermediaryController::class, 'store'])->name('intermediaries.store')->middleware('can:ins.setup');
        Route::put('/intermediaries/{intermediary}', [IntermediaryController::class, 'update'])->name('intermediaries.update')->middleware('can:ins.setup');

        Route::get('/claims', [ClaimController::class, 'index'])->name('claims.index');
        Route::get('/claims/create', [ClaimController::class, 'create'])->name('claims.create')->middleware('can:ins.claims');
        Route::get('/claims/{claim}', [ClaimController::class, 'show'])->name('claims.show');
        Route::get('/claims/{claim}/voucher', [ClaimController::class, 'voucher'])->name('claims.voucher');
        Route::post('/claims/{claim}/pay', [ClaimController::class, 'pay'])->name('claims.pay')->middleware('can:ins.cash');
        Route::post('/claims/{claim}/record', [ClaimController::class, 'record'])->name('claims.record')->middleware('can:ins.cash');
        Route::post('/claims/{claim}/decide', [ClaimController::class, 'decide'])->name('claims.decide')->middleware('can:ins.claims_approve');
        Route::post('/claims/{claim}/reopen', [ClaimController::class, 'reopen'])->name('claims.reopen')->middleware('can:ins.claims_approve');
        Route::middleware('can:ins.claims')->group(function () {
            Route::post('/policies/{policy}/claims', [ClaimController::class, 'store'])->name('claims.store');
            Route::post('/claims/{claim}/step', [ClaimController::class, 'step'])->name('claims.step');
            Route::post('/claims/{claim}/reserve', [ClaimController::class, 'reserve'])->name('claims.reserve');
        });

        Route::get('/reinsurance', [ReinsuranceController::class, 'index'])->name('reinsurance')->middleware('can:ins.books');
        Route::get('/reinsurers/{reinsurer}/bordereau', [ReinsuranceController::class, 'bordereau'])->name('reinsurers.bordereau')->middleware('can:ins.books');
        Route::post('/reinsurance/settle', [ReinsuranceController::class, 'settle'])->name('reinsurance.settle')->middleware('can:ins.books');
        Route::post('/reinsurers', [ReinsuranceController::class, 'storeReinsurer'])->name('reinsurers.store')->middleware('can:ins.setup');
        Route::put('/reinsurers/{reinsurer}', [ReinsuranceController::class, 'updateReinsurer'])->name('reinsurers.update')->middleware('can:ins.setup');
        Route::post('/treaties', [ReinsuranceController::class, 'storeTreaty'])->name('treaties.store')->middleware('can:ins.setup');
        Route::delete('/treaties/{treaty}', [ReinsuranceController::class, 'destroyTreaty'])->name('treaties.destroy')->middleware('can:ins.setup');

        Route::get('/products', [InsuranceProductController::class, 'index'])->name('products.index');
        Route::get('/products/create', [InsuranceProductController::class, 'create'])->name('products.create')->middleware('can:ins.setup');
        Route::post('/products', [InsuranceProductController::class, 'store'])->name('products.store')->middleware('can:ins.setup');
        Route::get('/products/{product}', [InsuranceProductController::class, 'show'])->name('products.show');
        Route::get('/products/{product}/edit', [InsuranceProductController::class, 'edit'])->name('products.edit')->middleware('can:ins.setup');
        Route::put('/products/{product}', [InsuranceProductController::class, 'update'])->name('products.update')->middleware('can:ins.setup');

        Route::get('/reports/performance', [InsuranceReportController::class, 'performance'])->name('reports')->middleware('can:ins.books');
        Route::get('/reports/premium', [InsuranceReportController::class, 'premium'])->name('reports.premium')->middleware('can:ins.books');
        Route::get('/reports/reserves', [InsuranceReportController::class, 'closings'])->name('closings')->middleware('can:ins.books');
        Route::post('/reports/reserves', [InsuranceReportController::class, 'close'])->name('closings.store')->middleware('can:ins.books');
    });

    // ============ In-app alerts (the bell in the header) ============
    Route::get('/alerts', [AlertController::class, 'index'])->name('alerts.index');
    Route::get('/alerts/feed', [AlertController::class, 'feed'])->name('alerts.feed');
    Route::post('/alerts/read', [AlertController::class, 'readAll'])->name('alerts.read');
    Route::get('/alerts/{id}', [AlertController::class, 'open'])->name('alerts.open');

    Route::middleware('app:reports')->group(function () {
        Route::get('/reports/portfolio', [ReportsController::class, 'portfolio'])->name('reports.portfolio');
        Route::get('/reports/par', [ReportsController::class, 'par'])->name('reports.par');
        Route::get('/reports/collections', [ReportsController::class, 'collections'])->name('reports.collections');
        Route::get('/reports/operations', [ReportsController::class, 'operations'])->name('reports.operations');
        Route::get('/reports/par-aging', [ReportsController::class, 'parAging'])->name('reports.par_aging');
        Route::get('/reports/portfolio-trend', [ReportsController::class, 'portfolioTrend'])->name('reports.portfolio_trend');
        Route::get('/reports/loan-product-performance', [ReportsController::class, 'loanProductPerformance'])->name('reports.loan_product_performance');
        Route::get('/reports/client-survival', [ReportsController::class, 'clientSurvival'])->name('reports.client_survival');
        Route::get('/reports/branches', BranchPerformanceController::class)->middleware('can:reports.branches')->name('reports.branches');
        Route::get('/reports/areas', AreaAnalysisController::class)->name('reports.areas');
        Route::get('/reports/gender', GenderEngagementController::class)->name('reports.gender');
    });

    // ============ Compliance / BOT Returns — App: Compliance ============
    Route::middleware(['can:compliance.manage', 'app:compliance'])->group(function () {
        Route::get('/compliance', [ComplianceController::class, 'index'])->name('compliance.index');
        Route::post('/compliance/profile', [ComplianceController::class, 'profileStore'])->name('compliance.profile');
        Route::get('/compliance/classification', [ComplianceController::class, 'classification'])->name('compliance.classification');
        Route::get('/compliance/statistical', [ComplianceController::class, 'statistical'])->name('compliance.statistical');
        Route::get('/compliance/ctr', [ComplianceController::class, 'ctr'])->name('compliance.ctr');
        Route::get('/compliance/str', [ComplianceController::class, 'strIndex'])->name('compliance.str');
        Route::post('/compliance/str', [ComplianceController::class, 'strStore'])->name('compliance.str_store');
        Route::post('/compliance/str/{str}/status', [ComplianceController::class, 'strStatus'])->name('compliance.str_status');
        Route::get('/compliance/dormant', [ComplianceController::class, 'dormant'])->name('compliance.dormant');
        Route::get('/compliance/rates', [ComplianceController::class, 'rates'])->name('compliance.rates');
        Route::get('/compliance/fiu', [ComplianceController::class, 'fiuIndex'])->name('compliance.fiu');
        Route::get('/compliance/fiu/export', [ComplianceController::class, 'fiuExport'])->name('compliance.fiu_export');
        Route::get('/compliance/crb', [ComplianceController::class, 'crb'])->name('compliance.crb');
        Route::get('/compliance/crb/export', [ComplianceController::class, 'crbExport'])->name('compliance.crb_export');
        Route::get('/compliance/complaints', [ComplianceController::class, 'complaints'])->name('compliance.complaints');
        Route::post('/compliance/complaints', [ComplianceController::class, 'complaintStore'])->name('compliance.complaint_store');
        Route::post('/compliance/complaints/{complaint}/resolve', [ComplianceController::class, 'complaintResolve'])->name('compliance.complaint_resolve');

        // ============ BOT MSP2 Quarterly Returns ============
        Route::get('/compliance/bot', [BotReturnController::class, 'index'])->name('compliance.bot.index');
        Route::get('/compliance/bot/{report}', [BotReturnController::class, 'editor'])->name('compliance.bot.editor');
        Route::post('/compliance/bot/{report}', [BotReturnController::class, 'save'])->name('compliance.bot.save');
        Route::get('/compliance/bot/{report}/print', [BotReturnController::class, 'print'])->name('compliance.bot.print');
        Route::post('/compliance/bot/{botReturn}/submit', [BotReturnController::class, 'submit'])->name('compliance.bot.submit');
        Route::post('/compliance/bot/{botReturn}/reopen', [BotReturnController::class, 'reopen'])->name('compliance.bot.reopen');
    });

    // ============ VICOBA Mkuu — App: VICOBA ============
    Route::middleware(['can:vicoba.manage', 'app:vicoba'])->group(function () {
        Route::get('/vicoba', [VicobaController::class, 'index'])->name('vicoba.index');
        Route::post('/vicoba', [VicobaController::class, 'store'])->name('vicoba.store');
        Route::get('/vicoba/council-loans', [CouncilLoanController::class, 'index'])->name('vicoba.council.index');
        Route::post('/vicoba/council-loans/limits', [CouncilLoanController::class, 'limits'])->name('vicoba.council.limits');
        Route::get('/vicoba/{group}/council-loan', [CouncilLoanController::class, 'show'])->name('vicoba.council.show');
        Route::put('/vicoba/{group}/council-loan', [CouncilLoanController::class, 'update'])->name('vicoba.council.update');
        Route::put('/vicoba/{group}/council-loan/members', [CouncilLoanController::class, 'members'])->name('vicoba.council.members');
        Route::get('/vicoba/{group}', [VicobaController::class, 'show'])->name('vicoba.show');
        Route::get('/vicoba/{group}/edit', [VicobaController::class, 'edit'])->name('vicoba.edit');
        Route::put('/vicoba/{group}', [VicobaController::class, 'update'])->name('vicoba.update');
        Route::post('/vicoba/{group}/members', [VicobaController::class, 'memberStore'])->name('vicoba.member.store');
        Route::patch('/vicoba/{group}/members/{member}', [VicobaController::class, 'memberUpdate'])->name('vicoba.member.update');
        Route::delete('/vicoba/{group}/members/{member}', [VicobaController::class, 'memberDestroy'])->name('vicoba.member.destroy');
        Route::get('/vicoba/{group}/meetings/create', [VicobaController::class, 'meetingCreate'])->name('vicoba.meeting.create');
        Route::post('/vicoba/{group}/meetings', [VicobaController::class, 'meetingStore'])->name('vicoba.meeting.store');
        Route::post('/vicoba/meetings/{meeting}/reverse', [VicobaController::class, 'meetingReverse'])->name('vicoba.meeting.reverse');
        Route::post('/vicoba/meetings/{meeting}/close', [VicobaController::class, 'meetingClose'])->name('vicoba.meeting.close');
        Route::get('/vicoba/members/{member}/passbook', [VicobaController::class, 'passbook'])->name('vicoba.passbook');
        Route::get('/vicoba/members/{member}/certificate', [VicobaController::class, 'certificate'])->name('vicoba.certificate');
        Route::get('/vicoba/{group}/fund', [VicobaController::class, 'fund'])->name('vicoba.fund');
        Route::post('/vicoba/{group}/social-out', [VicobaController::class, 'socialOut'])->name('vicoba.social.out');
        Route::post('/vicoba/{group}/fund-adjust', [VicobaController::class, 'fundAdjust'])->name('vicoba.fund.adjust');
        Route::get('/vicoba/{group}/reports', [VicobaController::class, 'report'])->name('vicoba.reports');
        Route::get('/vicoba/{group}/shareout', [VicobaController::class, 'shareOut'])->name('vicoba.shareout');
        Route::post('/vicoba/{group}/shareout', [VicobaController::class, 'shareOutExecute'])->name('vicoba.shareout.execute');
        Route::post('/vicoba/{group}/cycle-start', [VicobaController::class, 'cycleStart'])->name('vicoba.cycle.start');
    });

    // ============ SaaS Plan & Billing ============
    Route::get('/billing', [BillingController::class, 'index'])->name('billing.index')->middleware('can:billing.manage');
    Route::post('/billing/plan', [BillingController::class, 'changePlan'])->name('billing.plan')->middleware('can:billing.manage');
    Route::post('/billing/invoices', [BillingController::class, 'generateInvoice'])->name('billing.invoice')->middleware('can:billing.manage');
    Route::post('/billing/invoices/{invoice}/pay', [BillingController::class, 'payByPhone'])->name('billing.invoice.pay')->middleware(['can:billing.manage', 'throttle:10,1']);
    Route::post('/billing/invoices/{invoice}/check', [BillingController::class, 'checkPayment'])->name('billing.invoice.check')->middleware(['can:billing.manage', 'throttle:20,1']);
    Route::post('/billing/invoices/{invoice}/paid', [BillingController::class, 'markPaid'])->name('billing.invoice.paid')->middleware('can:platform.manage');

    // ============ AI Credit Assessment — App: Credit Profile ============
    Route::middleware(['can:credit.manage', 'app:credit'])->group(function () {
        Route::get('/credit', [CreditController::class, 'index'])->name('credit.index');
        Route::get('/credit/assess', [CreditController::class, 'assess'])->name('credit.assess');
        Route::post('/credit/save', [CreditController::class, 'saveAssessment'])->name('credit.save');
        Route::get('/credit/monitor', [CreditController::class, 'monitor'])->name('credit.monitor');
    });

    // ============ Watumiaji (Users) ============
    Route::get('/admin/import', [ImportController::class, 'index'])->name('admin.import')->middleware('can:settings.manage');
    Route::get('/admin/import/{type}/template', [ImportController::class, 'template'])->name('admin.import.template')->middleware('can:settings.manage');
    Route::post('/admin/import', [ImportController::class, 'store'])->name('admin.import.store')->middleware('can:settings.manage');

    Route::get('/users', [UserController::class, 'index'])->name('users.index')->middleware('can:users.manage');
    Route::get('/users/create', [UserController::class, 'create'])->name('users.create')->middleware('can:users.manage');
    Route::post('/users', [UserController::class, 'store'])->name('users.store')->middleware('can:users.manage');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit')->middleware('can:users.manage');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update')->middleware('can:users.manage');
    Route::delete('/users/{user}/two-factor', [UserController::class, 'resetTwoFactor'])->name('users.two_factor.reset')->middleware('can:users.manage');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy')->middleware('can:users.manage');

    // ============ Mipangilio (Settings) ============
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index')->middleware('can:settings.manage');
    Route::post('/settings', [SettingsController::class, 'save'])->name('settings.save')->middleware('can:settings.manage');
    Route::get('/notifications', [NotificationLogController::class, 'index'])->name('notifications.index')->middleware('can:audit.view');
    Route::get('/profile', [LoginController::class, 'profile'])->name('users.profile');
    Route::post('/profile/password', [LoginController::class, 'changePassword'])->name('users.password');
    Route::post('/profile/two-factor', [TwoFactorController::class, 'start'])->name('users.two_factor.start');
    Route::post('/profile/two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('users.two_factor.confirm')->middleware('throttle:10,1');
    Route::delete('/profile/two-factor', [TwoFactorController::class, 'destroy'])->name('users.two_factor.destroy')->middleware('throttle:10,1');

    // ============ Admin: Branches ============
    Route::get('/admin/branches', [BranchController::class, 'index'])->name('admin.branches')->middleware('can:branches.manage');
    Route::post('/admin/branches', [BranchController::class, 'store'])->name('admin.branches.store')->middleware('can:branches.manage');
    Route::get('/admin/branches/{branch}', [BranchController::class, 'show'])->name('admin.branches.show')->middleware('can:branches.manage');
    Route::post('/admin/branches/{branch}/toggle', [BranchController::class, 'toggle'])->name('admin.branches.toggle')->middleware('can:branches.manage');

    // ============ Admin: Institutions ============
    Route::get('/admin/institutions', [InstitutionController::class, 'index'])->name('admin.institutions')->middleware('can:platform.manage');
    Route::post('/admin/institutions', [InstitutionController::class, 'store'])->name('admin.institutions.store')->middleware('can:platform.manage');
    Route::get('/admin/institutions/{institution}', [InstitutionController::class, 'show'])->name('admin.institutions.show')->middleware('can:platform.manage');
    Route::post('/admin/institutions/{institution}/toggle', [InstitutionController::class, 'toggle'])->name('admin.institutions.toggle')->middleware('can:platform.manage');

    // ============ Admin: System Logs ============
    Route::get('/admin/logs', [SystemLogController::class, 'index'])->name('admin.logs')->middleware('can:audit.view');

    // ============ Admin: Audit Trail ============
    Route::get('/admin/audit', [AuditLogController::class, 'index'])->name('admin.audit')->middleware('can:audit.view');
    Route::get('/admin/audit/{log}', [AuditLogController::class, 'show'])->name('admin.audit.show')->middleware('can:audit.view');

    // ============ SaaS Console (platform owner / super admin) ============
    Route::middleware('super.admin')->prefix('saas')->name('saas.')->group(function () {
        Route::get('/', [SaasController::class, 'dashboard'])->name('dashboard');
        Route::get('/institutions', [SaasController::class, 'institutions'])->name('institutions');
        Route::get('/institutions/{institution}', [SaasController::class, 'institutionShow'])->name('institution.show');
        Route::post('/institutions/{institution}/gateway', [SaasController::class, 'gatewaySave'])->name('institution.gateway');
        Route::get('/payments', [SaasController::class, 'payments'])->name('payments');
        Route::get('/plans', [SaasController::class, 'plans'])->name('plans');
        Route::post('/plans', [SaasController::class, 'planStore'])->name('plans.store');
        Route::post('/plans/{plan}', [SaasController::class, 'planUpdate'])->name('plans.update');
        Route::post('/plans/{plan}/toggle', [SaasController::class, 'planToggle'])->name('plans.toggle');
        Route::get('/lists', [RecordController::class, 'lists'])->name('lists');
        Route::post('/lists/{kind}', [RecordController::class, 'store'])->name('lists.store');
        Route::get('/apps', [SaasController::class, 'apps'])->name('apps');
        Route::post('/apps/toggle', [SaasController::class, 'appToggle'])->name('apps.toggle');
        Route::post('/context', [SaasController::class, 'contextSet'])->name('context.set');
        Route::post('/context/clear', [SaasController::class, 'contextClear'])->name('context.clear');
    });

    // ============ Payroll ============
    // ============ HR ============
    Route::prefix('hr')->name('hr.')->group(function () {
        Route::middleware('can:hr.self')->group(function () {
            Route::get('/me', [MyWorkController::class, 'show'])->name('me');
            Route::post('/me/clock', [MyWorkController::class, 'clock'])->name('me.clock');
            Route::post('/me/leaves', [MyWorkController::class, 'leave'])->name('me.leave');
            Route::post('/me/advances', [MyWorkController::class, 'advance'])->name('me.advance');
            Route::get('/me/payslips/{salary}', [MyWorkController::class, 'payslip'])->name('me.payslip');
        });

        Route::middleware('can:hr.manage')->group(function () {
            Route::get('/', [StaffController::class, 'overview'])->name('index');
            Route::get('/staff', [StaffController::class, 'index'])->name('staff.index');
            Route::get('/staff/create', [StaffController::class, 'create'])->name('staff.create');
            Route::post('/staff', [StaffController::class, 'store'])->name('staff.store');
            Route::get('/staff/{employee}', [StaffController::class, 'show'])->name('staff.show');
            Route::get('/staff/{employee}/edit', [StaffController::class, 'edit'])->name('staff.edit');
            Route::put('/staff/{employee}', [StaffController::class, 'update'])->name('staff.update');
            Route::post('/staff/{employee}/toggle', [StaffController::class, 'toggle'])->name('staff.toggle');
            Route::get('/staff/{employee}/particulars', [StaffController::class, 'particulars'])->name('staff.particulars');
            Route::post('/staff/{employee}/records', [StaffController::class, 'record'])->name('staff.records.store');

            Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance');
            Route::post('/attendance', [AttendanceController::class, 'store'])->name('attendance.store');

            Route::get('/leaves', [LeaveController::class, 'index'])->name('leaves');
            Route::post('/leaves', [LeaveController::class, 'store'])->name('leaves.store');
            Route::post('/leaves/{leave}/approve', [LeaveController::class, 'approve'])->name('leaves.approve');
            Route::post('/leaves/{leave}/reject', [LeaveController::class, 'reject'])->name('leaves.reject');

            Route::get('/advances', [AdvanceController::class, 'index'])->name('advances');
            Route::post('/advances', [AdvanceController::class, 'store'])->name('advances.store');
            Route::post('/advances/{advance}/approve', [AdvanceController::class, 'approve'])->name('advances.approve');
            Route::post('/advances/{advance}/reject', [AdvanceController::class, 'reject'])->name('advances.reject');
            Route::post('/advances/{advance}/pay', [AdvanceController::class, 'pay'])->name('advances.pay');
        });
    });

    // ============ Documents ============
    // Who may see or change a file depends on whose file it is, so the controller asks.
    Route::post('/documents/{kind}/{id}', [DocumentController::class, 'store'])->whereIn('kind', ['loan', 'client', 'staff', 'insured', 'policy', 'claim'])->name('documents.store');
    Route::get('/documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
    // Who may do what to which record is in App\Support\Records.
    Route::controller(RecordController::class)->prefix('records/{kind}/{id}')->name('records.')->whereNumber('id')->group(function () {
        Route::get('/edit', 'edit')->name('edit');
        Route::put('/', 'update')->name('update');
        Route::delete('/', 'destroy')->name('destroy');
    });
    Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');

    Route::middleware(['can:payroll.manage', 'app:payroll'])->prefix('payroll')->group(function () {
        Route::get('/', [PayrollController::class, 'index'])->name('payroll.index');
        Route::post('/process', [PayrollController::class, 'process'])->name('payroll.process');
        Route::get('/statutory', [PayrollController::class, 'statutory'])->name('payroll.statutory');
        Route::post('/statutory/pay', [PayrollController::class, 'statutoryPay'])->name('payroll.statutory.pay');
        Route::post('/salaries/approve', [PayrollController::class, 'approveAll'])->name('payroll.approve_all');
        Route::post('/salaries/pay', [PayrollController::class, 'payAll'])->name('payroll.pay_all');
        Route::get('/bank-file', [PayrollController::class, 'bankFile'])->name('payroll.bank_file');

        Route::get('/payheads', [PayrollController::class, 'payheads'])->name('payroll.payheads');
        Route::post('/payheads', [PayrollController::class, 'payheadsStore'])->name('payroll.payheads.store');
        Route::post('/payheads/{payhead}/toggle', [PayrollController::class, 'payheadsToggle'])->name('payroll.payheads.toggle');

        Route::get('/pay-structure/{employee}', [PayrollController::class, 'payStructure'])->name('payroll.pay_structure');
        Route::post('/pay-structure/{employee}', [PayrollController::class, 'payStructureStore'])->name('payroll.pay_structure.store');

        Route::get('/salaries/{salary}/payslip', [PayrollController::class, 'payslip'])->name('payroll.payslip');
        Route::post('/salaries/{salary}/approve', [PayrollController::class, 'salaryApprove'])->name('payroll.salary.approve');
        Route::post('/salaries/{salary}/paid', [PayrollController::class, 'salaryPaid'])->name('payroll.salary.paid');
        Route::post('/salaries/{salary}/cancel', [PayrollController::class, 'salaryCancel'])->name('payroll.salary.cancel');

    });
});

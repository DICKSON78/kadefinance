<?php

use App\Http\Controllers\AppStoreController;
use App\Http\Controllers\Accounting\CoaController;
use App\Http\Controllers\Accounting\JournalController;
use App\Http\Controllers\AccountingPeriodController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\CenterController;
use App\Http\Controllers\ChargeController;
use App\Http\Controllers\ClickpesaWebhookController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FixedDepositController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\GuarantorController;
use App\Http\Controllers\InstitutionController;
use App\Http\Controllers\LoanController;
use App\Http\Controllers\LoanFundController;
use App\Http\Controllers\LoanProductController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\ProvisionController;
use App\Http\Controllers\RecurringDepositController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BotReturnController;
use App\Http\Controllers\ComplianceController;
use App\Http\Controllers\CreditController;
use App\Http\Controllers\VicobaController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\SaasController;
use App\Http\Controllers\SavingsAccountController;
use App\Http\Controllers\SavingsProductController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\NotificationLogController;
use App\Http\Controllers\SystemLogController;
use App\Http\Controllers\UserController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
*/
Route::get('/', function () {
    return view('landing');
})->name('landing');
Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:login')->name('login.post');
Route::get('/register', [RegisterController::class, 'showRegisterForm'])->name('register');
Route::post('/register', [RegisterController::class, 'register'])->name('register.post');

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

Route::middleware(['auth', 'trial', 'log.activity'])->group(function () {
    Route::post('/logout', [LoginController::class, 'logout'])->name('logout');

    // ============ Dashboard ============
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // ============ App Store (Mini-Apps) ============
    Route::get('/apps', [AppStoreController::class, 'index'])->name('app.store.index');
    Route::post('/apps/{appKey}/toggle', [AppStoreController::class, 'toggle'])->name('app.store.toggle');

    // ============ Wateja (Clients) ============
    Route::get('/clients', [ClientController::class, 'index'])->name('clients.index');
    Route::get('/clients/create', [ClientController::class, 'create'])->name('clients.create');

    // ============ Vikundi (Groups) ============
    Route::get('/clients/groups', [GroupController::class, 'index'])->name('clients.groups');
    Route::get('/clients/groups/create', [GroupController::class, 'create'])->name('clients.groups.create');
    Route::post('/clients/groups', [GroupController::class, 'store'])->name('clients.groups.store');
    Route::get('/clients/groups/{group}', [GroupController::class, 'show'])->name('clients.groups.show');
    Route::get('/clients/groups/{group}/edit', [GroupController::class, 'edit'])->name('clients.groups.edit');
    Route::put('/clients/groups/{group}', [GroupController::class, 'update'])->name('clients.groups.update');
    Route::delete('/clients/groups/{group}', [GroupController::class, 'destroy'])->name('clients.groups.destroy');
    Route::post('/clients/groups/{group}/members', [GroupController::class, 'addMember'])->name('clients.groups.members.add');
    Route::delete('/clients/groups/{group}/members/{client}', [GroupController::class, 'removeMember'])->name('clients.groups.members.remove');

    // ============ Wadhamini (Guarantors) ============
    Route::get('/clients/guarantors', [GuarantorController::class, 'index'])->name('clients.guarantors');
    Route::post('/clients/guarantors', [GuarantorController::class, 'store'])->name('clients.guarantors.store');
    Route::put('/clients/guarantors/{guarantor}', [GuarantorController::class, 'update'])->name('clients.guarantors.update');
    Route::delete('/clients/guarantors/{guarantor}', [GuarantorController::class, 'destroy'])->name('clients.guarantors.destroy');

    Route::post('/clients', [ClientController::class, 'store'])->name('clients.store');
    Route::get('/clients/{client}', [ClientController::class, 'show'])->name('clients.show');
    Route::get('/clients/{client}/edit', [ClientController::class, 'edit'])->name('clients.edit');
    Route::put('/clients/{client}', [ClientController::class, 'update'])->name('clients.update');
    Route::delete('/clients/{client}', [ClientController::class, 'destroy'])->name('clients.destroy');

    // ============ Centers ============
    Route::get('/centers', [CenterController::class, 'index'])->name('centers.index');
    Route::get('/centers/create', [CenterController::class, 'create'])->name('centers.create');
    Route::post('/centers', [CenterController::class, 'store'])->name('centers.store');
    Route::get('/centers/{center}/edit', [CenterController::class, 'edit'])->name('centers.edit');
    Route::put('/centers/{center}', [CenterController::class, 'update'])->name('centers.update');
    Route::post('/centers/{center}/toggle', [CenterController::class, 'toggle'])->name('centers.toggle');
    Route::post('/centers/{center}/members', [CenterController::class, 'addMember'])->name('centers.members.add');
    Route::delete('/centers/{center}/members/{client}', [CenterController::class, 'removeMember'])->name('centers.members.remove');
    Route::get('/centers/{center}/meetings', [CenterController::class, 'meetings'])->name('centers.meetings');
    Route::post('/centers/{center}/meetings', [CenterController::class, 'storeMeeting'])->name('centers.meetings.store');
    Route::get('/centers/meetings/{meeting}/attendance', [CenterController::class, 'attendance'])->name('centers.attendance');
    Route::post('/centers/meetings/{meeting}/attendance', [CenterController::class, 'saveAttendance'])->name('centers.attendance.save');
    Route::get('/centers/{center}', [CenterController::class, 'show'])->name('centers.show');

    // ============ Mikopo (Loans) ============
    Route::get('/loans', [LoanController::class, 'index'])->name('loans.index');
    Route::get('/loans/applications', [LoanController::class, 'applications'])->name('loans.applications');
    Route::get('/loans/create', [LoanController::class, 'create'])->name('loans.create');
    Route::get('/loans/products', [LoanProductController::class, 'index'])->name('loans.products');
    Route::get('/loans/products/create', [LoanProductController::class, 'create'])->name('loans.products.create');
    Route::post('/loans/products', [LoanProductController::class, 'store'])->name('loans.products.store');
    Route::get('/loans/products/{product}/edit', [LoanProductController::class, 'edit'])->name('loans.products.edit');
    Route::put('/loans/products/{product}', [LoanProductController::class, 'update'])->name('loans.products.update');
    Route::delete('/loans/products/{product}', [LoanProductController::class, 'destroy'])->name('loans.products.destroy');
    Route::get('/loans/repayments', [LoanController::class, 'repayments'])->name('loans.repayments');
    Route::get('/loans/schedule-preview', [LoanController::class, 'schedulePreview'])->name('loans.schedule-preview');
    Route::get('/loans/active', [LoanController::class, 'active'])->name('loans.active');
    Route::get('/loans/pending', [LoanController::class, 'pending'])->name('loans.pending');
    Route::get('/loans/completed', [LoanController::class, 'completed'])->name('loans.completed');
    Route::get('/loans/disbursements', [LoanController::class, 'disbursements'])->name('loans.disbursements');
    Route::get('/loans/calculator', [LoanController::class, 'calculator'])->name('loans.calculator');

    Route::post('/loans', [LoanController::class, 'store'])->name('loans.store');
    Route::get('/loans/{loan}', [LoanController::class, 'show'])->name('loans.show');
    Route::get('/loans/{loan}/agreement', [LoanController::class, 'agreement'])->name('loans.agreement');
    Route::get('/loans/{loan}/edit', [LoanController::class, 'edit'])->name('loans.edit');
    Route::put('/loans/{loan}', [LoanController::class, 'update'])->name('loans.update');
    Route::post('/loans/{loan}/approve', [LoanController::class, 'approve'])->name('loans.approve');
    Route::post('/loans/{loan}/reject', [LoanController::class, 'reject'])->name('loans.reject');
    Route::post('/loans/{loan}/disburse', [LoanController::class, 'disburse'])->name('loans.disburse');
    Route::post('/loans/{loan}/repay', [LoanController::class, 'repay'])->name('loans.repay');
    Route::get('/loans/{loan}/restructures', [LoanController::class, 'restructures'])->name('loans.restructures');
    Route::post('/loans/{loan}/restructures', [LoanController::class, 'storeRestructure'])->name('loans.restructure.store');
    Route::post('/loans/{loan}/write-off', [LoanController::class, 'writeOff'])->name('loans.writeoff');
    Route::delete('/loans/{loan}', [LoanController::class, 'destroy'])->name('loans.destroy');

    // ============ Akiba (Savings) ============
    Route::get('/savings', [SavingsAccountController::class, 'index'])->name('savings.index');
    Route::get('/savings/accounts/create', [SavingsAccountController::class, 'create'])->name('savings.create');
    Route::post('/savings/accounts', [SavingsAccountController::class, 'store'])->name('savings.store');
    Route::get('/savings/accounts/{account}', [SavingsAccountController::class, 'show'])->name('savings.show');
    Route::post('/savings/accounts/{account}/deposit', [SavingsAccountController::class, 'deposit'])->name('savings.deposit');
    Route::post('/savings/accounts/{account}/withdraw', [SavingsAccountController::class, 'withdraw'])->name('savings.withdraw');
    Route::get('/savings/accounts/{account}/transactions', [SavingsAccountController::class, 'transactions'])->name('savings.transactions');
    Route::get('/savings/accounts/{account}/transfer', [SavingsAccountController::class, 'transferForm'])->name('savings.transfer');
    Route::post('/savings/accounts/{account}/transfer', [SavingsAccountController::class, 'transfer'])->name('savings.transfer.post');

    // Savings Dashboard / Interest
    Route::get('/savings/dashboard', [SavingsAccountController::class, 'dashboard'])->name('savings.dashboard');
    Route::get('/savings/post-interest', [SavingsAccountController::class, 'postInterestForm'])->name('savings.post_interest');
    Route::post('/savings/post-interest', [SavingsAccountController::class, 'postInterest'])->name('savings.post_interest.post');
    Route::get('/savings/interest-history', [SavingsAccountController::class, 'interestHistory'])->name('savings.interest_history');

    // Bidhaa za Akiba
    Route::get('/savings/products', [SavingsProductController::class, 'index'])->name('savings.products');
    Route::get('/savings/products/create', [SavingsProductController::class, 'create'])->name('savings.products.create');
    Route::post('/savings/products', [SavingsProductController::class, 'store'])->name('savings.products.store');
    Route::get('/savings/products/{product}/edit', [SavingsProductController::class, 'edit'])->name('savings.products.edit');
    Route::put('/savings/products/{product}', [SavingsProductController::class, 'update'])->name('savings.products.update');

    // Amana za Muda (Fixed Deposits)
    Route::get('/savings/fixed-deposits', [FixedDepositController::class, 'index'])->name('savings.fixed_deposits');
    Route::get('/savings/fixed-deposits/create', [FixedDepositController::class, 'create'])->name('savings.fixed_deposits.create');
    Route::post('/savings/fixed-deposits', [FixedDepositController::class, 'store'])->name('savings.fixed_deposits.store');
    Route::get('/savings/fixed-deposits/{deposit}', [FixedDepositController::class, 'show'])->name('savings.fixed_deposits.show');
    Route::post('/savings/fixed-deposits/{deposit}/close', [FixedDepositController::class, 'close'])->name('savings.fixed_deposits.close');

    // Amana za Mara kwa Mara (Recurring Deposits)
    Route::get('/savings/recurring-deposits', [RecurringDepositController::class, 'index'])->name('savings.recurring_deposits');
    Route::get('/savings/recurring-deposits/create', [RecurringDepositController::class, 'create'])->name('savings.recurring_deposits.create');
    Route::post('/savings/recurring-deposits', [RecurringDepositController::class, 'store'])->name('savings.recurring_deposits.store');
    Route::get('/savings/recurring-deposits/{deposit}', [RecurringDepositController::class, 'show'])->name('savings.recurring_deposits.show');

    // ============ Uhasibu (Accounting) — App: Accounting ============
    Route::middleware('app:accounting')->group(function () {
    Route::get('/accounting/coa', [CoaController::class, 'index'])->name('accounting.coa');
    Route::post('/accounting/coa', [CoaController::class, 'store'])->name('accounting.coa.store');
    Route::delete('/accounting/coa/{coa}', [CoaController::class, 'destroy'])->name('accounting.coa.destroy');

    Route::get('/accounting/journals', [JournalController::class, 'index'])->name('accounting.journals');
    Route::get('/accounting/journals/create', [JournalController::class, 'create'])->name('accounting.journals.create');
    Route::post('/accounting/journals', [JournalController::class, 'store'])->name('accounting.journals.store');
    Route::get('/accounting/journals/{journal}', [JournalController::class, 'show'])->name('accounting.journals.show');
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
    Route::get('/accounting/periods', [AccountingPeriodController::class, 'index'])->name('accounting.periods');
    Route::post('/accounting/periods', [AccountingPeriodController::class, 'create'])->name('accounting.periods.store');
    Route::post('/accounting/periods/current', [AccountingPeriodController::class, 'current'])->name('accounting.periods.current');
    Route::post('/accounting/periods/{period}/close', [AccountingPeriodController::class, 'close'])->name('accounting.periods.close');
    Route::post('/accounting/periods/{period}/lock', [AccountingPeriodController::class, 'lock'])->name('accounting.periods.lock');
    Route::post('/accounting/periods/{period}/open', [AccountingPeriodController::class, 'open'])->name('accounting.periods.open');
    });

    // ============ Ripoti (Reports) — App: Reports ============
    Route::middleware('app:reports')->group(function () {
    Route::get('/reports/portfolio', [ReportsController::class, 'portfolio'])->name('reports.portfolio');
    Route::get('/reports/par', [ReportsController::class, 'par'])->name('reports.par');
    Route::get('/reports/collections', [ReportsController::class, 'collections'])->name('reports.collections');
    Route::get('/reports/operations', [ReportsController::class, 'operations'])->name('reports.operations');
    Route::get('/reports/par-aging', [ReportsController::class, 'parAging'])->name('reports.par_aging');
    Route::get('/reports/portfolio-trend', [ReportsController::class, 'portfolioTrend'])->name('reports.portfolio_trend');
    Route::get('/reports/loan-product-performance', [ReportsController::class, 'loanProductPerformance'])->name('reports.loan_product_performance');
    Route::get('/reports/client-survival', [ReportsController::class, 'clientSurvival'])->name('reports.client_survival');
    });

    // ============ Compliance / BOT Returns — App: Compliance ============
    Route::middleware('app:compliance')->group(function () {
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
    Route::middleware('app:vicoba')->group(function () {
    Route::get('/vicoba', [VicobaController::class, 'index'])->name('vicoba.index');
    Route::post('/vicoba', [VicobaController::class, 'store'])->name('vicoba.store');
    Route::get('/vicoba/{group}', [VicobaController::class, 'show'])->name('vicoba.show');
    Route::get('/vicoba/{group}/edit', [VicobaController::class, 'edit'])->name('vicoba.edit');
    Route::put('/vicoba/{group}', [VicobaController::class, 'update'])->name('vicoba.update');
    Route::post('/vicoba/{group}/members', [VicobaController::class, 'memberStore'])->name('vicoba.member.store');
    Route::patch('/vicoba/{group}/members/{member}', [VicobaController::class, 'memberUpdate'])->name('vicoba.member.update');
    Route::delete('/vicoba/{group}/members/{member}', [VicobaController::class, 'memberDestroy'])->name('vicoba.member.destroy');
    Route::get('/vicoba/{group}/meetings/create', [VicobaController::class, 'meetingCreate'])->name('vicoba.meeting.create');
    Route::post('/vicoba/{group}/meetings', [VicobaController::class, 'meetingStore'])->name('vicoba.meeting.store');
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
    Route::get('/billing', [BillingController::class, 'index'])->name('billing.index');
    Route::post('/billing/plan', [BillingController::class, 'changePlan'])->name('billing.plan');
    Route::post('/billing/invoices', [BillingController::class, 'generateInvoice'])->name('billing.invoice');
    Route::post('/billing/invoices/{invoice}/paid', [BillingController::class, 'markPaid'])->name('billing.invoice.paid');

    // ============ AI Credit Assessment — App: Credit Profile ============
    Route::middleware('app:credit')->group(function () {
    Route::get('/credit', [CreditController::class, 'index'])->name('credit.index');
    Route::get('/credit/assess', [CreditController::class, 'assess'])->name('credit.assess');
    Route::post('/credit/save', [CreditController::class, 'saveAssessment'])->name('credit.save');
    Route::get('/credit/monitor', [CreditController::class, 'monitor'])->name('credit.monitor');
    });

    // ============ Watumiaji (Users) ============
    Route::get('/users', [UserController::class, 'index'])->name('users.index');
    Route::get('/users/create', [UserController::class, 'create'])->name('users.create');
    Route::post('/users', [UserController::class, 'store'])->name('users.store');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy');

    // ============ Mipangilio (Settings) ============
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::post('/settings', [SettingsController::class, 'save'])->name('settings.save');
    Route::get('/notifications', [NotificationLogController::class, 'index'])->name('notifications.index');
    Route::get('/profile', [LoginController::class, 'profile'])->name('users.profile');
    Route::post('/profile/password', [LoginController::class, 'changePassword'])->name('users.password');

    // ============ Admin: Branches ============
    Route::get('/admin/branches', [BranchController::class, 'index'])->name('admin.branches');
    Route::post('/admin/branches', [BranchController::class, 'store'])->name('admin.branches.store');
    Route::get('/admin/branches/{branch}', [BranchController::class, 'show'])->name('admin.branches.show');
    Route::post('/admin/branches/{branch}/toggle', [BranchController::class, 'toggle'])->name('admin.branches.toggle');

    // ============ Admin: Institutions ============
    Route::get('/admin/institutions', [InstitutionController::class, 'index'])->name('admin.institutions');
    Route::post('/admin/institutions', [InstitutionController::class, 'store'])->name('admin.institutions.store');
    Route::get('/admin/institutions/{institution}', [InstitutionController::class, 'show'])->name('admin.institutions.show');
    Route::post('/admin/institutions/{institution}/toggle', [InstitutionController::class, 'toggle'])->name('admin.institutions.toggle');

    // ============ Admin: System Logs ============
    Route::get('/admin/logs', [SystemLogController::class, 'index'])->name('admin.logs');

    // ============ Admin: Audit Trail ============
    Route::get('/admin/audit', [AuditLogController::class, 'index'])->name('admin.audit');
    Route::get('/admin/audit/{log}', [AuditLogController::class, 'show'])->name('admin.audit.show');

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
        Route::get('/apps', [SaasController::class, 'apps'])->name('apps');
        Route::post('/apps/toggle', [SaasController::class, 'appToggle'])->name('apps.toggle');
        Route::post('/context', [SaasController::class, 'contextSet'])->name('context.set');
        Route::post('/context/clear', [SaasController::class, 'contextClear'])->name('context.clear');
    });

    // ============ Payroll ============
    Route::middleware('app:payroll')->prefix('payroll')->group(function () {
        Route::get('/', [PayrollController::class, 'index'])->name('payroll.index');
        Route::post('/process', [PayrollController::class, 'process'])->name('payroll.process');
        Route::get('/bank-file', [PayrollController::class, 'bankFile'])->name('payroll.bank_file');

        Route::get('/employees', [PayrollController::class, 'employees'])->name('payroll.employees');
        Route::get('/employees/create', [PayrollController::class, 'employeeCreate'])->name('payroll.employees.create');
        Route::post('/employees', [PayrollController::class, 'employeeStore'])->name('payroll.employees.store');
        Route::get('/employees/{employee}', [PayrollController::class, 'employeeShow'])->name('payroll.employees.show');
        Route::post('/employees/{employee}/toggle', [PayrollController::class, 'employeeToggle'])->name('payroll.employees.toggle');

        Route::get('/payheads', [PayrollController::class, 'payheads'])->name('payroll.payheads');
        Route::post('/payheads', [PayrollController::class, 'payheadsStore'])->name('payroll.payheads.store');
        Route::post('/payheads/{payhead}/toggle', [PayrollController::class, 'payheadsToggle'])->name('payroll.payheads.toggle');

        Route::get('/pay-structure/{employee}', [PayrollController::class, 'payStructure'])->name('payroll.pay_structure');
        Route::post('/pay-structure/{employee}', [PayrollController::class, 'payStructureStore'])->name('payroll.pay_structure.store');

        Route::get('/salaries/{salary}/payslip', [PayrollController::class, 'payslip'])->name('payroll.payslip');
        Route::post('/salaries/{salary}/approve', [PayrollController::class, 'salaryApprove'])->name('payroll.salary.approve');
        Route::post('/salaries/{salary}/paid', [PayrollController::class, 'salaryPaid'])->name('payroll.salary.paid');
        Route::post('/salaries/{salary}/cancel', [PayrollController::class, 'salaryCancel'])->name('payroll.salary.cancel');

        Route::get('/leaves', [PayrollController::class, 'leaves'])->name('payroll.leaves');
        Route::post('/leaves', [PayrollController::class, 'leaveStore'])->name('payroll.leaves.store');
        Route::post('/leaves/{leave}/approve', [PayrollController::class, 'leaveApprove'])->name('payroll.leaves.approve');
        Route::post('/leaves/{leave}/reject', [PayrollController::class, 'leaveReject'])->name('payroll.leaves.reject');
    });
});
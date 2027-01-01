<?php

use App\Http\Controllers\Accounting\CoaController;
use App\Http\Controllers\Accounting\CurrencyController;
use App\Http\Controllers\Accounting\FixedAssetController;
use App\Http\Controllers\Accounting\JournalController;
use App\Http\Controllers\Accounting\JournalRuleController;
use App\Http\Controllers\Accounting\MoneyController;
use App\Http\Controllers\Accounting\ReconciliationController;
use App\Http\Controllers\Accounting\RepeatingController;
use App\Http\Controllers\Accounting\StatementController;
use App\Http\Controllers\Accounting\SupplierController;
use App\Http\Controllers\Accounting\TaxController;
use App\Http\Controllers\AccountingPeriodController;
use App\Http\Controllers\AlertController;
use App\Http\Controllers\AppAccessController;
use App\Http\Controllers\ApplyController;
use App\Http\Controllers\AppOverviewController;
use App\Http\Controllers\ApprovalController;
use App\Http\Controllers\AppStoreController;
use App\Http\Controllers\AreaAnalysisController;
use App\Http\Controllers\AuditController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\Auth\ForgotPasswordController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\Auth\WorkAccountController;
use App\Http\Controllers\BaseRateController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\BotReturnController;
use App\Http\Controllers\BranchCashController;
use App\Http\Controllers\BranchController;
use App\Http\Controllers\BranchPerformanceController;
use App\Http\Controllers\BudgetController;
use App\Http\Controllers\CampaignController;
use App\Http\Controllers\CashAheadController;
use App\Http\Controllers\CenterController;
use App\Http\Controllers\ChargeController;
use App\Http\Controllers\ClickpesaWebhookController;
use App\Http\Controllers\ClientCareController;
use App\Http\Controllers\ClientCheckController;
use App\Http\Controllers\ClientController;
use App\Http\Controllers\ClientFeeController;
use App\Http\Controllers\ClientMoveController;
use App\Http\Controllers\ClientRefundController;
use App\Http\Controllers\CoBorrowerController;
use App\Http\Controllers\CollateralController;
use App\Http\Controllers\CollectionCaseController;
use App\Http\Controllers\ComplaintController;
use App\Http\Controllers\ComplianceController;
use App\Http\Controllers\ConnectionController;
use App\Http\Controllers\CouncilLoanController;
use App\Http\Controllers\CreditController;
use App\Http\Controllers\CreditLineController;
use App\Http\Controllers\CrmController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DecisionController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DividendController;
use App\Http\Controllers\DocumentController;
use App\Http\Controllers\DutyController;
use App\Http\Controllers\EstateController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExtraFormController;
use App\Http\Controllers\FamilyMemberController;
use App\Http\Controllers\FiuController;
use App\Http\Controllers\FixedDepositController;
use App\Http\Controllers\FormDraftController;
use App\Http\Controllers\FundingPartnerController;
use App\Http\Controllers\GenderEngagementController;
use App\Http\Controllers\GroupController;
use App\Http\Controllers\GuaranteeController;
use App\Http\Controllers\GuarantorController;
use App\Http\Controllers\Hr\AdvanceController;
use App\Http\Controllers\Hr\AppraisalController;
use App\Http\Controllers\Hr\AttendanceController;
use App\Http\Controllers\Hr\ClaimController as StaffClaimController;
use App\Http\Controllers\Hr\JobController;
use App\Http\Controllers\Hr\LeaveController;
use App\Http\Controllers\Hr\MyWorkController;
use App\Http\Controllers\Hr\PayController;
use App\Http\Controllers\Hr\RaiseController;
use App\Http\Controllers\Hr\SetupController;
use App\Http\Controllers\Hr\StaffController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\InstitutionController;
use App\Http\Controllers\Insurance\ClaimController;
use App\Http\Controllers\Insurance\ClaimRuleController;
use App\Http\Controllers\Insurance\CustomerController as InsuredController;
use App\Http\Controllers\Insurance\IntermediaryController;
use App\Http\Controllers\Insurance\LossReportController;
use App\Http\Controllers\Insurance\OverviewController;
use App\Http\Controllers\Insurance\PolicyController;
use App\Http\Controllers\Insurance\PremiumController;
use App\Http\Controllers\Insurance\ProductController as InsuranceProductController;
use App\Http\Controllers\Insurance\ReinsuranceController;
use App\Http\Controllers\Insurance\ReportController as InsuranceReportController;
use App\Http\Controllers\Insurance\SolvencyController;
use App\Http\Controllers\InsuranceController;
use App\Http\Controllers\InsuredPortalController;
use App\Http\Controllers\InterestEarnedController;
use App\Http\Controllers\InterestTaxController;
use App\Http\Controllers\LateLoanController;
use App\Http\Controllers\LeadController;
use App\Http\Controllers\LendingLimitController;
use App\Http\Controllers\LetterController;
use App\Http\Controllers\LoanCategoryController;
use App\Http\Controllers\LoanChangeController;
use App\Http\Controllers\LoanChequeController;
use App\Http\Controllers\LoanClassReportController;
use App\Http\Controllers\LoanController;
use App\Http\Controllers\LoanCoverController;
use App\Http\Controllers\LoanFundController;
use App\Http\Controllers\LoanGoodController;
use App\Http\Controllers\LoanPaperController;
use App\Http\Controllers\LoanPauseController;
use App\Http\Controllers\LoanProductController;
use App\Http\Controllers\LoanSalesController;
use App\Http\Controllers\LoanTransferController;
use App\Http\Controllers\LocationController;
use App\Http\Controllers\MailboxController;
use App\Http\Controllers\MailingController;
use App\Http\Controllers\MailToolController;
use App\Http\Controllers\MoneySendingController;
use App\Http\Controllers\NotificationLogController;
use App\Http\Controllers\OfficeCabinetController;
use App\Http\Controllers\OfficeFileController;
use App\Http\Controllers\OfficeLockController;
use App\Http\Controllers\OfficePaperController;
use App\Http\Controllers\OnlineMeetingController;
use App\Http\Controllers\OriginatorController;
use App\Http\Controllers\OwnReportController;
use App\Http\Controllers\PaymentFileController;
use App\Http\Controllers\PayrollController;
use App\Http\Controllers\PayrollExtraController;
use App\Http\Controllers\PayrollRateController;
use App\Http\Controllers\PayrollReportController;
use App\Http\Controllers\PayslipCheckController;
use App\Http\Controllers\PlatformSupportController;
use App\Http\Controllers\PortalController;
use App\Http\Controllers\PortalMeetingController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProvisionController;
use App\Http\Controllers\RecordController;
use App\Http\Controllers\RecoveryController;
use App\Http\Controllers\RecurringDepositController;
use App\Http\Controllers\ReportsController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SaasController;
use App\Http\Controllers\SavingsAccountController;
use App\Http\Controllers\SavingsPaperController;
use App\Http\Controllers\SavingsProductController;
use App\Http\Controllers\SearchController;
use App\Http\Controllers\SecurityController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\ShareController;
use App\Http\Controllers\SigningController;
use App\Http\Controllers\SiteController;
use App\Http\Controllers\SkipRequestController;
use App\Http\Controllers\StandingOrderController;
use App\Http\Controllers\SupplierBillController;
use App\Http\Controllers\SupportController;
use App\Http\Controllers\SurveyController;
use App\Http\Controllers\SystemLogController;
use App\Http\Controllers\TillController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VendorController;
use App\Http\Controllers\VicobaAwayController;
use App\Http\Controllers\VicobaCertificateController;
use App\Http\Controllers\VicobaControlController;
use App\Http\Controllers\VicobaController;
use App\Http\Controllers\VicobaDeskController;
use App\Http\Controllers\VicobaMoneyController;
use App\Http\Controllers\WorkingDayController;
use App\Http\Controllers\YearClosingController;
use App\Models\User;
use App\Services\StatutoryReturns;
use App\Services\WorkAccounts;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Authentication
|--------------------------------------------------------------------------
*/
Route::get('/', [SiteController::class, 'home'])->name('landing');
Route::get('/login', [LoginController::class, 'showLoginForm'])->name('login');
Route::post('/login', [LoginController::class, 'login'])->middleware('throttle:login')->name('login.post');
Route::get('/login/code', [LoginController::class, 'showCodeForm'])->name('login.code');
Route::post('/login/code', [LoginController::class, 'code'])->middleware('throttle:login-code')->name('login.code.post');
Route::get('/login/with/{provider}', [WorkAccountController::class, 'go'])->whereIn('provider', array_keys(WorkAccounts::PROVIDERS))->middleware('throttle:20,1')->name('login.with');
Route::get('/login/with/{provider}/back', [WorkAccountController::class, 'back'])->whereIn('provider', array_keys(WorkAccounts::PROVIDERS))->middleware('throttle:20,1')->name('login.with.back');
Route::get('/register', [RegisterController::class, 'showRegisterForm'])->name('register');
Route::post('/register', [RegisterController::class, 'register'])->middleware('throttle:register')->name('register.post');
// A certificate is checked by whoever holds the paper, so nobody signs in for it.
Route::get('/certificates/{code}', [VicobaCertificateController::class, 'check'])->where('code', '[A-Za-z0-9]{24}')->middleware('throttle:60,1')->name('certificates.check');

Route::get('/locations/{level}/{parent}', LocationController::class)->whereIn('level', ['district', 'ward', 'street'])->whereNumber('parent')->middleware('throttle:120,1')->name('locations');

// ============ Password reset ============
Route::get('/forgot-password', [ForgotPasswordController::class, 'showLinkRequestForm'])->name('password.request');
Route::post('/forgot-password', [ForgotPasswordController::class, 'sendResetLink'])->middleware('throttle:forgot')->name('password.email');
Route::get('/reset-password/{token}', [ForgotPasswordController::class, 'showResetForm'])->name('password.reset');
Route::post('/reset-password', [ForgotPasswordController::class, 'reset'])->middleware('throttle:reset')->name('password.store');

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
Route::view('/credits', 'legal.credits')->name('credits');

// ============ Pages for the clients of an institution ============
Route::middleware('client.pages:apply')->controller(ApplyController::class)->prefix('apply/{code}')->group(function () {
    Route::get('/', 'form')->name('apply');
    Route::post('/', 'send')->name('apply.send')->middleware('throttle:apply');
});
Route::controller(PortalController::class)->prefix('my/{code}')->name('portal.')->group(function () {
    Route::middleware('client.pages:portal')->group(function () {
        Route::get('/', 'form')->name('sign_in');
        Route::post('/code', 'sendCode')->name('code')->middleware('throttle:client-code');
        Route::post('/enter', 'enter')->name('enter')->middleware('throttle:client-code');
        Route::post('/leave', 'leave')->name('leave');
    });
    Route::middleware('client.pages:portal,client')->group(function () {
        Route::get('/home', 'home')->name('home');
        Route::get('/loans/{loan}', 'loan')->name('loan')->whereNumber('loan');
        Route::post('/loans/{loan}/skip', 'skip')->name('skip')->whereNumber('loan')->middleware('throttle:apply');
        Route::post('/loans/{loan}/pay', 'pay')->name('pay')->whereNumber('loan')->middleware('throttle:client-pay');
        Route::post('/loans/{loan}/offer', 'offer')->name('offer')->whereNumber('loan')->middleware('throttle:apply');
        Route::get('/groups/{place}', 'group')->name('group')->whereNumber('place');
        Route::post('/groups/{place}/loans/{loan}/pay', 'payGroupLoan')->name('group.pay')->whereNumber(['place', 'loan'])->middleware('throttle:client-pay');
        Route::controller(PortalMeetingController::class)->prefix('meetings/{meeting}')->whereNumber('meeting')->name('meeting')->group(function () {
            Route::get('/', 'show');
            Route::post('/enter', 'enter')->name('.enter');
            Route::post('/pulse', 'pulse')->name('.pulse')->withoutMiddleware('log.activity');
            Route::post('/leave', 'leave')->name('.leave')->withoutMiddleware('log.activity');
            Route::post('/answer', 'answer')->name('.answer');
            Route::put('/minutes', 'minutes')->name('.minutes');
            Route::post('/tasks', 'promise')->name('.promise');
        });
        Route::get('/statement', 'statement')->name('statement')->middleware('throttle:20,1');
        Route::post('/offers', 'offers')->name('offers');
        Route::get('/complain', 'complaints')->name('complain');
        Route::post('/complain', 'complain')->name('complain.send')->middleware('throttle:apply');
        Route::get('/ask', 'askForm')->name('ask');
        Route::post('/ask', 'ask')->name('ask.send')->middleware('throttle:apply');
    });
});
Route::controller(PortalController::class)->prefix('insured/{code}')->name('insured.')->middleware('client.pages:insured')->group(function () {
    Route::get('/', 'form')->name('sign_in');
    Route::post('/code', 'sendCode')->name('code')->middleware('throttle:client-code');
    Route::post('/enter', 'enter')->name('enter')->middleware('throttle:client-code');
    Route::post('/leave', 'leave')->name('leave');
});
Route::controller(InsuredPortalController::class)->prefix('insured/{code}')->name('insured.')->middleware('client.pages:insured,client')->group(function () {
    Route::get('/home', 'home')->name('home');
    Route::get('/policies/{policy}', 'policy')->name('policy')->whereNumber('policy');
    Route::get('/policies/{policy}/items/{item}/certificate', 'certificate')->name('certificate')->whereNumber(['policy', 'item'])->middleware('throttle:20,1');
    Route::get('/claims/{claim}', 'claim')->name('claim')->whereNumber('claim');
    Route::get('/claims/{claim}/letter', 'letter')->name('letter')->whereNumber('claim')->middleware('throttle:20,1');
    Route::get('/report', 'reportForm')->name('report');
    Route::post('/report', 'report')->name('report.send')->middleware('throttle:apply');
});
Route::get('/client-page/{code}/language/{language}', [PortalController::class, 'language'])->whereIn('language', ['en', 'sw'])->name('portal.language');

// ============ Clickpesa webhook (public; CSRF exempt) ============
Route::post('/clickpesa/webhook', [ClickpesaWebhookController::class, 'handle']);

// Whoever holds a letter of an institution can see here whether it is true.
// The same for a loan agreement, a payslip, a return or an approval that was signed here.
Route::get('/check/{code?}', [SigningController::class, 'check'])->where('code', '[A-Za-z0-9-]{16,24}')->name('signings.check')->middleware('throttle:20,1');
Route::get('/check-payslip/{code?}', PayslipCheckController::class)->where('code', '[0-9 -]{16,24}')->name('payslips.check')->middleware('throttle:20,1');
Route::get('/check-letter', [LetterController::class, 'check'])->name('letters.check')->middleware('throttle:20,1');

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
    Route::get('/clients/{client}/photo', [ClientController::class, 'photo'])->name('clients.photo');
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
    Route::get('/clients/guarantors/{guarantor}/photo', [GuarantorController::class, 'photo'])->name('clients.guarantors.photo');
    Route::put('/clients/guarantors/{guarantor}', [GuarantorController::class, 'update'])->name('clients.guarantors.update')->middleware('can:clients.manage');
    Route::delete('/clients/guarantors/{guarantor}', [GuarantorController::class, 'destroy'])->name('clients.guarantors.destroy')->middleware('can:clients.manage');

    Route::post('/clients', [ClientController::class, 'store'])->name('clients.store')->middleware('can:clients.manage');
    Route::controller(ClientMoveController::class)->prefix('clients/moves')->name('clients.moves')->middleware('can:clients.move')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store')->name('.store');
        Route::post('/loans', 'reassign')->name('.loans')->middleware('can:loans.reassign');
        Route::post('/{move}/accept', 'accept')->name('.accept')->whereNumber('move');
        Route::post('/{move}/refuse', 'refuse')->name('.refuse')->whereNumber('move');
    });
    Route::get('/clients/checks', [ClientCheckController::class, 'index'])->name('clients.checks')->middleware('can:clients.manage');
    Route::post('/clients/{client}/checks', [ClientCheckController::class, 'store'])->name('clients.checks.store')->middleware('can:clients.manage');
    Route::post('/clients/{client}/identity', [ClientCheckController::class, 'look'])->name('clients.identity.look')->middleware(['can:clients.manage', 'throttle:10,1']);
    Route::post('/clients/{client}/bureau', [ClientCheckController::class, 'report'])->name('clients.bureau.store')->middleware('can:credit.manage');
    Route::post('/clients/{client}/bureau/fetch', [ClientCheckController::class, 'fetch'])->name('clients.bureau.fetch')->middleware(['can:credit.manage', 'throttle:10,1']);
    Route::controller(DecisionController::class)->prefix('loans/decisions')->name('loans.decisions')->middleware('can:decisions.manage')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store')->name('.store');
        Route::post('/settings', 'settings')->name('.settings');
        Route::post('/bureau', 'bureau')->name('.bureau');
        Route::post('/register', 'register')->name('.register');
        Route::put('/{rule}', 'update')->name('.update');
        Route::delete('/{rule}', 'destroy')->name('.destroy');
    });
    Route::get('/clients/{client}/statement', [ClientController::class, 'statement'])->name('clients.statement');
    Route::post('/clients/{client}/statement', [ClientController::class, 'emailStatement'])->name('clients.statement.email')->middleware('can:clients.manage');
    Route::post('/clients/{client}/messages', [CampaignController::class, 'optOut'])->name('clients.messages')->middleware('can:clients.manage');
    Route::post('/clients/{client}/offers', [CampaignController::class, 'offers'])->name('clients.offers')->middleware('can:clients.manage');
    Route::controller(SurveyController::class)->prefix('surveys')->name('surveys.')->group(function () {
        Route::middleware('can:clients.manage')->group(function () {
            Route::get('/{survey}/ask/{client}', 'ask')->name('ask')->whereNumber('survey');
            Route::post('/{survey}/ask/{client}', 'answer')->name('answer')->whereNumber('survey');
        });
        Route::middleware('can:surveys.manage')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/new', 'create')->name('create');
            Route::post('/', 'store')->name('store');
            Route::get('/{survey}', 'show')->name('show');
            Route::get('/{survey}/edit', 'edit')->name('edit');
            Route::put('/{survey}', 'update')->name('update');
            Route::delete('/{survey}', 'destroy')->name('destroy');
        });
    });
    Route::middleware('can:messages.manage')->group(function () {
        Route::controller(MailboxController::class)->prefix('campaigns/mailings')->name('campaigns.mailings')->group(function () {
            Route::get('/', 'index');
            Route::get('/people', 'people')->name('.people');
            Route::get('/messages/{message}', 'show')->name('.message');
            Route::post('/messages/{message}/star', 'star')->name('.star');
            Route::get('/messages/{message}/body', 'body')->name('.body');
            Route::get('/messages/{message}/answer', 'answer')->name('.answer');
            Route::post('/mark', 'mark')->name('.mark');
            Route::post('/drafts/{draft}/hold', 'hold')->name('.hold');
            Route::post('/compose', 'send')->name('.compose')->middleware('throttle:30,1');
            Route::post('/drafts', 'draft')->name('.draft');
            Route::delete('/drafts/{draft}', 'discard')->name('.discard');
        });
        Route::controller(MailToolController::class)->prefix('campaigns/mailings')->name('campaigns.mailings')->group(function () {
            Route::post('/files', 'upload')->name('.upload')->middleware('throttle:60,1');
            Route::get('/files/{file}', 'file')->whereNumber('file')->name('.file');
            Route::get('/papers', 'papers')->name('.papers');
            Route::post('/papers', 'takePaper')->name('.papers.take');
            Route::post('/meeting', 'meeting')->name('.meeting');
            Route::post('/signature', 'signature')->name('.signature');
            Route::post('/labels', 'label')->name('.labels');
            Route::delete('/labels/{label}', 'dropLabel')->name('.labels.drop');
            Route::post('/fetch', 'fetch')->name('.fetch')->middleware('throttle:10,1');
            Route::get('/counts', 'counts')->name('.counts');
        });
        Route::controller(MailingController::class)->prefix('campaigns/mailings')->name('campaigns.mailings')->group(function () {
            Route::post('/', 'store')->name('.store');
            Route::put('/{mailing}', 'update')->name('.update');
            Route::delete('/{mailing}', 'destroy')->name('.destroy');
            Route::post('/{mailing}/send', 'send')->name('.send');
        });
        Route::controller(CampaignController::class)->prefix('campaigns')->name('campaigns.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/new', 'create')->name('create');
            Route::get('/reach', 'reach')->name('reach');
            Route::post('/', 'store')->name('store');
            Route::get('/{campaign}', 'show')->name('show');
            Route::get('/{campaign}/edit', 'edit')->name('edit');
            Route::put('/{campaign}', 'update')->name('update');
            Route::delete('/{campaign}', 'destroy')->name('destroy');
            Route::post('/{campaign}/start', 'start')->name('start');
            Route::post('/{campaign}/pause', 'pause')->name('pause');
            Route::post('/{campaign}/copy', 'copy')->name('copy');
        });
    });
    Route::controller(ExtraFormController::class)->prefix('fields')->name('fields.')->group(function () {
        Route::post('/{form}/fill/{record}', 'fill')->name('fill')->whereNumber(['form', 'record']);
        Route::delete('/rows/{row}', 'destroyRow')->name('rows.destroy');
        Route::middleware('can:settings.manage')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::post('/client', 'clientFields')->name('client');
            Route::put('/{form}', 'update')->name('update')->whereNumber('form');
            Route::delete('/{form}', 'destroy')->name('destroy')->whereNumber('form');
        });
    });
    Route::get('/clients/{client}', [ClientController::class, 'show'])->name('clients.show');
    Route::get('/clients/{client}/edit', [ClientController::class, 'edit'])->name('clients.edit')->middleware('can:clients.manage');
    Route::controller(FamilyMemberController::class)->name('clients.family.')->middleware('can:clients.manage')->group(function () {
        Route::post('/clients/{client}/family', 'store')->name('store');
        Route::put('/clients/family/{member}', 'update')->name('update');
        Route::delete('/clients/family/{member}', 'destroy')->name('destroy');
    });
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
    Route::get('/loans/overview', [DashboardController::class, 'lending'])->name('loans.overview');
    Route::get('/loans', [LoanController::class, 'index'])->name('loans.index');
    Route::get('/loans/applications', [LoanController::class, 'applications'])->name('loans.applications');
    Route::get('/loans/create', [LoanController::class, 'create'])->name('loans.create')->middleware('can:loans.apply');
    Route::controller(CollectionCaseController::class)->group(function () {
        Route::middleware('can:loans.follow_up')->prefix('loans/cases/{case}')->name('loans.cases.')->whereNumber('case')->group(function () {
            Route::get('/', 'show')->name('show');
            Route::post('/assign', 'assign')->name('assign');
            Route::post('/hardship', 'hardship')->name('hardship');
            Route::post('/close', 'close')->name('close');
        });
        Route::middleware('can:loans.dunning')->prefix('loans/reminders')->name('loans.dunning')->group(function () {
            Route::get('/', 'rules');
            Route::post('/', 'storeRule')->name('.store');
            Route::put('/{rule}', 'updateRule')->name('.update');
            Route::delete('/{rule}', 'destroyRule')->name('.destroy');
        });
    });
    Route::controller(BaseRateController::class)->middleware('can:loans.products')->group(function () {
        Route::get('/loans/base-rates', 'index')->name('loans.base_rates');
        Route::post('/loans/base-rates', 'store')->name('loans.base_rates.store');
        Route::post('/loans/base-rates/{rate}', 'change')->name('loans.base_rates.change');
        Route::delete('/loans/base-rates/{rate}/{value}', 'forget')->name('loans.base_rates.forget');
    });
    Route::get('/loans/products', [LoanProductController::class, 'index'])->name('loans.products');
    Route::get('/loans/products/create', [LoanProductController::class, 'create'])->name('loans.products.create')->middleware('can:loans.products');
    Route::post('/loans/products', [LoanProductController::class, 'store'])->name('loans.products.store')->middleware('can:loans.products');
    Route::get('/loans/products/{product}', [LoanProductController::class, 'show'])->name('loans.products.show');
    Route::get('/loans/products/{product}/edit', [LoanProductController::class, 'edit'])->name('loans.products.edit')->middleware('can:loans.products');
    Route::put('/loans/products/{product}', [LoanProductController::class, 'update'])->name('loans.products.update')->middleware('can:loans.products');
    Route::delete('/loans/products/{product}', [LoanProductController::class, 'destroy'])->name('loans.products.destroy')->middleware('can:loans.products');
    Route::get('/loans/money-sent', [MoneySendingController::class, 'index'])->name('loans.money_sent');
    Route::post('/loans/money-sent/{sending}', [MoneySendingController::class, 'settle'])->name('loans.money_sent.settle')->middleware('can:loans.follow_up');
    Route::get('/loans/repayments', [LoanController::class, 'repayments'])->name('loans.repayments');
    Route::post('/loans/repayments/{repayment}/reverse', [LoanController::class, 'reverseRepayment'])->name('loans.repayments.reverse')->middleware(['can:loans.reverse', 'second']);
    Route::get('/loans/agreements', [LoanPaperController::class, 'agreements'])->name('loans.agreements');
    Route::get('/loans/{loan}/guarantors/{guarantor}/statement', [LoanPaperController::class, 'statement'])->name('loans.guarantor_statement');
    Route::get('/loans/collaterals', [CollateralController::class, 'index'])->name('loans.collaterals');
    Route::get('/loans/securities', [SecurityController::class, 'index'])->name('loans.securities');
    Route::get('/loans/securities/{security}', [SecurityController::class, 'show'])->name('loans.securities.show');
    Route::post('/loans/securities', [SecurityController::class, 'store'])->name('loans.securities.store')->middleware('can:securities.manage');
    Route::post('/loans/securities/prices', [SecurityController::class, 'prices'])->name('loans.securities.prices')->middleware('can:securities.manage');
    Route::put('/loans/securities/{security}', [SecurityController::class, 'update'])->name('loans.securities.update')->middleware('can:securities.manage');
    Route::post('/loans/{loan}/securities', [CollateralController::class, 'pledge'])->name('loans.securities.pledge')->middleware('can:loans.apply');
    Route::get('/loans/credit-lines', [CreditLineController::class, 'index'])->name('loans.credit_lines');
    Route::post('/loans/credit-lines', [CreditLineController::class, 'store'])->name('loans.credit_lines.store')->middleware('can:loans.apply');
    Route::get('/loans/credit-lines/{line}', [CreditLineController::class, 'show'])->name('loans.credit_lines.show');
    Route::post('/loans/credit-lines/{line}/decide', [CreditLineController::class, 'decide'])->name('loans.credit_lines.decide')->middleware('can:loans.approve');
    Route::post('/loans/credit-lines/{line}/limit', [CreditLineController::class, 'change'])->name('loans.credit_lines.change')->middleware(['can:loans.approve', 'second']);
    Route::post('/loans/credit-lines/{line}/close', [CreditLineController::class, 'close'])->name('loans.credit_lines.close')->middleware('can:loans.approve');
    Route::post('/loans/credit-lines/{line}/draw', [CreditLineController::class, 'draw'])->name('loans.credit_lines.draw')->middleware('can:loans.apply');
    Route::controller(PaymentFileController::class)->prefix('loans/payment-files')->name('loans.payment_files')->middleware('can:loans.repay')->group(function () {
        Route::get('/', 'index');
        Route::get('/template', 'template')->name('.template');
        Route::post('/', 'store')->name('.store')->middleware('second');
        Route::get('/{file}', 'show')->name('.show')->whereNumber('file');
    });
    Route::controller(SkipRequestController::class)->group(function () {
        Route::post('/loans/{loan}/skips', 'store')->name('loans.skips.store')->middleware('can:loans.follow_up');
        Route::post('/loans/skips/{skip}/decide', 'decide')->name('loans.skips.decide')->middleware('can:loans.restructure');
    });
    Route::controller(LetterController::class)->prefix('letters')->name('letters.')->group(function () {
        Route::middleware('can:messages.manage')->group(function () {
            Route::get('/templates', 'templates')->name('templates');
            Route::post('/templates', 'storeTemplate')->name('templates.store');
            Route::get('/templates/new', 'newTemplate')->name('templates.create');
            Route::post('/templates/examples', 'examples')->name('examples');
            Route::get('/templates/{template}/edit', 'editTemplate')->name('templates.edit');
            Route::put('/templates/{template}', 'updateTemplate')->name('templates.update');
        });
        Route::middleware('can:settings.manage')->group(function () {
            Route::get('/letterhead', 'letterhead')->name('letterhead');
            Route::post('/letterhead', 'saveLetterhead')->name('letterhead.save');
        });
        Route::middleware('can:letters.write')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::get('/new', 'create')->name('create');
            Route::get('/people', 'people')->name('people');
            Route::post('/', 'store')->name('store');
            Route::get('/{letter}/edit', 'edit')->name('edit')->whereNumber('letter');
            Route::put('/{letter}', 'update')->name('update')->whereNumber('letter');
            Route::delete('/{letter}', 'destroy')->name('destroy')->whereNumber('letter');
            Route::post('/{letter}/email', 'email')->name('email')->middleware('throttle:20,1');
        });
        Route::middleware('can:letters.sign')->group(function () {
            Route::post('/signature', 'signature')->name('signature')->middleware('throttle:20,1');
            Route::post('/{letter}/sign', 'sign')->name('sign');
            Route::post('/{letter}/back', 'giveBack')->name('back');
            Route::post('/{letter}/cancel', 'cancel')->name('cancel');
        });
        Route::get('/{letter}/open', 'open')->name('open')->whereNumber('letter');
        Route::get('/{letter}', 'show')->name('show')->whereNumber('letter');
    });
    Route::controller(ClientFeeController::class)->prefix('clients')->name('clients.fees.')->group(function () {
        Route::post('/{client}/fees', 'store')->name('store')->middleware('till');
        Route::post('/fees/{fee}/pay', 'pay')->name('pay')->middleware(['can:loans.repay', 'till']);
        Route::post('/fees/{fee}/waive', 'waive')->name('waive')->middleware('can:loans.writeoff');
    });
    Route::controller(LoanCategoryController::class)->prefix('loans/categories')->name('loans.categories')->middleware('can:loans.products')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store')->name('.store');
        Route::put('/{category}', 'update')->name('.update');
    });
    Route::controller(VendorController::class)->prefix('loans/vendors')->name('loans.vendors')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store')->name('.store')->middleware('can:vendors.manage');
        Route::get('/{vendor}', 'show')->name('.show');
        Route::put('/{vendor}', 'update')->name('.update')->middleware(['can:vendors.manage', 'second']);
    });
    Route::controller(LoanGoodController::class)->prefix('loans')->name('loans.goods.')->group(function () {
        Route::post('/{loan}/goods/delivered', 'deliver')->name('deliver')->middleware('can:loans.follow_up');
        Route::get('/{loan}/goods/note', 'note')->name('note');
        Route::post('/goods/{good}/back', 'back')->name('back')->middleware('can:loans.reverse');
        Route::post('/goods/{good}/hold', 'hold')->name('hold')->middleware('can:loans.apply');
    });
    Route::controller(OriginatorController::class)->prefix('loans/originators')->name('loans.originators')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store')->name('.store')->middleware('can:originators.manage');
        Route::post('/payments/{payment}/reverse', 'reverse')->name('.reverse')->middleware(['can:originators.pay', 'second']);
        Route::get('/{originator}', 'show')->name('.show');
        Route::put('/{originator}', 'update')->name('.update')->middleware('can:originators.manage');
        Route::post('/{originator}/pay', 'pay')->name('.pay')->middleware(['can:originators.pay', 'till', 'second']);
    });
    // ============ Video meetings of the staff — App: Online Meetings ============
    Route::controller(OnlineMeetingController::class)->prefix('online-meetings')->middleware(['can:meetings.use', 'app:meetings'])->name('meet.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/records', 'records')->name('records');
        Route::post('/records', 'keep')->name('records.store');
        Route::get('/records/paper', 'register')->name('records.paper');
        Route::get('/follow-ups', 'tasks')->name('tasks');
        Route::put('/follow-ups/{task}', 'finish')->name('tasks.done');
        Route::get('/{meeting}', 'show')->name('show');
        Route::put('/{meeting}', 'update')->name('update');
        Route::get('/{meeting}/room', 'room')->name('room');
        Route::get('/{meeting}/news', 'news')->name('news')->withoutMiddleware('log.activity');
        Route::post('/{meeting}/enter', 'enter')->name('enter');
        Route::post('/{meeting}/pulse', 'pulse')->name('pulse')->withoutMiddleware('log.activity');
        Route::post('/{meeting}/leave', 'leave')->name('leave')->withoutMiddleware('log.activity');
        Route::post('/{meeting}/start', 'start')->name('start');
        Route::post('/{meeting}/end', 'end')->name('end');
        Route::post('/{meeting}/cancel', 'cancel')->name('cancel');
        Route::post('/{meeting}/answer', 'answer')->name('answer');
        Route::post('/{meeting}/people', 'ask')->name('people');
        Route::delete('/{meeting}/people/{person}', 'leaveOut')->name('people.destroy');
        Route::put('/{meeting}/minutes', 'minutes')->name('minutes');
        Route::delete('/{meeting}', 'destroy')->name('destroy');
        Route::post('/{meeting}/tasks', 'promise')->name('promise');
        Route::put('/{meeting}/writer/{person}', 'writer')->name('writer');
        Route::put('/{meeting}/present/{person}', 'present')->name('present');
        Route::post('/{meeting}/tell', 'tell')->name('tell');
        Route::get('/{meeting}/paper', 'paper')->name('paper');
        Route::post('/{meeting}/papers', 'papers')->name('papers');
    });
    // ============ The cabinets of the office — App: Office Files ============
    Route::prefix('office-files')->middleware(['can:files.use', 'app:files'])->name('files.')->group(function () {
        Route::controller(OfficeCabinetController::class)->group(function () {
            Route::middleware('can:files.manage')->group(function () {
                Route::post('/cabinets', 'store')->name('cabinets.store');
                Route::put('/cabinets/{cabinet}', 'update')->name('cabinets.update');
                Route::delete('/cabinets/{cabinet}', 'destroy')->name('cabinets.destroy');
                Route::put('/folders/{folder}', 'updateFolder')->name('folders.update');
                Route::delete('/folders/{folder}', 'destroyFolder')->name('folders.destroy');
            });
            Route::post('/cabinets/{cabinet}/folders', 'storeFolder')->name('folders.store');
        });
        // Papers that are written here, and requests between departments.
        Route::controller(OfficePaperController::class)->group(function () {
            Route::get('/written', 'index')->name('written');
            Route::get('/requests', 'requests')->name('requests');
            Route::prefix('written')->name('written.')->group(function () {
                Route::post('/', 'store')->name('store');
                Route::post('/open', 'open')->name('open');
                Route::get('/{paper}', 'show')->name('show');
                Route::get('/{paper}/write', 'edit')->name('edit');
                Route::put('/{paper}', 'update')->name('update');
                Route::put('/{paper}/about', 'about')->name('about');
                Route::get('/{paper}/way', 'way')->name('way');
                Route::get('/{paper}/pdf', 'pdf')->name('pdf');
                Route::get('/{paper}/word', 'word')->name('word');
                Route::post('/{paper}/pictures', 'storePicture')->name('pictures');
                Route::get('/{paper}/pictures/{document}', 'picture')->name('picture');
                Route::get('/{paper}/ink', 'ink')->name('ink');
                Route::post('/{paper}/attachments', 'attach')->name('attach');
                Route::delete('/{paper}/attachments/{document}', 'detach')->name('detach');
                Route::post('/{paper}/send', 'send')->name('send');
                Route::post('/{paper}/decide', 'decide')->name('decide');
                Route::post('/{paper}/pass-on', 'passOn')->name('pass');
                Route::post('/{paper}/take-back', 'withdraw')->name('withdraw');
                Route::post('/{paper}/done', 'finish')->name('finish');
                Route::post('/{paper}/copy', 'copy')->name('copy');
                Route::post('/{paper}/cabinet', 'keep')->name('keep');
                Route::delete('/{paper}', 'destroy')->name('destroy');
                Route::get('/{paper}/versions', 'versions')->name('versions');
                Route::get('/{paper}/versions/{version}', 'version')->name('version');
                Route::post('/{paper}/versions/{version}', 'restore')->name('restore');
            });
        });
        Route::controller(DepartmentController::class)->middleware('can:files.manage')->prefix('departments')->name('departments')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store')->name('.store');
            Route::put('/{department}', 'update')->name('.update');
            Route::delete('/{department}', 'destroy')->name('.destroy');
        });
        Route::controller(OfficeLockController::class)->prefix('locks')->name('locks.')->group(function () {
            Route::post('/close', 'closeAll')->name('close');
            Route::post('/{kind}/{id}/open', 'open')->whereIn('kind', ['cabinet', 'file', 'paper'])->whereNumber('id')->name('open');
            Route::post('/{kind}/{id}', 'set')->whereIn('kind', ['cabinet', 'file', 'paper'])->whereNumber('id')->name('set');
            Route::delete('/{kind}/{id}', 'remove')->whereIn('kind', ['cabinet', 'file', 'paper'])->whereNumber('id')->name('remove');
        });
        Route::controller(OfficeFileController::class)->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/all', 'all')->name('all');
            Route::get('/contracts', 'contracts')->name('contracts');
            Route::get('/letters', 'letters')->name('letters');
            Route::get('/other-apps', 'elsewhere')->name('elsewhere');
            Route::get('/taken-out', 'out')->name('out');
            Route::get('/register', 'register')->name('register');
            Route::get('/cabinets/{cabinet}', 'cabinet')->name('cabinet');
            Route::post('/taken-out/{loan}/back', 'giveBack')->name('back');
            Route::middleware('can:files.manage')->group(function () {
                Route::get('/bin', 'bin')->name('bin');
                Route::post('/bin/{file}/restore', 'restore')->whereNumber('file')->name('restore');
                Route::delete('/bin/{file}', 'purge')->whereNumber('file')->name('purge');
            });
            Route::get('/{file}', 'show')->name('show');
            Route::put('/{file}', 'update')->name('update');
            Route::get('/{file}/label', 'label')->name('label');
            Route::post('/{file}/papers', 'papers')->name('papers');
            Route::post('/{file}/answer', 'answer')->name('answer');
            Route::post('/{file}/renew', 'renew')->name('renew');
            Route::post('/{file}/end', 'close')->name('close');
            Route::post('/{file}/take', 'take')->name('take');
            Route::post('/{file}/remove', 'destroy')->name('destroy');
        });
    });
    Route::controller(CrmController::class)->middleware('can:crm.use')->name('crm.')->group(function () {
        Route::get('/crm', 'index')->name('index');
        Route::get('/crm/board', 'board')->name('board');
        Route::post('/crm/board/{lead}', 'move')->name('move');
        Route::post('/crm/stages', 'stages')->name('stages')->middleware('can:crm.manage');
        Route::get('/crm/tasks', 'tasks')->name('tasks');
        Route::post('/crm/tasks', 'storeTask')->name('tasks.store');
        Route::post('/crm/tasks/{task}/done', 'finishTask')->name('tasks.done');
        Route::delete('/crm/tasks/{task}', 'destroyTask')->name('tasks.destroy');
        Route::get('/crm/targets', 'targets')->name('targets');
        Route::controller(ClientCareController::class)->group(function () {
            Route::get('/crm/next-loans', 'next')->name('next');
            Route::get('/crm/referrals', 'referrals')->name('referrals');
            Route::post('/crm/referrals/{client}/pay', 'pay')->name('referrals.pay')->middleware(['can:loans.repay', 'second', 'till']);
            Route::post('/crm/rewards/{reward}/reverse', 'reverse')->name('referrals.reverse')->middleware(['can:loans.reverse', 'second']);
            Route::get('/crm/leavers', 'leavers')->name('leavers');
            Route::post('/crm/care', 'rules')->name('care')->middleware('can:crm.manage');
            Route::post('/clients/{client}/left', 'left')->name('left')->middleware('can:clients.manage');
            Route::delete('/clients/{client}/left', 'back')->name('back')->middleware('can:clients.manage');
        });
        Route::post('/crm/targets', 'saveTargets')->name('targets.save')->middleware('can:crm.manage');
        Route::get('/clients/{client}/story', 'timeline')->name('timeline');
        Route::post('/clients/{client}/story', 'storeContact')->name('contacts.store');
    });
    Route::controller(LeadController::class)->prefix('leads')->name('leads.')->middleware('can:clients.manage')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::get('/{lead}', 'show')->name('show');
        Route::put('/{lead}', 'update')->name('update');
        Route::post('/{lead}/notes', 'note')->name('note');
        Route::post('/{lead}/client', 'link')->name('link');
        Route::post('/{lead}/lost', 'lose')->name('lose');
        Route::post('/{lead}/reopen', 'reopen')->name('reopen');
    });
    Route::post('/loans/{loan}/co-borrowers', [CoBorrowerController::class, 'store'])->name('loans.co_borrowers.store')->middleware('can:loans.apply');
    Route::delete('/loans/{loan}/co-borrowers/{client}', [CoBorrowerController::class, 'destroy'])->name('loans.co_borrowers.destroy')->middleware('can:loans.apply');
    Route::post('/loans/{loan}/sales', [LoanSalesController::class, 'store'])->name('loans.sales.store')->middleware('can:loans.follow_up');
    Route::delete('/loans/sales/{sale}', [LoanSalesController::class, 'destroy'])->name('loans.sales.destroy')->middleware('can:loans.follow_up');
    Route::post('/loans/{loan}/collaterals', [CollateralController::class, 'store'])->name('loans.collaterals.store')->middleware('can:loans.apply');
    Route::post('/loans/collaterals/{collateral}/release', [CollateralController::class, 'release'])->name('loans.collaterals.release')->middleware('can:loans.approve');
    Route::post('/loans/collaterals/{collateral}/value', [CollateralController::class, 'revalue'])->name('loans.collaterals.revalue')->middleware('can:loans.approve');
    Route::post('/loans/{loan}/collaterals/share', [CollateralController::class, 'share'])->name('loans.collaterals.share')->middleware('can:loans.apply');
    Route::post('/loans/{loan}/collaterals/{collateral}/sell', [CollateralController::class, 'sell'])->name('loans.collaterals.sell')->middleware(['can:loans.writeoff', 'second']);
    Route::post('/loans/collateral-sales/{sale}/reverse', [CollateralController::class, 'undoSale'])->name('loans.collateral_sales.reverse')->middleware(['can:loans.reverse', 'second']);
    Route::get('/loans/limits', [LendingLimitController::class, 'index'])->name('loans.limits')->middleware('can:settings.manage');
    Route::post('/loans/limits', [LendingLimitController::class, 'update'])->name('loans.limits.update')->middleware('can:settings.manage');
    Route::post('/loans/{loan}/guarantees', [GuaranteeController::class, 'store'])->name('loans.guarantees.store')->middleware('can:loans.apply');
    Route::post('/loans/guarantees/{guarantee}/release', [GuaranteeController::class, 'release'])->name('loans.guarantees.release')->middleware('can:loans.approve');
    Route::post('/loans/guarantees/{guarantee}/take', [GuaranteeController::class, 'take'])->name('loans.guarantees.take')->middleware(['can:loans.writeoff', 'second']);
    Route::get('/loans/refunds', [ClientRefundController::class, 'index'])->name('loans.refunds')->middleware('can:loans.repay');
    Route::post('/loans/{loan}/refunds', [ClientRefundController::class, 'store'])->name('loans.refunds.store')->middleware(['can:loans.repay', 'second', 'till']);
    Route::post('/loans/{loan}/insurance', LoanCoverController::class)->name('loans.cover')->middleware('can:loans.apply');
    Route::post('/loans/refunds/{refund}/reverse', [ClientRefundController::class, 'reverse'])->name('loans.refunds.reverse')->middleware(['can:loans.reverse', 'second']);
    Route::controller(LoanChangeController::class)->group(function () {
        Route::post('/loans/{loan}/waive', 'waive')->name('loans.waive')->middleware(['can:loans.writeoff', 'second']);
        Route::post('/loans/{loan}/respread', 'respread')->name('loans.respread')->middleware(['can:loans.restructure', 'second']);
        Route::post('/loans/{loan}/correct', 'correct')->name('loans.correct')->middleware(['can:loans.reverse', 'second']);
        Route::post('/loans/repayments/{repayment}/chargeback', 'chargeback')->name('loans.chargeback')->middleware(['can:loans.reverse', 'second']);
        Route::post('/loans/adjustments/{adjustment}/cancel', 'cancel')->name('loans.adjustments.cancel')->middleware(['can:loans.reverse', 'second']);
        Route::post('/loans/{loan}/freeze', 'freeze')->name('loans.freeze')->middleware('can:loans.restructure');
        Route::post('/loans/{loan}/unfreeze', 'unfreeze')->name('loans.unfreeze')->middleware('can:loans.restructure');
        Route::post('/loans/{loan}/undo-payout', 'undoPayout')->name('loans.undo_payout')->middleware(['can:loans.reverse', 'second']);
        Route::post('/loans/{loan}/undo-write-off', 'undoWriteOff')->name('loans.undo_write_off')->middleware(['can:loans.writeoff', 'second']);
        Route::post('/loans/{loan}/deposit', 'useDeposit')->name('loans.deposit.use')->middleware('can:loans.repay');
        Route::post('/loans/{loan}/parts', 'plan')->name('loans.parts')->middleware('can:loans.approve');
        Route::post('/loans/parts/{payout}/pay', 'payPart')->name('loans.parts.pay')->middleware(['can:loans.disburse', 'till']);
    });
    Route::controller(LoanChequeController::class)->middleware('can:loans.repay')->group(function () {
        Route::get('/loans/cheques', 'index')->name('loans.cheques');
        Route::post('/loans/{loan}/cheques', 'store')->name('loans.cheques.store');
        Route::post('/loans/cheques/{cheque}', 'update')->name('loans.cheques.update');
    });
    Route::controller(WorkingDayController::class)->middleware('can:settings.manage')->group(function () {
        Route::get('/working-days', 'index')->name('working_days');
        Route::post('/working-days', 'update')->name('working_days.update');
        Route::post('/working-days/holidays', 'store')->name('working_days.holidays.store');
        Route::delete('/working-days/holidays/{holiday}', 'destroy')->name('working_days.holidays.destroy');
    });
    Route::get('/loans/schedule-preview', [LoanController::class, 'schedulePreview'])->name('loans.schedule-preview')->middleware('can:loans.apply');
    Route::get('/loans/active', [LoanController::class, 'active'])->name('loans.active');
    Route::get('/loans/pending', [LoanController::class, 'pending'])->name('loans.pending');
    Route::get('/loans/written-off', [RecoveryController::class, 'index'])->name('loans.written_off');
    Route::post('/loans/recoveries/{recovery}/reverse', [RecoveryController::class, 'reverse'])->name('loans.recoveries.reverse')->middleware(['can:loans.reverse', 'second']);
    Route::controller(LoanPauseController::class)->middleware('can:loans.restructure')->group(function () {
        Route::get('/loans/pauses', 'index')->name('loans.pauses');
        Route::post('/loans/pauses', 'storeMany')->name('loans.pauses.store')->middleware('second');
        Route::post('/loans/pauses/{pause}/cancel', 'cancel')->name('loans.pauses.cancel');
        Route::post('/loans/{loan}/pause', 'store')->name('loans.pause.store')->middleware('second');
    });
    Route::get('/loans/completed', [LoanController::class, 'completed'])->name('loans.completed');
    Route::get('/loans/borrowers', [LoanController::class, 'borrowers'])->name('loans.borrowers')->middleware('can:loans.apply');
    Route::get('/loans/repayments/{repayment}/receipt', [LoanController::class, 'receipt'])->name('loans.repayments.receipt');
    Route::get('/loans/disbursements', [LoanController::class, 'disbursements'])->name('loans.disbursements');
    Route::get('/loans/late', [LateLoanController::class, 'index'])->name('loans.late')->middleware('can:loans.follow_up');
    Route::post('/loans/{loan}/follow-ups', [LateLoanController::class, 'store'])->name('loans.follow_ups.store')->middleware('can:loans.follow_up');
    // The controller asks for `loans.repay` or `savings.transact`, depending on what is charged.
    Route::post('/charges/apply', [ChargeController::class, 'apply'])->name('charges.apply');
    Route::get('/loans/calculator', [LoanController::class, 'calculator'])->name('loans.calculator');

    Route::post('/loans', [LoanController::class, 'store'])->name('loans.store')->middleware('can:loans.apply');
    Route::get('/loans/{loan}', [LoanController::class, 'show'])->name('loans.show');
    Route::get('/loans/{loan}/agreement', [LoanController::class, 'agreement'])->name('loans.agreement');
    Route::get('/loans/{loan}/schedule', [LoanController::class, 'schedule'])->name('loans.schedule');
    Route::get('/loans/{loan}/decisions/{decision}', [LoanController::class, 'decision'])->name('loans.decision');
    Route::get('/loans/{loan}/decisions/{decision}/pdf', [LoanController::class, 'decisionPaper'])->name('loans.decision.pdf');
    Route::get('/loans/{loan}/edit', [LoanController::class, 'edit'])->name('loans.edit')->middleware('can:loans.apply');
    Route::put('/loans/{loan}', [LoanController::class, 'update'])->name('loans.update')->middleware('can:loans.apply');
    Route::post('/loans/{loan}/approve', [LoanController::class, 'approve'])->name('loans.approve')->middleware('can:loans.approve,loan');
    Route::get('/loans/{loan}/refusal', [LoanController::class, 'refusalLetter'])->name('loans.refusal')->middleware('can:loans.apply,loan');
    Route::post('/loans/{loan}/refusal', [LoanController::class, 'refusalTold'])->name('loans.refusal.told')->middleware('can:loans.apply,loan');
    Route::post('/loans/{loan}/reject', [LoanController::class, 'reject'])->name('loans.reject')->middleware('can:loans.approve,loan');
    Route::post('/loans/{loan}/look-at-account', [LoanController::class, 'lookAtAccount'])->name('loans.look_at_account')->middleware(['can:loans.disburse', 'throttle:20,1']);
    Route::post('/loans/{loan}/gateway/{payout}/ask', [LoanController::class, 'askGateway'])->name('loans.gateway.ask')->middleware(['can:loans.follow_up', 'throttle:20,1']);
    Route::post('/loans/{loan}/disburse', [LoanController::class, 'disburse'])->name('loans.disburse')->middleware(['can:loans.disburse', 'till']);
    Route::post('/loans/{loan}/repay', [LoanController::class, 'repay'])->name('loans.repay')->middleware(['can:loans.repay', 'till']);
    Route::get('/loans/{loan}/restructures', [LoanController::class, 'restructures'])->name('loans.restructures')->middleware('can:loans.restructure');
    Route::post('/loans/{loan}/restructures', [LoanController::class, 'storeRestructure'])->name('loans.restructure.store')->middleware(['can:loans.restructure', 'second']);
    Route::post('/loans/{loan}/write-off', [LoanController::class, 'writeOff'])->name('loans.writeoff')->middleware(['can:loans.writeoff', 'second']);
    Route::delete('/loans/{loan}', [LoanController::class, 'destroy'])->name('loans.destroy')->middleware('can:loans.apply');

    // ============ Akiba (Savings) — App: Savings ============
    Route::middleware('app:savings')->group(function () {
        Route::get('/savings', [SavingsAccountController::class, 'index'])->name('savings.index')->middleware('can:savings.view');
        Route::controller(InterestTaxController::class)->middleware('can:savings.interest')->group(function () {
            Route::get('/savings/interest-tax', 'index')->name('savings.interest_tax');
            Route::post('/savings/interest-tax/rate', 'setRate')->name('savings.interest_tax.rate');
            Route::post('/savings/interest-tax/pay', 'pay')->name('savings.interest_tax.pay')->middleware('till');
            Route::get('/savings/interest-tax/{month}.csv', 'download')->name('savings.interest_tax.csv');
        });
        Route::post('/savings/accounts/{account}/overdraft', [SavingsAccountController::class, 'overdraft'])->name('savings.overdraft')->middleware(['can:savings.overdraft', 'second']);
        Route::post('/savings/accounts/{account}/interest-to', [SavingsAccountController::class, 'interestTo'])->name('savings.interest_to')->middleware('can:savings.transact');
        Route::post('/savings/accounts/{account}/give-back', [SavingsAccountController::class, 'giveBack'])->name('savings.give_back')->middleware(['can:savings.waive', 'second']);
        Route::post('/savings/accounts/{account}/wake', [SavingsAccountController::class, 'wake'])->name('savings.wake')->middleware(['can:savings.transact', 'second']);
        Route::post('/savings/accounts/{account}/owners', [SavingsAccountController::class, 'owners'])->name('savings.owners')->middleware(['can:savings.hold', 'second']);
        Route::controller(SavingsPaperController::class)->middleware('can:savings.view')->group(function () {
            Route::get('/savings/transactions/{transaction}/receipt', 'receipt')->name('savings.receipt');
            Route::get('/savings/accounts/{account}/opening-form', 'opening')->name('savings.opening_form');
            Route::get('/savings/accounts/{account}/passbook', 'passbook')->name('savings.passbook');
        });
        Route::controller(EstateController::class)->prefix('savings/estates/{client}')->name('savings.estate')->group(function () {
            Route::get('/', 'show')->middleware('can:savings.view');
            Route::post('/', 'store')->name('.store')->middleware('can:savings.waive');
            Route::post('/undo', 'undo')->name('.undo')->middleware(['can:savings.waive', 'second']);
            Route::post('/gather', 'gather')->name('.gather')->middleware('can:savings.transact');
            Route::post('/accounts/{account}/pay', 'pay')->name('.pay')->middleware(['can:savings.transact', 'till', 'second']);
        });
        Route::post('/savings/messages', [SavingsAccountController::class, 'messages'])->name('savings.messages')->middleware('can:savings.products');
        Route::post('/savings/accounts/{account}/goal', [SavingsAccountController::class, 'goal'])->name('savings.goal')->middleware('can:savings.transact');
        Route::post('/savings/accounts/{account}/block', [SavingsAccountController::class, 'block'])->name('savings.block')->middleware('can:savings.hold');
        Route::post('/savings/accounts/{account}/unblock', [SavingsAccountController::class, 'unblock'])->name('savings.unblock')->middleware(['can:savings.hold', 'second']);
        Route::post('/savings/products/{product}/cancel-rate', [SavingsProductController::class, 'cancelRate'])->name('savings.products.cancel_rate')->middleware('can:savings.products');
        Route::post('/savings/licence', [SavingsAccountController::class, 'licence'])->name('savings.licence')->middleware('can:savings.products');
        Route::post('/savings/charges/{application}/waive', [SavingsAccountController::class, 'waiveCharge'])->name('savings.charges.waive')->middleware('can:savings.waive');
        Route::controller(StandingOrderController::class)->middleware('can:savings.transact')->group(function () {
            Route::get('/savings/standing-orders', 'index')->name('savings.standing_orders');
            Route::post('/savings/standing-orders', 'store')->name('savings.standing_orders.store');
            Route::post('/savings/standing-orders/{order}/stop', 'stop')->name('savings.standing_orders.stop');
        });
        Route::get('/savings/accounts/create', [SavingsAccountController::class, 'create'])->name('savings.create')->middleware('can:savings.transact');
        Route::post('/savings/accounts', [SavingsAccountController::class, 'store'])->name('savings.store')->middleware('can:savings.transact');
        Route::get('/savings/accounts/{account}', [SavingsAccountController::class, 'show'])->name('savings.show')->middleware('can:savings.view');
        Route::post('/savings/accounts/{account}/deposit', [SavingsAccountController::class, 'deposit'])->name('savings.deposit')->middleware(['can:savings.transact', 'till']);
        Route::post('/savings/accounts/{account}/withdraw', [SavingsAccountController::class, 'withdraw'])->name('savings.withdraw')->middleware(['can:savings.transact', 'till', 'second']);
        Route::post('/savings/accounts/{account}/pay-loan', [SavingsAccountController::class, 'payLoan'])->name('savings.pay_loan')->middleware(['can:savings.transact', 'second']);
        Route::post('/savings/accounts/{account}/hold', [SavingsAccountController::class, 'hold'])->name('savings.hold')->middleware('can:savings.hold');
        Route::post('/savings/transactions/{transaction}/reverse', [SavingsAccountController::class, 'reverse'])->name('savings.reverse')->middleware(['can:savings.reverse', 'second']);
        Route::post('/savings/accounts/{account}/close', [SavingsAccountController::class, 'close'])->name('savings.close')->middleware(['can:savings.transact', 'till', 'second']);
        Route::get('/savings/accounts/{account}/transactions', [SavingsAccountController::class, 'transactions'])->name('savings.transactions')->middleware('can:savings.view');
        Route::get('/savings/accounts/{account}/transfer', [SavingsAccountController::class, 'transferForm'])->name('savings.transfer')->middleware('can:savings.transact');
        Route::post('/savings/accounts/{account}/transfer', [SavingsAccountController::class, 'transfer'])->name('savings.transfer.post')->middleware(['can:savings.transact', 'second']);

        // Savings Dashboard / Interest
        Route::get('/savings/dashboard', [SavingsAccountController::class, 'dashboard'])->name('savings.dashboard')->middleware('can:savings.view');
        Route::get('/savings/post-interest', [SavingsAccountController::class, 'postInterestForm'])->name('savings.post_interest')->middleware('can:savings.interest');
        Route::post('/savings/post-interest', [SavingsAccountController::class, 'postInterest'])->name('savings.post_interest.post')->middleware('can:savings.interest');
        Route::get('/savings/interest-history', [SavingsAccountController::class, 'interestHistory'])->name('savings.interest_history')->middleware('can:savings.interest');
        Route::post('/savings/interest-history/{posting}/undo', [SavingsAccountController::class, 'undoInterest'])->name('savings.interest.undo')->middleware(['can:savings.interest', 'second']);
        Route::post('/savings/interest-cost', [SavingsAccountController::class, 'interestCost'])->name('savings.interest.cost')->middleware('can:savings.interest');

        // Bidhaa za Akiba
        Route::get('/savings/products', [SavingsProductController::class, 'index'])->name('savings.products')->middleware('can:savings.view');
        Route::get('/savings/products/create', [SavingsProductController::class, 'create'])->name('savings.products.create')->middleware('can:savings.products');
        Route::post('/savings/products', [SavingsProductController::class, 'store'])->name('savings.products.store')->middleware('can:savings.products');
        Route::get('/savings/products/{product}', [SavingsProductController::class, 'show'])->name('savings.products.show')->middleware('can:savings.view');
        Route::get('/savings/products/{product}/edit', [SavingsProductController::class, 'edit'])->name('savings.products.edit')->middleware('can:savings.products');
        Route::put('/savings/products/{product}', [SavingsProductController::class, 'update'])->name('savings.products.update')->middleware('can:savings.products');

        // Member shares and dividends
        Route::controller(ShareController::class)->prefix('savings/shares')->name('savings.shares')->group(function () {
            Route::get('/', 'index')->middleware('can:savings.view');
            Route::post('/buy', 'buy')->name('.buy')->middleware(['can:savings.transact', 'till']);
            Route::post('/movements/{movement}/reverse', 'reverse')->name('.reverse')->middleware(['can:savings.reverse', 'second']);
            Route::middleware('can:shares.setup')->group(function () {
                Route::post('/products', 'storeProduct')->name('.products.store');
                Route::put('/products/{product}', 'updateProduct')->name('.products.update');
                Route::post('/products/{product}/prices', 'price')->name('.products.price');
            });
            Route::get('/{account}', 'show')->name('.show')->middleware('can:savings.view')->whereNumber('account');
            Route::post('/{account}/sell', 'sell')->name('.sell')->middleware(['can:savings.transact', 'till', 'second']);
            Route::post('/{account}/savings', 'savings')->name('.savings')->middleware('can:savings.transact');
        });
        Route::controller(DividendController::class)->prefix('savings/dividends')->name('savings.dividends')->group(function () {
            Route::get('/', 'index')->middleware('can:savings.view');
            Route::get('/{dividend}', 'show')->name('.show')->middleware('can:savings.view');
            Route::post('/lines/{line}/pay', 'pay')->name('.pay')->middleware(['can:savings.transact', 'till']);
            Route::middleware('can:shares.setup')->group(function () {
                Route::post('/', 'store')->name('.store');
                Route::post('/{dividend}/approve', 'approve')->name('.approve')->middleware('second');
                Route::delete('/{dividend}', 'destroy')->name('.destroy');
            });
        });

        // Amana za Muda (Fixed Deposits)
        Route::get('/savings/fixed-deposits', [FixedDepositController::class, 'index'])->name('savings.fixed_deposits')->middleware('can:savings.view');
        Route::get('/savings/fixed-deposits/create', [FixedDepositController::class, 'create'])->name('savings.fixed_deposits.create')->middleware('can:savings.transact');
        Route::post('/savings/fixed-deposits', [FixedDepositController::class, 'store'])->name('savings.fixed_deposits.store')->middleware(['can:savings.transact', 'till']);
        Route::get('/savings/fixed-deposits/{deposit}', [FixedDepositController::class, 'show'])->name('savings.fixed_deposits.show')->middleware('can:savings.view');
        Route::post('/savings/fixed-deposits/{deposit}/close', [FixedDepositController::class, 'close'])->name('savings.fixed_deposits.close')->middleware(['can:savings.transact', 'till', 'second']);
        Route::post('/savings/fixed-deposits/{deposit}/cancel', [FixedDepositController::class, 'cancel'])->name('savings.fixed_deposits.cancel')->middleware(['can:savings.reverse', 'second']);
        Route::get('/savings/fixed-deposits/{deposit}/certificate', [FixedDepositController::class, 'certificate'])->name('savings.fixed_deposits.certificate')->middleware('can:savings.view');

        // Amana za Mara kwa Mara (Recurring Deposits)
        Route::get('/savings/recurring-deposits', [RecurringDepositController::class, 'index'])->name('savings.recurring_deposits')->middleware('can:savings.view');
        Route::get('/savings/recurring-deposits/create', [RecurringDepositController::class, 'create'])->name('savings.recurring_deposits.create')->middleware('can:savings.transact');
        Route::post('/savings/recurring-deposits', [RecurringDepositController::class, 'store'])->name('savings.recurring_deposits.store')->middleware('can:savings.transact');
        Route::get('/savings/recurring-deposits/{deposit}', [RecurringDepositController::class, 'show'])->name('savings.recurring_deposits.show')->middleware('can:savings.view');
        Route::post('/savings/recurring-deposits/{deposit}/pay', [RecurringDepositController::class, 'pay'])->name('savings.recurring_deposits.pay')->middleware(['can:savings.transact', 'till']);
        Route::post('/savings/recurring-deposits/{deposit}/close', [RecurringDepositController::class, 'close'])->name('savings.recurring_deposits.close')->middleware(['can:savings.transact', 'till', 'second']);
        Route::post('/savings/recurring-deposits/{deposit}/undo', [RecurringDepositController::class, 'undo'])->name('savings.recurring_deposits.undo')->middleware(['can:savings.reverse', 'second']);
        Route::get('/savings/recurring-deposits/{deposit}/certificate', [RecurringDepositController::class, 'certificate'])->name('savings.recurring_deposits.certificate')->middleware('can:savings.view');
    });

    // ============ Cashier till ============
    Route::middleware('app:accounting')->group(function () {
        Route::get('/accounting/till', [TillController::class, 'index'])->name('accounting.till')->middleware('can:till.open');
        Route::post('/accounting/till', [TillController::class, 'open'])->name('accounting.till.open')->middleware('can:till.use');
        Route::post('/accounting/till/rule', [TillController::class, 'rule'])->name('accounting.till.rule')->middleware('can:settings.manage');
        Route::get('/accounting/till/{session}', [TillController::class, 'show'])->name('accounting.till.show')->middleware('can:till.open');
        Route::post('/accounting/till/{session}/close', [TillController::class, 'close'])->name('accounting.till.close')->middleware('can:till.use');
        Route::post('/accounting/till/{session}/move', [TillController::class, 'move'])->name('accounting.till.move')->middleware('can:till.open');
        Route::controller(BranchCashController::class)->prefix('accounting/branch-cash')->name('accounting.branch_cash')->middleware('can:till.open')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store')->name('.store')->middleware(['till', 'second']);
            Route::post('/{transfer}/receive', 'receive')->name('.receive')->middleware('till');
            Route::post('/{transfer}/back', 'takeBack')->name('.back');
        });
        Route::post('/accounting/till/{session}/review', [TillController::class, 'review'])->name('accounting.till.review')->middleware('can:till.review');
    });

    // ============ Uhasibu (Accounting) — App: Accounting ============
    Route::middleware(['can:accounting.manage', 'app:accounting'])->group(function () {
        Route::get('/accounting', AppOverviewController::class)->name('accounting.overview');
        Route::get('/accounting/coa', [CoaController::class, 'index'])->name('accounting.coa');
        Route::post('/accounting/coa', [CoaController::class, 'store'])->name('accounting.coa.store');
        Route::put('/accounting/coa/{coa}', [CoaController::class, 'update'])->name('accounting.coa.update')->middleware('second');
        Route::delete('/accounting/coa/{coa}', [CoaController::class, 'destroy'])->name('accounting.coa.destroy');

        Route::get('/accounting/expenses', [ExpenseController::class, 'index'])->name('accounting.expenses');
        Route::post('/accounting/expenses', [ExpenseController::class, 'store'])->name('accounting.expenses.store')->middleware('second');
        Route::post('/accounting/expenses/{expense}/reverse', [ExpenseController::class, 'reverse'])->name('accounting.expenses.reverse')->middleware('second');

        Route::get('/accounting/expenses/{expense}', [ExpenseController::class, 'show'])->name('accounting.expenses.show');
        Route::controller(SupplierController::class)->prefix('accounting/suppliers')->name('accounting.suppliers')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store')->name('.store');
            Route::get('/{supplier}', 'show')->name('.show');
            Route::put('/{supplier}', 'update')->name('.update');
        });
        Route::controller(RepeatingController::class)->prefix('accounting')->group(function () {
            Route::get('/repeating', 'index')->name('accounting.repeating');
            Route::post('/repeating', 'store')->name('accounting.repeating.store');
            Route::post('/repeating/{entry}/toggle', 'toggle')->name('accounting.repeating.toggle');
            Route::post('/journals/{journal}/repeat', 'fromJournal')->name('accounting.journals.repeat');
            Route::get('/paid-ahead', 'ahead')->name('accounting.prepaid');
            Route::post('/paid-ahead', 'release')->name('accounting.prepaid.release');
            Route::post('/by-themselves', 'byThemselves')->name('accounting.by_themselves');
        });
        Route::controller(TaxController::class)->prefix('accounting')->group(function () {
            Route::get('/taxes', 'index')->name('accounting.taxes');
            Route::post('/taxes/rules', 'rules')->name('accounting.taxes.rules');
            Route::post('/taxes/pay', 'pay')->name('accounting.taxes.pay')->middleware('second');
            Route::post('/taxes/payments/{payment}/reverse', 'reverse')->name('accounting.taxes.reverse')->middleware('second');
            Route::get('/tax-kept-back', 'withheld')->name('accounting.withheld');
            Route::get('/tax-kept-back/{withheld}/certificate', 'certificate')->name('accounting.withheld.certificate');
            Route::get('/income-tax', 'income')->name('accounting.income_tax');
            Route::post('/income-tax/{year}', 'saveIncome')->whereNumber('year')->name('accounting.income_tax.save');
            Route::post('/income-tax/{year}/charge', 'chargeIncome')->whereNumber('year')->name('accounting.income_tax.charge')->middleware('second');
            Route::post('/income-tax/{year}/pay', 'payIncome')->whereNumber('year')->name('accounting.income_tax.pay')->middleware('second');
        });
        Route::get('/accounting/bills', [SupplierBillController::class, 'index'])->name('accounting.bills');
        Route::post('/accounting/bills', [SupplierBillController::class, 'store'])->name('accounting.bills.store')->middleware('second');
        Route::get('/accounting/bills/{bill}', [SupplierBillController::class, 'show'])->name('accounting.bills.show');
        Route::post('/accounting/bill-payments/{payment}/reverse', [SupplierBillController::class, 'reversePayment'])->name('accounting.bills.payment.reverse')->middleware('second');
        Route::post('/accounting/bills/{bill}/pay', [SupplierBillController::class, 'pay'])->name('accounting.bills.pay')->middleware('second');
        Route::post('/accounting/bills/{bill}/reverse', [SupplierBillController::class, 'reverse'])->name('accounting.bills.reverse')->middleware('second');
        Route::get('/accounting/budget', [BudgetController::class, 'index'])->name('accounting.budget');
        Route::post('/accounting/budget', [BudgetController::class, 'store'])->name('accounting.budget.store');
        Route::post('/accounting/budget/rule', [BudgetController::class, 'rule'])->name('accounting.budget.rule');
        Route::post('/accounting/budget/{coa}/months', [BudgetController::class, 'months'])->name('accounting.budget.months');

        Route::controller(MoneyController::class)->prefix('accounting/money')->name('accounting.money')->group(function () {
            Route::get('/', 'index');
            Route::get('/accounts', 'accounts')->name('.accounts');
            Route::post('/accounts', 'open')->name('.open');
            Route::post('/accounts/{account}/main', 'main')->name('.main');
            Route::post('/accounts/{account}/state', 'state')->name('.state');
            Route::post('/in', 'moveIn')->name('.in')->middleware('second');
            Route::post('/out', 'moveOut')->name('.out')->middleware('second');
            Route::post('/between', 'between')->name('.between')->middleware('second');
            Route::post('/moves/{move}/reverse', 'reverse')->name('.reverse')->middleware('second');
            Route::post('/rule', 'rule')->name('.rule')->middleware('can:settings.manage');
            Route::post('/accounts/{account}/petty', 'petty')->name('.petty');
            Route::post('/accounts/{account}/fill', 'fill')->name('.fill')->middleware('second');
        });
        Route::controller(CurrencyController::class)->prefix('accounting/currencies')->name('accounting.currencies')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store')->name('.store')->middleware('second');
            Route::post('/source', 'source')->name('.source');
            Route::post('/refresh', 'refresh')->name('.refresh')->middleware('throttle:10,1');
            Route::post('/live', 'live')->name('.live')->middleware('throttle:30,1')->withoutMiddleware('log.activity');
        });
        Route::get('/accounting/journals', [JournalController::class, 'index'])->name('accounting.journals');
        Route::get('/accounting/journal-totals', [JournalController::class, 'totals'])->name('accounting.totals');
        Route::controller(JournalRuleController::class)->prefix('accounting/journal-rules')->name('accounting.rules')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store')->name('.store');
            Route::put('/{rule}', 'update')->name('.update');
            Route::delete('/{rule}', 'destroy')->name('.destroy');
            Route::post('/{rule}/write', 'write')->name('.write');
        });
        Route::get('/accounting/journals/create', [JournalController::class, 'create'])->name('accounting.journals.create');
        Route::post('/accounting/journals', [JournalController::class, 'store'])->name('accounting.journals.store');
        Route::get('/accounting/journals/{journal}', [JournalController::class, 'show'])->name('accounting.journals.show');
        Route::get('/accounting/journals/{journal}/edit', [JournalController::class, 'edit'])->name('accounting.journals.edit');
        Route::put('/accounting/journals/{journal}', [JournalController::class, 'update'])->name('accounting.journals.update');
        Route::post('/accounting/journals/{journal}/post', [JournalController::class, 'post'])->name('accounting.journals.post')->middleware('second');
        Route::post('/accounting/journals/{journal}/void', [JournalController::class, 'void'])->name('accounting.journals.void')->middleware('second');

        Route::get('/accounting/trial-balance', [StatementController::class, 'trialBalance'])->name('accounting.trial_balance');
        Route::get('/accounting/income-statement', [StatementController::class, 'incomeStatement'])->name('accounting.income_statement');
        Route::get('/accounting/balance-sheet', [StatementController::class, 'balanceSheet'])->name('accounting.balance_sheet');
        Route::get('/accounting/ledger', [JournalController::class, 'generalLedger'])->name('accounting.ledger');
        Route::get('/accounting/cash-flow', [StatementController::class, 'cashFlow'])->name('accounting.cash_flow');
        Route::get('/accounting/changes-in-equity', [StatementController::class, 'equity'])->name('accounting.equity');
        Route::controller(ReconciliationController::class)->prefix('accounting/reconciliation')->name('accounting.reconciliation.')->group(function () {
            Route::get('/', 'index')->name('index');
            Route::post('/', 'store')->name('store');
            Route::get('/create', 'create')->name('create');
            Route::post('/statements', 'import')->name('import');
            Route::get('/lines/{coa}', 'lines')->name('lines');
            Route::post('/lines/{line}/match', 'match')->name('match');
            Route::post('/lines/{line}/write', 'write')->name('write');
            Route::post('/lines/{line}/unmatch', 'unmatch')->name('unmatch');
            Route::get('/{recon}/edit', 'edit')->name('edit');
            Route::put('/{recon}', 'update')->name('update');
            Route::post('/{recon}/check', 'check')->name('check');
            Route::delete('/{recon}', 'destroy')->name('destroy');
        });

        // Charges
        Route::get('/accounting/charges', [ChargeController::class, 'index'])->name('accounting.charges');
        Route::post('/accounting/charges', [ChargeController::class, 'store'])->name('accounting.charges.store');
        Route::get('/accounting/charges/{charge}', [ChargeController::class, 'show'])->name('accounting.charges.show');
        Route::post('/accounting/charges/{charge}/toggle', [ChargeController::class, 'toggle'])->name('accounting.charges.toggle');

        // Loan Fund
        Route::get('/accounting/loan-fund', [LoanFundController::class, 'index'])->name('accounting.loan_fund');
        Route::post('/accounting/loan-fund/accounts', [LoanFundController::class, 'storeAccount'])->name('accounting.loan_fund.accounts.store');
        Route::post('/accounting/loan-fund/deposit', [LoanFundController::class, 'deposit'])->name('accounting.loan_fund.deposit');
        Route::post('/accounting/loan-fund/withdraw', [LoanFundController::class, 'withdraw'])->name('accounting.loan_fund.withdraw')->middleware('second');
        Route::get('/accounting/loan-fund/history', [LoanFundController::class, 'history'])->name('accounting.loan_fund.history');

        // Provisions
        Route::get('/accounting/provisions', [ProvisionController::class, 'index'])->name('accounting.provisions');
        Route::post('/accounting/provisions/calculate', [ProvisionController::class, 'calculate'])->name('accounting.provisions.calculate');
        Route::post('/accounting/provisions/post', [ProvisionController::class, 'post'])->name('accounting.provisions.post')->middleware('second');
        Route::post('/accounting/provisions/method', [ProvisionController::class, 'method'])->name('accounting.provisions.method');
        Route::post('/accounting/provisions/rules', [ProvisionController::class, 'rules'])->name('accounting.provisions.rules_store');

        // Interest earned
        Route::controller(FundingPartnerController::class)->prefix('accounting/partners')->name('accounting.partners')->group(function () {
            Route::get('/', 'index');
            Route::post('/', 'store')->name('.store');
            Route::post('/payments/{payment}/reverse', 'reverse')->name('.reverse');
            Route::get('/{partner}', 'show')->name('.show');
            Route::put('/{partner}', 'update')->name('.update');
            Route::post('/{partner}/claim/{loan}', 'claim')->name('.claim')->middleware('second');
            Route::post('/{partner}/pay', 'pay')->name('.pay')->middleware('second');
        });
        Route::controller(LoanTransferController::class)->prefix('accounting/sold-loans')->name('accounting.sold_loans')->group(function () {
            Route::get('/', 'index');
            Route::middleware('can:loans.sell')->group(function () {
                Route::get('/new', 'create')->name('.create');
                Route::post('/', 'store')->name('.store')->middleware('second');
                Route::post('/{transfer}/back', 'back')->name('.back')->middleware('second');
                Route::post('/{transfer}/call-off', 'callOff')->name('.call_off');
            });
        });
        Route::get('/accounting/interest', [InterestEarnedController::class, 'index'])->name('accounting.interest');
        Route::post('/accounting/interest', [InterestEarnedController::class, 'save'])->name('accounting.interest.save');

        // Accounting Periods
        Route::get('/accounting/assets', [FixedAssetController::class, 'index'])->name('accounting.assets');
        Route::post('/accounting/assets', [FixedAssetController::class, 'store'])->name('accounting.assets.store');
        Route::post('/accounting/assets/depreciation', [FixedAssetController::class, 'depreciate'])->name('accounting.assets.depreciate');
        Route::put('/accounting/assets/{asset}', [FixedAssetController::class, 'update'])->name('accounting.assets.update');
        Route::post('/accounting/assets/{asset}/dispose', [FixedAssetController::class, 'dispose'])->name('accounting.assets.dispose')->middleware('second');
        Route::post('/accounting/assets/{asset}/cancel', [FixedAssetController::class, 'cancel'])->name('accounting.assets.cancel')->middleware('second');
        Route::get('/accounting/periods', [AccountingPeriodController::class, 'index'])->name('accounting.periods');
        Route::post('/accounting/periods', [AccountingPeriodController::class, 'create'])->name('accounting.periods.store');
        Route::post('/accounting/periods/current', [AccountingPeriodController::class, 'current'])->name('accounting.periods.current');
        Route::post('/accounting/years', [YearClosingController::class, 'store'])->name('accounting.years.close')->middleware('second');
        Route::post('/accounting/years/{closing}/reopen', [YearClosingController::class, 'reopen'])->name('accounting.years.reopen')->middleware('second');
        Route::post('/accounting/periods/{period}/close', [AccountingPeriodController::class, 'close'])->name('accounting.periods.close')->middleware('second');
        Route::post('/accounting/periods/{period}/lock', [AccountingPeriodController::class, 'lock'])->name('accounting.periods.lock')->middleware('second');
        Route::post('/accounting/periods/{period}/open', [AccountingPeriodController::class, 'open'])->name('accounting.periods.open')->middleware('second');
    });

    // ============ Ripoti (Reports) — App: Reports ============
    Route::middleware(['can:insurance.view', 'app:insurance'])->group(function () {
        Route::get('/insurance', [InsuranceController::class, 'index'])->name('insurance.index');
        Route::get('/insurance/loans', [InsuranceController::class, 'loans'])->name('insurance.loans');
        Route::get('/insurance/claims', [InsuranceController::class, 'claims'])->name('insurance.claims');
        Route::post('/insurance/claims', [InsuranceController::class, 'storeClaim'])->name('insurance.claims.store');
        Route::get('/insurance/claims/{claim}', [InsuranceController::class, 'claim'])->name('insurance.claims.show');
        Route::get('/insurance/claims/{claim}/letter', [InsuranceController::class, 'claimLetter'])->name('insurance.claims.letter');
        Route::post('/insurance/claims/{claim}/send', [InsuranceController::class, 'sendClaim'])->name('insurance.claims.send');
        Route::post('/insurance/claims/{claim}/follow', [InsuranceController::class, 'followClaim'])->name('insurance.claims.follow');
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
        Route::get('/policies/{policy}/items/{item}/certificate', [PolicyController::class, 'certificate'])->name('policies.certificate');
        Route::get('/policies/{policy}/document', [PolicyController::class, 'document'])->name('policies.document');
        Route::middleware('can:ins.underwrite')->group(function () {
            Route::get('/policies/create', [PolicyController::class, 'create'])->name('policies.create');
            Route::post('/policies', [PolicyController::class, 'store'])->name('policies.store');
            Route::get('/policies/{policy}/edit', [PolicyController::class, 'edit'])->name('policies.edit');
            Route::put('/policies/{policy}', [PolicyController::class, 'update'])->name('policies.update');
            Route::post('/policies/{policy}/decide', [PolicyController::class, 'decide'])->name('policies.decide');
            Route::post('/policies/{policy}/issue', [PolicyController::class, 'issue'])->name('policies.issue');
            Route::put('/policies/{policy}/items/{item}/vehicle', [PolicyController::class, 'vehicle'])->name('policies.vehicle');
            Route::post('/policies/{policy}/endorse', [PolicyController::class, 'endorse'])->name('policies.endorse');
            Route::post('/policies/{policy}/cancel', [PolicyController::class, 'cancel'])->name('policies.cancel');
            Route::post('/policies/{policy}/renew', [PolicyController::class, 'renew'])->name('policies.renew');
        });

        Route::get('/premium', [PremiumController::class, 'index'])->name('premium');
        Route::get('/receipts/{receipt}', [PremiumController::class, 'show'])->name('receipts.show');
        Route::post('/policies/{policy}/receipts', [PremiumController::class, 'store'])->name('receipts.store')->middleware('can:ins.cash');
        Route::post('/receipts/{receipt}/reverse', [PremiumController::class, 'reverse'])->name('receipts.reverse')->middleware(['can:ins.books', 'second']);
        Route::post('/premium/taxes', [PremiumController::class, 'payTax'])->name('taxes.pay')->middleware('can:ins.books');

        Route::get('/commission', [IntermediaryController::class, 'commission'])->name('commission')->middleware('can:ins.books');
        Route::post('/commission', [IntermediaryController::class, 'pay'])->name('commission.pay')->middleware('can:ins.books');
        Route::get('/intermediaries', [IntermediaryController::class, 'index'])->name('intermediaries');
        Route::post('/intermediaries', [IntermediaryController::class, 'store'])->name('intermediaries.store')->middleware('can:ins.setup');
        Route::put('/intermediaries/{intermediary}', [IntermediaryController::class, 'update'])->name('intermediaries.update')->middleware('can:ins.setup');

        Route::get('/claims', [ClaimController::class, 'index'])->name('claims.index');
        Route::controller(ClaimRuleController::class)->middleware('can:ins.setup')->group(function () {
            Route::get('/claim-checks', 'index')->name('claim_rules');
            Route::put('/claim-checks/without-assessor', 'fastLimit')->name('claim_rules.fast');
            Route::post('/claim-checks', 'store')->name('claim_rules.store');
            Route::put('/claim-checks/{rule}', 'update')->name('claim_rules.update');
            Route::delete('/claim-checks/{rule}', 'destroy')->name('claim_rules.destroy');
        });
        Route::get('/claims/create', [ClaimController::class, 'create'])->name('claims.create')->middleware('can:ins.claims');
        Route::get('/claims/{claim}', [ClaimController::class, 'show'])->name('claims.show');
        Route::get('/claims/{claim}/voucher', [ClaimController::class, 'voucher'])->name('claims.voucher');
        Route::post('/claims/{claim}/pay', [ClaimController::class, 'pay'])->name('claims.pay')->middleware('can:ins.cash');
        Route::post('/claims/{claim}/record', [ClaimController::class, 'record'])->name('claims.record')->middleware('can:ins.cash');
        Route::post('/claims/{claim}/decide', [ClaimController::class, 'decide'])->name('claims.decide')->middleware('can:ins.claims_approve');
        Route::get('/claims/{claim}/refusal', [ClaimController::class, 'refusalLetter'])->name('claims.refusal');
        Route::post('/claims/{claim}/reopen', [ClaimController::class, 'reopen'])->name('claims.reopen')->middleware('can:ins.claims_approve');
        Route::middleware('can:ins.claims')->group(function () {
            Route::post('/policies/{policy}/claims', [ClaimController::class, 'store'])->name('claims.store');
            Route::post('/claims/{claim}/screen', [ClaimController::class, 'screen'])->name('claims.screen');
            Route::post('/claims/{claim}/step', [ClaimController::class, 'step'])->name('claims.step');
            Route::post('/claims/{claim}/without-assessor', [ClaimController::class, 'settleFast'])->name('claims.fast');
            Route::post('/claims/{claim}/told', [ClaimController::class, 'refusalTold'])->name('claims.told');
            Route::get('/loss-reports', [LossReportController::class, 'index'])->name('reported');
            Route::post('/loss-reports/{report}/close', [LossReportController::class, 'close'])->name('reported.close');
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
        Route::controller(SolvencyController::class)->prefix('/reports/solvency')->name('solvency')->middleware('can:ins.books')->group(function () {
            Route::get('/', 'index');
            Route::get('/quarter', 'quarter')->name('.quarter');
            Route::put('/assets', 'leftOut')->name('.assets')->middleware('can:ins.setup');
        });
        Route::get('/reports/reserves', [InsuranceReportController::class, 'closings'])->name('closings')->middleware('can:ins.books');
        Route::post('/reports/reserves', [InsuranceReportController::class, 'close'])->name('closings.store')->middleware('can:ins.books');
    });

    Route::get('/find', SearchController::class)->name('find')->middleware('throttle:find');

    // ============ In-app alerts (the bell in the header) ============
    Route::get('/alerts', [AlertController::class, 'index'])->name('alerts.index');
    Route::get('/alerts/feed', [AlertController::class, 'feed'])->name('alerts.feed');
    Route::post('/alerts/read', [AlertController::class, 'readAll'])->name('alerts.read');
    Route::get('/alerts/{id}', [AlertController::class, 'open'])->name('alerts.open');

    Route::middleware('app:reports')->group(function () {
        Route::get('/reports', AppOverviewController::class)->name('reports.overview');
        Route::get('/reports/portfolio', [ReportsController::class, 'portfolio'])->name('reports.portfolio');
        Route::get('/reports/par', [ReportsController::class, 'par'])->name('reports.par');
        Route::get('/reports/collections', [ReportsController::class, 'collections'])->name('reports.collections');
        Route::get('/reports/operations', [ReportsController::class, 'operations'])->name('reports.operations');
        Route::get('/reports/par-aging', [ReportsController::class, 'parAging'])->name('reports.par_aging');
        Route::get('/reports/loan-classes', LoanClassReportController::class)->name('reports.loan_classes');
        Route::get('/reports/portfolio-trend', [ReportsController::class, 'portfolioTrend'])->name('reports.portfolio_trend');
        Route::get('/reports/loan-product-performance', [ReportsController::class, 'loanProductPerformance'])->name('reports.loan_product_performance');
        Route::get('/reports/client-survival', [ReportsController::class, 'clientSurvival'])->name('reports.client_survival');
        Route::get('/reports/branches', BranchPerformanceController::class)->middleware('can:reports.branches')->name('reports.branches');
        Route::get('/reports/cash-ahead', [CashAheadController::class, 'index'])->middleware('can:reports.cash_ahead')->name('reports.cash_ahead');
        Route::post('/reports/cash-ahead', [CashAheadController::class, 'stays'])->middleware('can:reports.cash_ahead')->name('reports.cash_ahead.stays');
        Route::controller(OwnReportController::class)->prefix('reports/own')->name('reports.own')->group(function () {
            Route::get('/', 'index');
            Route::middleware('can:reports.build')->group(function () {
                Route::get('/new', 'create')->name('.create');
                Route::post('/', 'store')->name('.store');
                Route::get('/{report}/edit', 'edit')->name('.edit');
                Route::put('/{report}', 'update')->name('.update');
                Route::delete('/{report}', 'destroy')->name('.destroy');
            });
            Route::get('/{report}', 'show')->name('.show')->whereNumber('report');
        });
        Route::get('/reports/areas', AreaAnalysisController::class)->name('reports.areas');
        Route::get('/reports/gender', GenderEngagementController::class)->name('reports.gender');
    });

    // ============ Compliance / BOT Returns — App: Compliance ============
    Route::middleware(['can:compliance.manage', 'app:compliance'])->group(function () {
        Route::get('/compliance/overview', AppOverviewController::class)->name('compliance.overview');
        Route::get('/compliance', [ComplianceController::class, 'index'])->name('compliance.index');
        Route::post('/compliance/profile', [ComplianceController::class, 'profileStore'])->name('compliance.profile');
        Route::get('/compliance/classification', [ComplianceController::class, 'classification'])->name('compliance.classification');
        Route::get('/compliance/statistical', [ComplianceController::class, 'statistical'])->name('compliance.statistical');
        Route::get('/compliance/ctr', [FiuController::class, 'large'])->name('compliance.ctr');
        Route::get('/compliance/str', [FiuController::class, 'suspicious'])->name('compliance.str');
        Route::post('/compliance/str', [FiuController::class, 'suspect'])->name('compliance.str_store');
        Route::post('/compliance/str/{str}/status', [FiuController::class, 'suspicionStatus'])->name('compliance.str_status');
        Route::get('/compliance/dormant', [ComplianceController::class, 'dormant'])->name('compliance.dormant');
        Route::get('/compliance/rates', [ComplianceController::class, 'rates'])->name('compliance.rates');
        Route::get('/compliance/fiu', [FiuController::class, 'summary'])->name('compliance.fiu');
        Route::get('/compliance/fiu/export', [FiuController::class, 'export'])->name('compliance.fiu_export');
        Route::get('/compliance/crb', [ComplianceController::class, 'crb'])->name('compliance.crb');
        Route::post('/compliance/crb/sent', [ComplianceController::class, 'crbSent'])->name('compliance.crb_sent');
        Route::get('/compliance/crb/export', [ComplianceController::class, 'crbExport'])->name('compliance.crb_export');
        Route::get('/compliance/complaints', [ComplaintController::class, 'index'])->name('compliance.complaints');
        Route::post('/compliance/complaints', [ComplaintController::class, 'store'])->name('compliance.complaint_store');
        Route::post('/compliance/complaints/{complaint}/resolve', [ComplaintController::class, 'resolve'])->name('compliance.complaint_resolve');
        Route::get('/compliance/complaints/report', [ComplaintController::class, 'report'])->name('compliance.complaint_report');
        Route::post('/compliance/complaints/report', [ComplaintController::class, 'reportSent'])->name('compliance.complaint_report.sent');
        Route::get('/compliance/complaints/poster', [ComplaintController::class, 'poster'])->name('compliance.complaint_poster');
        Route::get('/compliance/complaints/{complaint}', [ComplaintController::class, 'show'])->whereNumber('complaint')->name('compliance.complaints.show');
        Route::post('/compliance/complaints/{complaint}/assign', [ComplaintController::class, 'assign'])->name('compliance.complaint_assign');
        Route::post('/compliance/complaints/{complaint}/extend', [ComplaintController::class, 'extend'])->name('compliance.complaint_extend');
        Route::post('/compliance/complaints/{complaint}/bank', [ComplaintController::class, 'bank'])->name('compliance.complaint_bank');
        Route::get('/compliance/complaints/{complaint}/letter', [ComplaintController::class, 'letter'])->name('compliance.complaint_letter');
        Route::get('/compliance/complaints/{complaint}/form', [ComplaintController::class, 'bankForm'])->name('compliance.complaint_form');
        Route::post('/compliance/ctr/sent', [FiuController::class, 'sent'])->name('compliance.ctr_sent');
        Route::post('/compliance/ctr/fine', [FiuController::class, 'clear'])->name('compliance.ctr_fine');
        Route::post('/compliance/ctr/rate', [FiuController::class, 'rate'])->name('compliance.ctr_rate')->middleware('throttle:6,1');
        Route::get('/compliance/duties', [DutyController::class, 'index'])->name('compliance.duties');
        Route::post('/compliance/duties', [DutyController::class, 'store'])->name('compliance.duties.store');
        Route::post('/compliance/duties/usual', [DutyController::class, 'usual'])->name('compliance.duties.usual');
        Route::put('/compliance/duties/{duty}', [DutyController::class, 'update'])->name('compliance.duties.update');
        Route::delete('/compliance/duties/{duty}', [DutyController::class, 'destroy'])->name('compliance.duties.destroy');
        Route::post('/compliance/duties/{duty}/done', [DutyController::class, 'done'])->name('compliance.duties.done');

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
        Route::post('/vicoba/council-loans/limits', [CouncilLoanController::class, 'limits'])->middleware('can:vicoba.decide')->name('vicoba.council.limits');
        Route::get('/vicoba/{group}/council-loan', [CouncilLoanController::class, 'show'])->name('vicoba.council.show');
        Route::put('/vicoba/{group}/council-loan', [CouncilLoanController::class, 'update'])->name('vicoba.council.update');
        Route::put('/vicoba/{group}/council-loan/members', [CouncilLoanController::class, 'members'])->name('vicoba.council.members');
        Route::controller(VicobaDeskController::class)->group(function () {
            Route::get('/vicoba/groups', 'groups')->name('vicoba.groups');
            Route::get('/vicoba/members', 'members')->name('vicoba.members');
            Route::get('/vicoba/leaders', 'leaders')->name('vicoba.leaders');
            Route::get('/vicoba/meetings', 'meetings')->name('vicoba.meetings');
            Route::get('/vicoba/meetings/{meeting}', 'meeting')->name('vicoba.meetings.show');
            Route::get('/vicoba/attendance', 'attendance')->name('vicoba.attendance');
            Route::get('/vicoba/shares', 'shares')->name('vicoba.shares');
            Route::get('/vicoba/loans', 'loans')->name('vicoba.loans');
            Route::get('/vicoba/loans/{loan}', 'loan')->name('vicoba.loans.show');
            Route::get('/vicoba/fines', 'fines')->name('vicoba.fines');
            Route::get('/vicoba/social-fund', 'social')->name('vicoba.social');
            Route::get('/vicoba/money-box', 'box')->name('vicoba.box');
            Route::get('/vicoba/other-money', 'money')->name('vicoba.money');
            Route::get('/vicoba/share-outs', 'shareOuts')->name('vicoba.share_outs');
            Route::get('/vicoba/papers', 'papers')->name('vicoba.papers');
            Route::get('/vicoba/quarterly-report', 'quarter')->name('vicoba.quarter');
            Route::get('/vicoba/{group}/members/add', 'addMembers')->name('vicoba.members.add');
            Route::get('/vicoba/{group}/start', 'start')->name('vicoba.start');
            Route::get('/vicoba/{group}/papers/{paper}', 'paper')->name('vicoba.paper');
        });
        Route::controller(VicobaMoneyController::class)->group(function () {
            Route::post('/vicoba/{group}/members/add', 'members')->name('vicoba.members.store');
            Route::post('/vicoba/members/{member}/leave', 'leave')->middleware(['can:vicoba.decide', 'second'])->name('vicoba.members.leave');
            Route::post('/vicoba/leaders', 'appoint')->name('vicoba.leaders.appoint');
            Route::put('/vicoba/meetings/{meeting}', 'minutes')->name('vicoba.meetings.minutes');
            Route::post('/vicoba/{group}/remind', 'remind')->name('vicoba.remind');
            Route::post('/vicoba/shares/withdraw', 'withdrawShares')->middleware(['can:vicoba.decide', 'second'])->name('vicoba.shares.withdraw');
            Route::post('/vicoba/shares/give', 'giveShares')->middleware(['can:vicoba.decide', 'second'])->name('vicoba.shares.give');
            Route::post('/vicoba/loan-requests', 'askLoan')->name('vicoba.loans.ask');
            Route::post('/vicoba/loan-requests/{loanRequest}', 'decideLoan')->middleware(['can:vicoba.decide', 'second'])->name('vicoba.loans.decide');
            Route::post('/vicoba/loans/{loan}/pay', 'payLoan')->name('vicoba.loans.pay');
            Route::post('/vicoba/loans/{loan}/recovered', 'recover')->name('vicoba.loans.recover');
            Route::post('/vicoba/loans/{loan}/restore', 'restoreLoan')->middleware(['can:vicoba.decide', 'second'])->name('vicoba.loans.restore');
            Route::post('/vicoba/emergency-loans', 'emergency')->middleware(['can:vicoba.decide', 'second'])->name('vicoba.loans.emergency');
            Route::post('/vicoba/fund/{entry}/take-back', 'undo')->middleware(['can:vicoba.decide', 'second'])->name('vicoba.fund.undo');
            Route::post('/vicoba/money-box/{transfer}/take-back', 'undoMove')->middleware(['can:vicoba.decide', 'second'])->name('vicoba.box.undo');
            Route::post('/vicoba/shares/{move}/take-back', 'undoGift')->middleware(['can:vicoba.decide', 'second'])->name('vicoba.shares.undo');
            Route::post('/vicoba/loans/{loan}/more-time', 'moreTime')->middleware(['can:vicoba.decide', 'second'])->name('vicoba.loans.time');
            Route::post('/vicoba/loans/{loan}/write-off', 'writeOffLoan')->middleware(['can:vicoba.decide', 'second'])->name('vicoba.loans.writeoff');
            Route::post('/vicoba/fines', 'fine')->name('vicoba.fines.store');
            Route::post('/vicoba/fines/{fine}/pay', 'payFine')->name('vicoba.fines.pay');
            Route::post('/vicoba/fines/{fine}/waive', 'waiveFine')->middleware(['can:vicoba.decide', 'second'])->name('vicoba.fines.waive');
            Route::post('/vicoba/social-fund', 'help')->middleware(['can:vicoba.decide', 'second'])->name('vicoba.social.help');
            Route::post('/vicoba/money-box', 'move')->middleware('second')->name('vicoba.box.move');
            Route::post('/vicoba/other-money', 'other')->middleware('second')->name('vicoba.money.store');
            Route::put('/vicoba/{group}/constitution', 'constitution')->middleware('can:vicoba.decide')->name('vicoba.constitution');
            Route::post('/vicoba/{group}/start', 'open')->middleware('can:vicoba.decide')->name('vicoba.start.store');
        });
        Route::controller(VicobaControlController::class)->group(function () {
            Route::get('/vicoba/internal-control', 'index')->name('vicoba.control');
            Route::put('/vicoba/{group}/internal-control', 'person')->middleware('can:vicoba.decide')->name('vicoba.control.person');
            Route::post('/vicoba/{group}/internal-control', 'store')->name('vicoba.control.store');
            Route::put('/vicoba/internal-control/{report}', 'mark')->name('vicoba.control.mark');
            Route::get('/vicoba/internal-control/{report}/paper', 'paper')->name('vicoba.control.paper');
            Route::get('/vicoba/share-outs/{shareOut}/paper', 'shareOutPaper')->name('vicoba.shareout.paper');
            Route::get('/vicoba/meetings/{meeting}/paper', 'meetingPaper')->name('vicoba.meetings.paper');
            Route::put('/vicoba/messages', 'notices')->middleware('can:vicoba.decide')->name('vicoba.notices');
            Route::put('/vicoba/{group}/quarter-sent', 'quarterSent')->name('vicoba.quarter.sent');
            Route::put('/vicoba/{group}/consent', 'consent')->name('vicoba.consent');
        });
        Route::get('/vicoba/groups/new', [VicobaController::class, 'create'])->name('vicoba.create');
        // Recording a meeting where there is no internet: a page that holds nothing of anybody, and what it needs of one group.
        Route::get('/vicoba/meeting-offline', [VicobaAwayController::class, 'page'])->name('vicoba.away');
        Route::post('/vicoba/{group}/meeting-offline', [VicobaAwayController::class, 'take'])->name('vicoba.away.take');
        Route::get('/vicoba/{group}', [VicobaController::class, 'show'])->name('vicoba.show');
        Route::get('/vicoba/{group}/edit', [VicobaController::class, 'edit'])->name('vicoba.edit');
        Route::put('/vicoba/{group}', [VicobaController::class, 'update'])->middleware(['can:vicoba.decide', 'second'])->name('vicoba.update');
        Route::post('/vicoba/{group}/members', [VicobaController::class, 'memberStore'])->name('vicoba.member.store');
        Route::patch('/vicoba/{group}/members/{member}', [VicobaController::class, 'memberUpdate'])->name('vicoba.member.update');
        Route::delete('/vicoba/{group}/members/{member}', [VicobaController::class, 'memberDestroy'])->middleware('can:vicoba.decide')->name('vicoba.member.destroy');
        Route::get('/vicoba/{group}/meetings/create', [VicobaController::class, 'meetingCreate'])->name('vicoba.meeting.create');
        Route::post('/vicoba/{group}/meetings', [VicobaController::class, 'meetingStore'])->name('vicoba.meeting.store');
        Route::post('/vicoba/meetings/{meeting}/reverse', [VicobaController::class, 'meetingReverse'])->middleware(['can:vicoba.decide', 'second'])->name('vicoba.meeting.reverse');
        Route::post('/vicoba/meetings/{meeting}/close', [VicobaController::class, 'meetingClose'])->name('vicoba.meeting.close');
        Route::get('/vicoba/members/{member}/passbook', [VicobaController::class, 'passbook'])->name('vicoba.passbook');
        Route::get('/vicoba/members/{member}/certificate', [VicobaCertificateController::class, 'shares'])->name('vicoba.certificate');
        Route::get('/vicoba/{group}/certificate', [VicobaCertificateController::class, 'group'])->name('vicoba.group.certificate');
        Route::get('/vicoba/{group}/fund', [VicobaController::class, 'fund'])->name('vicoba.fund');
        Route::get('/vicoba/{group}/reports', [VicobaController::class, 'report'])->name('vicoba.reports');
        Route::get('/vicoba/{group}/shareout', [VicobaController::class, 'shareOut'])->name('vicoba.shareout');
        Route::post('/vicoba/{group}/shareout', [VicobaController::class, 'shareOutExecute'])->middleware(['can:vicoba.decide', 'second'])->name('vicoba.shareout.execute');
        Route::post('/vicoba/{group}/cycle-start', [VicobaController::class, 'cycleStart'])->middleware('can:vicoba.decide')->name('vicoba.cycle.start');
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
        Route::get('/credit/overview', AppOverviewController::class)->name('credit.overview');
        Route::get('/credit', [CreditController::class, 'index'])->name('credit.index');
        Route::get('/credit/clients/{client}/paper', [CreditController::class, 'paper'])->name('credit.paper');
        Route::get('/credit/assess', [CreditController::class, 'assess'])->name('credit.assess');
        Route::post('/credit/save', [CreditController::class, 'saveAssessment'])->name('credit.save');
        Route::get('/credit/monitor', [CreditController::class, 'monitor'])->name('credit.monitor');
    });

    // ============ Watumiaji (Users) ============
    Route::get('/admin/import', [ImportController::class, 'index'])->name('admin.import')->middleware('can:settings.manage');
    Route::get('/admin/import/{type}/template', [ImportController::class, 'template'])->name('admin.import.template')->middleware('can:settings.manage');
    Route::post('/admin/import', [ImportController::class, 'store'])->name('admin.import.store')->middleware('can:settings.manage');

    Route::get('/admin', AppOverviewController::class)->name('admin.overview')->middleware('can:users.manage');
    Route::get('/users', [UserController::class, 'index'])->name('users.index')->middleware('can:users.manage');
    Route::controller(AppAccessController::class)->prefix('users/access')->name('users.access')->middleware('can:users.manage')->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'save')->name('.save');
        Route::get('/{user}', 'person')->name('.person');
        Route::put('/{user}', 'savePerson')->name('.person.save');
    });
    Route::controller(RoleController::class)->prefix('users/roles')->name('users.roles')->middleware('can:users.manage')->group(function () {
        Route::get('/', 'index');
        Route::get('/new', 'create')->name('.create');
        Route::post('/', 'store')->name('.store');
        Route::get('/{role}/edit', 'edit')->name('.edit');
        Route::put('/{role}', 'update')->name('.update');
        Route::delete('/{role}', 'destroy')->name('.destroy');
    });
    Route::get('/users/create', [UserController::class, 'create'])->name('users.create')->middleware('can:users.manage');
    Route::post('/users', [UserController::class, 'store'])->name('users.store')->middleware('can:users.manage');
    Route::get('/users/{user}/edit', [UserController::class, 'edit'])->name('users.edit')->middleware('can:users.manage');
    Route::put('/users/{user}', [UserController::class, 'update'])->name('users.update')->middleware('can:users.manage');
    Route::delete('/users/{user}/two-factor', [UserController::class, 'resetTwoFactor'])->name('users.two_factor.reset')->middleware('can:users.manage');
    Route::delete('/users/{user}', [UserController::class, 'destroy'])->name('users.destroy')->middleware('can:users.manage');

    // ============ Other systems that work with this one ============
    Route::controller(ConnectionController::class)->middleware('can:settings.manage')->prefix('connections')->name('connections.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/keys', 'storeToken')->name('keys.store');
        Route::delete('/keys/{token}', 'revokeToken')->name('keys.destroy')->whereNumber('token');
        Route::post('/addresses', 'storeEndpoint')->name('addresses.store');
        Route::post('/addresses/{endpoint}/toggle', 'toggleEndpoint')->name('addresses.toggle');
        Route::delete('/addresses/{endpoint}', 'destroyEndpoint')->name('addresses.destroy');
        Route::post('/messages/{delivery}/send', 'resend')->name('messages.send');
    });

    // ============ Work that needs a second person ============
    Route::controller(SigningController::class)->prefix('approvals')->name('approvals.')->group(function () {
        Route::post('/signatures/rules', 'rules')->name('signatures.rules')->middleware('can:settings.manage');
        Route::post('/sign/{kind}/{id}', 'sign')->name('sign')->whereNumber('id')->middleware('throttle:60,1');
        Route::post('/sign/{kind}/{id}/back', 'sendBack')->name('send_back')->whereNumber('id');
        Route::get('/papers/{signing}', 'paper')->name('paper');
    });
    Route::post('/approvals/my-signature', [LetterController::class, 'signature'])->name('approvals.signature')->middleware('throttle:20,1');
    Route::controller(ApprovalController::class)->prefix('approvals')->name('approvals.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/rules', 'rules')->name('rules')->middleware('can:settings.manage');
        Route::post('/{approval}/agree', 'agree')->name('agree')->middleware('can:approvals.decide');
        Route::post('/{approval}/refuse', 'refuse')->name('refuse');
    });

    // ============ Mipangilio (Settings) ============
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index')->middleware('can:settings.manage');
    Route::post('/settings/sms/check', [SettingsController::class, 'sms'])->name('settings.sms')->middleware(['can:settings.manage', 'throttle:10,1']);
    Route::post('/settings/mail/ask', [SettingsController::class, 'askMail'])->name('settings.mail.ask')->middleware(['can:settings.manage', 'throttle:5,1']);
    Route::post('/settings/mail/check', [SettingsController::class, 'checkMail'])->name('settings.mail.check')->middleware(['can:platform.manage', 'throttle:10,1']);
    Route::post('/settings', [SettingsController::class, 'save'])->name('settings.save')->middleware('can:settings.manage');
    Route::get('/notifications', [NotificationLogController::class, 'index'])->name('notifications.index')->middleware('can:audit.view');
    Route::post('/drafts', [FormDraftController::class, 'store'])->name('drafts.store');
    Route::get('/drafts/{draft}', [FormDraftController::class, 'show'])->whereNumber('draft')->name('drafts.show');
    Route::delete('/drafts/{draft}', [FormDraftController::class, 'destroy'])->whereNumber('draft')->name('drafts.destroy');
    Route::get('/profile', [LoginController::class, 'profile'])->name('users.profile');
    Route::put('/profile', [ProfileController::class, 'update'])->name('users.details')->middleware('throttle:20,1');
    Route::post('/profile/photo', [ProfileController::class, 'storePhoto'])->name('users.photo.store')->middleware('throttle:20,1');
    Route::delete('/profile/photo', [ProfileController::class, 'destroyPhoto'])->name('users.photo.destroy');
    Route::get('/users/{user}/photo', [ProfileController::class, 'photo'])->name('users.photo');
    Route::post('/profile/password', [LoginController::class, 'changePassword'])->name('users.password');
    Route::post('/profile/two-factor', [TwoFactorController::class, 'start'])->name('users.two_factor.start');
    Route::post('/profile/two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('users.two_factor.confirm')->middleware('throttle:10,1');
    Route::delete('/profile/two-factor', [TwoFactorController::class, 'destroy'])->name('users.two_factor.destroy')->middleware('throttle:10,1');
    Route::post('/profile/work-accounts/{provider}', [WorkAccountController::class, 'start'])->whereIn('provider', array_keys(WorkAccounts::PROVIDERS))->name('users.work_accounts.start')->middleware('throttle:10,1');
    Route::delete('/profile/work-accounts/{provider}', [WorkAccountController::class, 'destroy'])->whereIn('provider', array_keys(WorkAccounts::PROVIDERS))->name('users.work_accounts.destroy')->middleware('throttle:10,1');

    // ============ Admin: Branches ============
    Route::get('/admin/branches', [BranchController::class, 'index'])->name('admin.branches')->middleware('can:branches.manage');
    Route::post('/admin/branches', [BranchController::class, 'store'])->name('admin.branches.store')->middleware('can:branches.manage');
    Route::get('/admin/branches/{branch}', [BranchController::class, 'show'])->name('admin.branches.show')->middleware('can:branches.manage');
    Route::post('/admin/branches/{branch}/toggle', [BranchController::class, 'toggle'])->name('admin.branches.toggle')->middleware('can:branches.manage');

    // ============ Admin: Institutions ============

    // ============ Admin: System Logs ============
    Route::get('/admin/logs', [SystemLogController::class, 'index'])->name('admin.logs')->middleware('can:audit.view');

    // ============ Audit desk ============
    Route::controller(AuditController::class)->middleware('can:audit.view')->prefix('audit')->name('audit.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/checks/{check}', 'check')->name('check');
        Route::get('/sample', 'sample')->name('sample');
        Route::get('/findings', 'findings')->name('findings');
        Route::post('/findings', 'raise')->name('findings.raise');
        Route::post('/findings/{finding}/answer', 'answer')->name('findings.answer');
        Route::post('/findings/{finding}/close', 'close')->name('findings.close');
        Route::post('/findings/{finding}/reopen', 'reopen')->name('findings.reopen');
        Route::get('/seals', 'seals')->name('seals');
        Route::post('/seals', 'look')->name('seals.look');
        Route::get('/report', 'report')->name('report');
    });

    // ============ Admin: Audit Trail ============
    Route::get('/admin/audit', [AuditLogController::class, 'index'])->name('admin.audit')->middleware('can:audit.view');
    Route::get('/admin/audit/{log}', [AuditLogController::class, 'show'])->name('admin.audit.show')->middleware('can:audit.view');

    // ============ Support: an institution writes to the platform ============
    Route::controller(SupportController::class)->prefix('support')->name('support.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store')->middleware('throttle:10,1');
        Route::get('/files/{supportMessage}', 'file')->name('file')->whereNumber('supportMessage');
        Route::get('/chat', 'chat')->name('chat')->withoutMiddleware('log.activity');
        Route::post('/chat', 'say')->name('chat.send')->middleware('throttle:30,1');
        Route::get('/{supportRequest}/news', 'news')->name('news')->whereNumber('supportRequest')->withoutMiddleware('log.activity');
        Route::get('/{supportRequest}', 'show')->name('show')->whereNumber('supportRequest');
        Route::post('/{supportRequest}', 'answer')->name('answer')->whereNumber('supportRequest')->middleware('throttle:20,1');
        Route::post('/{supportRequest}/close', 'close')->name('close')->whereNumber('supportRequest');
    });
    // A visit of the platform owner in an institution; both answer only to them.
    Route::middleware('super.admin')->group(function () {
        Route::post('/support-visit/look', [PlatformSupportController::class, 'look'])->name('support.look');
        Route::post('/support-visit/leave', [PlatformSupportController::class, 'leave'])->name('support.leave');
    });

    // ============ SaaS Console (platform owner / super admin) ============
    Route::middleware('super.admin')->prefix('saas')->name('saas.')->group(function () {
        Route::get('/', [SaasController::class, 'dashboard'])->name('dashboard');
        Route::get('/institutions', [SaasController::class, 'institutions'])->name('institutions');
        Route::get('/institutions/{institution}', [SaasController::class, 'institutionShow'])->name('institutions.show');
        Route::post('/institutions', [InstitutionController::class, 'store'])->name('institutions.store');
        Route::post('/institutions/{institution}/toggle', [InstitutionController::class, 'toggle'])->name('institutions.toggle');
        Route::post('/institutions/{institution}/mail', [SaasController::class, 'mailSave'])->name('institutions.mail');
        Route::post('/institutions/{institution}/mail/check', [SaasController::class, 'mailCheck'])->name('institutions.mail.check')->middleware('throttle:10,1');
        Route::post('/institutions/{institution}/enter', [PlatformSupportController::class, 'enter'])->name('institutions.enter');
        Route::get('/support', [PlatformSupportController::class, 'index'])->name('support');
        Route::get('/support/{supportRequest}', [PlatformSupportController::class, 'show'])->name('support.show');
        Route::get('/support/{supportRequest}/news', [PlatformSupportController::class, 'news'])->name('support.news')->withoutMiddleware('log.activity');
        Route::post('/support/{supportRequest}', [PlatformSupportController::class, 'answer'])->name('support.answer');
        Route::post('/support/{supportRequest}/close', [PlatformSupportController::class, 'close'])->name('support.close');
        Route::post('/support/{supportRequest}/branches', [PlatformSupportController::class, 'give'])->name('support.give');
        Route::get('/payments', [SaasController::class, 'payments'])->name('payments');
        Route::get('/plans', [SaasController::class, 'plans'])->name('plans');
        Route::post('/plans', [SaasController::class, 'planStore'])->name('plans.store');
        Route::post('/plans/{plan}', [SaasController::class, 'planUpdate'])->name('plans.update');
        Route::post('/plans/{plan}/toggle', [SaasController::class, 'planToggle'])->name('plans.toggle');
        Route::get('/lists', [RecordController::class, 'lists'])->name('lists');
        Route::post('/lists/{kind}', [RecordController::class, 'store'])->name('lists.store');
        Route::get('/apps', [SaasController::class, 'apps'])->name('apps');
        Route::post('/apps/toggle', [SaasController::class, 'appToggle'])->name('apps.toggle');
    });

    // ============ Payroll ============
    // ============ HR ============
    Route::prefix('hr')->name('hr.')->group(function () {
        // The reviewer may be somebody who does not keep the staff files, so the controller asks.
        Route::get('/appraisals/{appraisal}', [AppraisalController::class, 'show'])->name('appraisals.show')->whereNumber('appraisal');
        Route::post('/appraisals/{appraisal}', [AppraisalController::class, 'review'])->name('appraisals.review')->whereNumber('appraisal');

        Route::middleware('can:hr.self')->group(function () {
            Route::get('/me', [MyWorkController::class, 'show'])->name('me');
            Route::post('/me/clock', [MyWorkController::class, 'clock'])->name('me.clock');
            Route::post('/me/leaves', [MyWorkController::class, 'leave'])->name('me.leave');
            Route::post('/me/advances', [MyWorkController::class, 'advance'])->name('me.advance');
            Route::post('/me/claims', [MyWorkController::class, 'claim'])->name('me.claim');
            Route::post('/me/appraisals/{appraisal}', [MyWorkController::class, 'appraisal'])->name('me.appraisal');
            Route::get('/me/year/{year}', [MyWorkController::class, 'year'])->name('me.year')->whereNumber('year');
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
            Route::get('/staff/{employee}/leaving', [StaffController::class, 'leaving'])->name('staff.leaving');
            Route::post('/staff/{employee}/leaving', [StaffController::class, 'leave'])->name('staff.leave');
            Route::post('/staff/{employee}/back', [StaffController::class, 'comeBack'])->name('staff.back');
            Route::get('/staff/{employee}/certificate', [StaffController::class, 'certificate'])->name('staff.certificate');
            Route::get('/staff/{employee}/particulars', [StaffController::class, 'particulars'])->name('staff.particulars');
            Route::post('/staff/{employee}/records', [StaffController::class, 'record'])->name('staff.records.store');

            Route::post('/staff/{employee}/pay', [PayController::class, 'pay'])->name('staff.pay')->middleware('second');
            Route::post('/staff/{employee}/place', [PayController::class, 'place'])->name('staff.place')->middleware('second');
            Route::post('/staff/{employee}/benefits', [PayController::class, 'benefit'])->name('staff.benefits.store');

            Route::get('/raise', [RaiseController::class, 'index'])->name('raise');
            Route::post('/raise', [RaiseController::class, 'store'])->name('raise.store')->middleware('second');

            Route::get('/claims', [StaffClaimController::class, 'index'])->name('claims');
            Route::post('/claims', [StaffClaimController::class, 'store'])->name('claims.store');
            Route::post('/claims/{claim}/pay', [StaffClaimController::class, 'pay'])->name('claims.pay')->middleware('second');
            Route::post('/claims/{claim}/reject', [StaffClaimController::class, 'reject'])->name('claims.reject');

            Route::get('/appraisals', [AppraisalController::class, 'index'])->name('appraisals');
            Route::post('/appraisals', [AppraisalController::class, 'store'])->name('appraisals.store');

            Route::get('/jobs', [JobController::class, 'index'])->name('jobs');
            Route::post('/jobs', [JobController::class, 'store'])->name('jobs.store');
            Route::get('/jobs/{opening}', [JobController::class, 'show'])->name('jobs.show');
            Route::post('/jobs/{opening}/toggle', [JobController::class, 'toggle'])->name('jobs.toggle');
            Route::post('/jobs/{opening}/applicants', [JobController::class, 'applicant'])->name('jobs.applicant');
            Route::post('/applicants/{applicant}/stage', [JobController::class, 'stage'])->name('jobs.stage');

            Route::get('/setup', [SetupController::class, 'index'])->name('setup');
            Route::post('/setup', [SetupController::class, 'update'])->name('setup.update');

            Route::get('/attendance', [AttendanceController::class, 'index'])->name('attendance');
            Route::post('/attendance', [AttendanceController::class, 'store'])->name('attendance.store');

            Route::get('/leaves', [LeaveController::class, 'index'])->name('leaves');
            Route::post('/leaves', [LeaveController::class, 'store'])->name('leaves.store');
            Route::post('/leaves/{leave}/approve', [LeaveController::class, 'approve'])->name('leaves.approve');
            Route::post('/leaves/{leave}/reject', [LeaveController::class, 'reject'])->name('leaves.reject');

            Route::get('/advances', [AdvanceController::class, 'index'])->name('advances');
            Route::post('/advances', [AdvanceController::class, 'store'])->name('advances.store');
            Route::post('/advances/{advance}/approve', [AdvanceController::class, 'approve'])->name('advances.approve')->middleware('second');
            Route::post('/advances/{advance}/reject', [AdvanceController::class, 'reject'])->name('advances.reject');
            Route::post('/advances/{advance}/pay', [AdvanceController::class, 'pay'])->name('advances.pay')->middleware('second');
        });
    });

    // ============ Documents ============
    // Who may see or change a file depends on whose file it is, so the controller asks.
    Route::post('/documents/{kind}/{id}', [DocumentController::class, 'store'])->whereIn('kind', ['loan', 'client', 'guarantor', 'collateral', 'staff', 'insured', 'policy', 'claim', 'loan-claim', 'savings', 'expense', 'bill', 'supplier', 'staff-claim', 'applicant'])->name('documents.store');
    Route::get('/documents/{document}', [DocumentController::class, 'show'])->name('documents.show');
    Route::get('/documents/{document}/thumb', [DocumentController::class, 'thumb'])->name('documents.thumb');
    Route::post('/documents/{document}/check', [DocumentController::class, 'check'])->name('documents.check');
    // Who may do what to which record is in App\Support\Records.
    Route::controller(RecordController::class)->prefix('records/{kind}/{id}')->name('records.')->whereNumber('id')->group(function () {
        Route::get('/edit', 'edit')->name('edit');
        Route::put('/', 'update')->name('update');
        Route::delete('/', 'destroy')->name('destroy');
    });
    Route::delete('/documents/{document}', [DocumentController::class, 'destroy'])->name('documents.destroy');

    Route::middleware(['can:payroll.manage', 'app:payroll'])->prefix('payroll')->group(function () {
        Route::get('/overview', AppOverviewController::class)->name('payroll.overview');
        Route::get('/', [PayrollController::class, 'index'])->name('payroll.index');
        Route::post('/process', [PayrollController::class, 'process'])->name('payroll.process');
        Route::post('/recalculate', [PayrollController::class, 'recalculate'])->name('payroll.recalculate');
        Route::post('/extras', [PayrollExtraController::class, 'store'])->name('payroll.extras.store')->middleware('second');
        Route::get('/extras/attendance', [PayrollExtraController::class, 'attendance'])->name('payroll.extras.attendance');
        Route::get('/extras/example', [PayrollExtraController::class, 'example'])->name('payroll.extras.example');
        Route::get('/extras/file', [PayrollExtraController::class, 'file'])->name('payroll.extras.file');
        Route::post('/extras/file', [PayrollExtraController::class, 'read'])->name('payroll.extras.read')->middleware('throttle:20,1');
        Route::post('/extras/many', [PayrollExtraController::class, 'many'])->name('payroll.extras.many')->middleware('second');
        Route::get('/payslips', [PayrollController::class, 'slips'])->name('payroll.slips');
        Route::post('/payslips/send', [PayrollController::class, 'sendSlips'])->name('payroll.slips.send')->middleware('throttle:20,1');
        Route::get('/rates', [PayrollRateController::class, 'index'])->name('payroll.rates');
        Route::post('/rates/tax', [PayrollRateController::class, 'bands'])->name('payroll.rates.bands')->middleware('second');
        Route::post('/rates/contribution', [PayrollRateController::class, 'rate'])->name('payroll.rates.rate')->middleware('second');
        Route::delete('/rates/{kind}/{key}', [PayrollRateController::class, 'destroy'])->name('payroll.rates.destroy')->whereIn('kind', ['bands', 'rate'])->where('key', '[0-9-]+')->middleware('second');
        Route::post('/staff/{employee}/loans', [PayrollController::class, 'loanStore'])->name('payroll.loans.store');
        Route::get('/reports/{report?}', PayrollReportController::class)->name('payroll.reports')->whereIn('report', ['register', 'changes', 'cost', 'year']);
        Route::get('/statutory', [PayrollController::class, 'statutory'])->name('payroll.statutory');
        Route::post('/statutory/pay', [PayrollController::class, 'statutoryPay'])->name('payroll.statutory.pay')->middleware('second');
        Route::post('/salaries/approve', [PayrollController::class, 'approveAll'])->name('payroll.approve_all')->middleware('second');
        Route::post('/salaries/pay', [PayrollController::class, 'payAll'])->name('payroll.pay_all')->middleware('second');
        Route::post('/statutory/{payment}/reverse', [PayrollController::class, 'statutoryReverse'])->name('payroll.statutory.reverse')->middleware('second');
        Route::get('/statutory/file/{body}', [PayrollController::class, 'statutoryFile'])->name('payroll.statutory.file')->whereIn('body', array_keys(StatutoryReturns::BODIES));
        Route::post('/staff/{employee}/statutory', [PayrollController::class, 'addStatutory'])->name('payroll.add_statutory');
        Route::get('/staff/{employee}/year/{year}', [PayrollController::class, 'yearPaper'])->name('payroll.year')->whereNumber('year');
        Route::get('/bank-file', [PayrollController::class, 'bankFile'])->name('payroll.bank_file');

        Route::get('/payheads', [PayrollController::class, 'payheads'])->name('payroll.payheads');
        Route::post('/payheads', [PayrollController::class, 'payheadsStore'])->name('payroll.payheads.store')->middleware('second');
        Route::post('/payheads/{payhead}/toggle', [PayrollController::class, 'payheadsToggle'])->name('payroll.payheads.toggle')->middleware('second');

        Route::get('/pay-structure/{employee}', [PayrollController::class, 'payStructure'])->name('payroll.pay_structure');
        Route::post('/pay-structure/{employee}', [PayrollController::class, 'payStructureStore'])->name('payroll.pay_structure.store')->middleware('second');
        Route::post('/pay-structure/{employee}/{assign}/stop', [PayrollController::class, 'payStructureStop'])->name('payroll.pay_structure.stop');

        Route::get('/salaries/{salary}/payslip', [PayrollController::class, 'payslip'])->name('payroll.payslip');
        Route::post('/salaries/{salary}/approve', [PayrollController::class, 'salaryApprove'])->name('payroll.salary.approve')->middleware('second');
        Route::post('/salaries/{salary}/paid', [PayrollController::class, 'salaryPaid'])->name('payroll.salary.paid')->middleware('second');
        Route::post('/salaries/{salary}/unpay', [PayrollController::class, 'salaryUnpay'])->name('payroll.salary.unpay')->middleware('second');
        Route::post('/salaries/{salary}/reopen', [PayrollController::class, 'salaryReopen'])->name('payroll.salary.reopen')->middleware('second');
        Route::post('/salaries/{salary}/cancel', [PayrollController::class, 'salaryCancel'])->name('payroll.salary.cancel');
    });
});

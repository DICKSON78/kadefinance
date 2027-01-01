<?php

use App\Models\MailFile;
use App\Models\PayrollEmployee;
use App\Services\Alerts;
use App\Services\AuditSeals;
use App\Services\Campaigns;
use App\Services\GatewayPayouts;
use App\Services\Mailbox;
use App\Services\Mailings;
use App\Services\OfficeFiles;
use App\Services\OnlineMeetings;
use App\Services\Payroll;
use App\Services\Payslips;
use App\Services\RateSource;
use App\Services\SmsDelivery;
use App\Services\StaffExit;
use App\Services\VicobaNotices;
use App\Services\Webhooks;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('backup:run', ['--quiet'])
    ->dailyAt('02:00')
    ->timezone('Africa/Dar_es_Salaam')
    ->onFailure(function () {
        logger()->error('Scheduled backup failed.');
    });

Schedule::command('backup:clean', ['--quiet'])
    ->dailyAt('03:30')
    ->timezone('Africa/Dar_es_Salaam');

// Emails ALERTS_TO when the newest backup is older than a day.
Schedule::command('backup:monitor', ['--quiet'])
    ->dailyAt('08:30')
    ->timezone('Africa/Dar_es_Salaam');

Schedule::command('payments:confirm', ['--quiet'])
    ->everyFiveMinutes()
    ->withoutOverlapping(10);

// Messages for other systems leave within a minute of the work they tell of.
Schedule::call(fn () => app(Webhooks::class)->send())->name('webhooks:send')->everyMinute()->withoutOverlapping(15);

Schedule::call(function (): void {
    // Files that were attached to a message nobody kept.
    MailFile::withoutGlobalScopes()->whereNull('mail_draft_id')->whereNull('notification_log_id')->where('created_at', '<', now()->subDays(2))->lazyById()->each->delete();
    DB::table('api_replies')->where('created_at', '<', now()->subDays(7))->delete();
    DB::table('webhook_deliveries')->where('status', '!=', 'Waiting')->where('created_at', '<', now()->subDays(30))->delete();
})->name('connections:clean')->dailyAt('04:00');

Schedule::command('portfolio:maintenance', ['--quiet'])
    ->dailyAt('01:00')
    ->timezone('Africa/Dar_es_Salaam');

// Depreciation, costs paid ahead, tax in the fees, and bills that come back every month.
Schedule::command('books:routine', ['--quiet'])->dailyAt('01:30')->timezone('Africa/Dar_es_Salaam')->withoutOverlapping(120);

Schedule::command('notifications:repayment-reminders', ['--quiet'])
    ->dailyAt('07:00')
    ->timezone('Africa/Dar_es_Salaam');

// Campaigns whose time has come, and messages that wait to leave.
Schedule::call(fn () => app(Campaigns::class)->send())->name('campaigns:send')->everyMinute()->withoutOverlapping(15);

// Payslips of salaries that were paid just now.
Schedule::call(fn () => app(Payslips::class)->sendDue())->name('payslips:send')->everyMinute()->withoutOverlapping(15);

// What became of loan money that the gateway sends.
Schedule::call(fn () => app(GatewayPayouts::class)->askAll())->name('gateway:payouts')->everyTwoMinutes()->withoutOverlapping(15);

// The exchange rates of the day. No source says at what hour it publishes, so each is asked every hour.
Schedule::call(fn () => app(RateSource::class)->updateAll())->name('rates:read')->hourlyAt(10)->withoutOverlapping(30);

// What became of the SMS that were sent.
Schedule::call(fn () => app(SmsDelivery::class)->check())->name('sms:delivery')->everyFiveMinutes()->withoutOverlapping(15);

Schedule::call(fn () => app(Mailings::class)->sendDue())->name('mailings:send')->dailyAt('07:30')->timezone('Africa/Dar_es_Salaam')->withoutOverlapping(120);

// Emails written for a later time, and the new mail of each institution.
Schedule::call(fn () => app(Mailbox::class)->sendDue())->name('mail:send-later')->everyMinute()->withoutOverlapping(15);
Schedule::command('mail:fetch', ['--quiet'])->everyTwoMinutes()->withoutOverlapping(15)->runInBackground();

Schedule::command('collections:remind', ['--quiet'])
    ->dailyAt('09:00')
    ->timezone('Africa/Dar_es_Salaam')
    ->withoutOverlapping(60);

Schedule::command('saas:renew', ['--quiet'])
    ->dailyAt('00:30')
    ->timezone('Africa/Dar_es_Salaam');

Schedule::command('insurance:reminders', ['--quiet'])
    ->dailyAt('08:00')
    ->timezone('Africa/Dar_es_Salaam');

// A new salary agreed for a later day begins on that day.
Schedule::call(fn () => Payroll::startNewPay())->name('staff:new-pay')->dailyAt('00:05')->timezone('Africa/Dar_es_Salaam');

// Groups that meet tomorrow, where the institution switched the messages on, and quarterly reports not yet sent.
Schedule::call(fn () => app(VicobaNotices::class)->remindAll())->name('vicoba:remind')->dailyAt('10:00')->timezone('Africa/Dar_es_Salaam')->withoutOverlapping(60);
Schedule::call(fn () => app(VicobaNotices::class)->quarterWaits())->name('vicoba:quarter')->cron('0 8 5,15,25 1,4,7,10 *')->timezone('Africa/Dar_es_Salaam')->withoutOverlapping(60);

// Bills, taxes, deposits and papers whose day is near ring in the morning with those who look after them.
Schedule::command('alerts:morning', ['--quiet'])->dailyAt('07:35')->timezone('Africa/Dar_es_Salaam')->withoutOverlapping(60);

// Contracts and probations about to end.
Schedule::call(function (): void {
    foreach (['Contract' => 'contract_ends_on', 'Probation' => 'probation_ends_on'] as $what => $column) {
        foreach ([60, 30, 14, 7, 0] as $days) {
            PayrollEmployee::withoutGlobalScopes()->where('status', 'Active')->whereNull('exit_date')->whereDate($column, today()->addDays($days))->get()
                ->each(fn (PayrollEmployee $employee) => app(Alerts::class)->employmentEnds($employee, $what, $employee->$column));
        }
    }
})->name('staff:endings')->dailyAt('07:45')->timezone('Africa/Dar_es_Salaam');

// Someone whose last day was yesterday leaves the active staff and can no longer sign in.
Schedule::call(function (): void {
    PayrollEmployee::where('status', 'Active')->whereNotNull('exit_kind')->whereDate('exit_date', '<', today())->with('user')->get()
        ->each(fn (PayrollEmployee $employee) => app(StaffExit::class)->finish($employee));
})->name('staff:left')->dailyAt('00:10');

// The journals and the audit trail of the day are sealed, and the whole chain is looked through again.
Schedule::call(fn () => app(AuditSeals::class)->nightly())->name('audit:seals')->dailyAt('03:00')->timezone('Africa/Dar_es_Salaam')->withoutOverlapping(120);
Schedule::call(fn () => app(AuditSeals::class)->sealAll())->name('audit:seal')->hourlyAt(20)->withoutOverlapping(60);

// Colleagues hear a quarter of an hour before their video meeting, and a meeting the host forgot to end is ended.
Schedule::call(fn () => app(OnlineMeetings::class)->remind())->name('meetings:remind')->everyFiveMinutes()->withoutOverlapping(15);
Schedule::call(fn () => app(OnlineMeetings::class)->closeForgotten())->name('meetings:close')->everyFiveMinutes()->withoutOverlapping(15);

// Contracts and licences of the office about to end, letters not answered, and papers that did not come back.
Schedule::call(fn () => app(OfficeFiles::class)->remindAll())->name('files:remind')->dailyAt('07:50')->timezone('Africa/Dar_es_Salaam')->withoutOverlapping(60);

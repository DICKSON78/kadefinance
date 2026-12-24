<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Schedule::command('backup:run', ['--only-db' => true, '--quiet' => true])
    ->dailyAt('02:00')
    ->timezone('Africa/Dar_es_Salaam')
    ->onFailure(function () {
        logger()->error('Scheduled database backup failed.');
    });

Schedule::command('backup:clean', ['--quiet' => true])
    ->dailyAt('03:30')
    ->timezone('Africa/Dar_es_Salaam');

Schedule::command('portfolio:maintenance', ['--quiet' => true])
    ->dailyAt('01:00')
    ->timezone('Africa/Dar_es_Salaam');

Schedule::command('notifications:repayment-reminders', ['--quiet' => true])
    ->dailyAt('07:00')
    ->timezone('Africa/Dar_es_Salaam');
Schedule::command('saas:renew', ['--quiet' => true])
    ->dailyAt('00:30')
    ->timezone('Africa/Dar_es_Salaam');

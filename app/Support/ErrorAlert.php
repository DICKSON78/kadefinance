<?php

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

/** Tells the platform owner by email that something failed, so they hear it before the customer calls. */
class ErrorAlert
{
    /** One email an hour for the same fault, however often it happens. */
    private const QUIET_MINUTES = 60;

    /** The code a user can read out to support for the error of this request. */
    public static function reference(): string
    {
        if (! app()->bound('error.reference')) {
            app()->instance('error.reference', Str::upper(Str::random(8)));
        }

        return app('error.reference');
    }

    public static function send(Throwable $e): void
    {
        $to = config('saas.alerts_to');
        if (blank($to)) {
            return;
        }

        try {
            $place = Str::after($e->getFile(), base_path().'/').':'.$e->getLine();
            // Kept in files, because the database may be what failed.
            if (! Cache::store('file')->add('error-alert.'.md5($e::class.$place), true, now()->addMinutes(self::QUIET_MINUTES))) {
                return;
            }

            // The message itself is left out: database errors repeat customer details in it.
            Mail::raw(implode("\n", [
                'Reference: '.self::reference(),
                'Fault: '.$e::class,
                'Where: '.$place,
                'Page: '.(app()->runningInConsole() ? 'scheduled or console task' : request()->method().' '.(request()->route()?->uri() ?? 'unknown')),
                'Time: '.now()->timezone('Africa/Dar_es_Salaam')->format('d M Y H:i').' EAT',
                '',
                'The full message is in the server log under this reference. The same fault is not sent again for an hour.',
            ]), fn ($mail) => $mail->to($to)->subject(config('app.name').' fault: '.class_basename($e)));
        } catch (Throwable) {
            // The fault is in the log already; an alert that cannot be sent must not hide it.
        }
    }
}

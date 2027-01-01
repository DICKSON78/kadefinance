<?php

use App\Http\Middleware\AuditorsOnlyLook;
use App\Http\Middleware\CheckTrialStatus;
use App\Http\Middleware\ClientPages;
use App\Http\Middleware\EnsureAppInstalled;
use App\Http\Middleware\EnsureSuperAdmin;
use App\Http\Middleware\ForgetSavedDraft;
use App\Http\Middleware\InsideForSupport;
use App\Http\Middleware\LogActivity;
use App\Http\Middleware\NeedsSecondPerson;
use App\Http\Middleware\PlatformOnly;
use App\Http\Middleware\RequireOpenTill;
use App\Http\Middleware\SaveFormOnce;
use App\Http\Middleware\SecurityHeaders;
use App\Http\Middleware\TenantMiddleware;
use App\Support\ErrorAlert;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias([
            'log.activity' => LogActivity::class,
            'app' => EnsureAppInstalled::class,
            'client.pages' => ClientPages::class,
            'second' => NeedsSecondPerson::class,
            'super.admin' => EnsureSuperAdmin::class,
            'till' => RequireOpenTill::class,
            'trial' => CheckTrialStatus::class,
        ]);

        $middleware->append(SecurityHeaders::class);

        // Links in emails are made from the address that was asked for, so a made-up one is refused.
        $middleware->trustHosts();
        // A new password ends every other session of the same user.
        $middleware->authenticateSessions();

        $middleware->appendToGroup('web', [
            InsideForSupport::class,
            TenantMiddleware::class,
            PlatformOnly::class,
            AuditorsOnlyLook::class,
            SaveFormOnce::class,
            ForgetSavedDraft::class,
        ]);

        // Before any record is looked up by its address, and inside what keeps the session of the real person.
        $middleware->prependToPriorityList(SubstituteBindings::class, InsideForSupport::class);

        // Clickpesa sends unsigned webhook POSTs from its servers.
        $middleware->validateCsrfTokens(except: [
            'clickpesa/webhook',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The same reference is in the log, in the alert and on the page the user sees.
        $exceptions->context(fn () => ['reference' => ErrorAlert::reference()]);
        $exceptions->report(fn (Throwable $e) => ErrorAlert::send($e));

        // A rule of the work refused it: the person is told what stands in the way, on the page they came from.
        $exceptions->dontReport(DomainException::class);
        $exceptions->render(fn (DomainException $e, Request $request) => $request->is('api/*') || $request->expectsJson()
            ? response()->json(['message' => $e->getMessage()], 422)
            : ($request->isMethod('GET') ? null : back()->withInput($request->except(['password', '_token']))->withErrors(['general' => $e->getMessage()])));

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

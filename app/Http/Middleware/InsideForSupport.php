<?php

namespace App\Http\Middleware;

use App\Services\SupportChat;
use App\Support\ErrorAlert;
use App\Support\SupportVisit;
use App\Support\Tenant;
use App\Support\TryDisk;
use Closure;
use Illuminate\Filesystem\LocalFilesystemAdapter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use League\Flysystem\Filesystem;
use League\Flysystem\Local\LocalFilesystemAdapter as LocalFiles;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Lets the platform owner see an institution as its own staff do, to find what is wrong there.
 * Everything such a request writes is undone when it ends: forms really run, so their errors are the
 * real ones, but no row, file, message or payment comes out of them.
 */
class InsideForSupport
{
    /** The owner's own pages stay the owner's, also during a visit. */
    private const OWN = ['saas.*', 'support.leave', 'support.look', 'logout', 'login.*'];

    /** These speak to another server directly, past everything that is held back below. */
    private const CLOSED = ['settings.mail.check', 'campaigns.mailings.fetch'];

    public function handle(Request $request, Closure $next): Response
    {
        $owner = $request->user();
        $institution = $request->routeIs(...self::OWN) ? null : SupportVisit::institution($request, $owner);
        if (! $institution) {
            return $next($request);
        }
        if ($request->routeIs(...self::CLOSED)) {
            return $this->say($request, 'error', 'This one would speak to their mail server, so it does not run in a support visit.');
        }

        Auth::setUser(SupportVisit::visitor($request, $owner, $institution));
        Tenant::set($institution->id);
        $isForm = ! $request->isMethodSafe();
        $folder = $isForm ? $this->holdBack() : null;
        $level = DB::transactionLevel();
        DB::beginTransaction();

        try {
            $response = $next($request);
        } finally {
            DB::rollBack($level);
            Auth::setUser($owner);
            if ($request->routeIs('alerts.feed') && $request->boolean('here')) {
                app(SupportChat::class)->here();
            }
            if ($folder) {
                File::deleteDirectory($folder);
            }
        }

        $fault = $response->getStatusCode() >= 500 ? ($response->exception ?? null) : null;

        return match (true) {
            $fault !== null => $this->fault($request, $fault, $isForm),
            $isForm && $response->isRedirection() => $this->tried($request),
            default => $response,
        };
    }

    /** Nothing leaves the server, and files are written to a folder that is removed afterwards. */
    private function holdBack(): string
    {
        Http::fake();
        Notification::fake();
        Mail::fake();
        Queue::fake();

        $folder = storage_path('framework/cache/support-'.Str::random(16));
        $real = new LocalFiles(Storage::disk('local')->path(''));
        $disk = new TryDisk($real, new LocalFiles($folder));
        Storage::set('local', new LocalFilesystemAdapter(new Filesystem($disk), $real, ['root' => Storage::disk('local')->path('')] + config('filesystems.disks.local')));

        return $folder;
    }

    /** The record it made is gone again, so the answer is given on the page the form was on. */
    private function tried(Request $request): Response
    {
        $session = $request->session();
        if ($session->has('errors') || $session->has('error')) {
            return redirect()->to(url()->previous());
        }
        $said = $session->get('success') ?? $session->get('status') ?? $session->get('info');
        $session->forget(['success', 'status', 'info', 'receipt', 'receipt_name']);

        return redirect()->to(url()->previous())->with('info', trim('It works here. '.(is_string($said) ? 'The office would read: "'.$said.'"' : '').' Nothing was saved.'));
    }

    private function fault(Request $request, Throwable $e, bool $isForm): Response
    {
        $own = collect($e->getTrace())->first(fn (array $step): bool => str_starts_with($step['file'] ?? '', app_path()));
        $place = fn (?string $file, ?int $line): string => Str::after((string) $file, base_path().'/').':'.$line;
        $where = $place($e->getFile(), $e->getLine()).($own && ($own['file'] ?? null) !== $e->getFile() ? ', from '.$place($own['file'], $own['line'] ?? null) : '');
        $what = class_basename($e).': '.Str::limit($e->getMessage(), 600).' | '.$where.' | Code '.ErrorAlert::reference();

        return match (true) {
            $request->expectsJson() => new JsonResponse(['message' => $what], 500),
            $isForm => back()->withInput($request->except(['password', '_token']))->with('error', $what),
            default => response()->view('errors.fault', ['what' => $e->getMessage(), 'kind' => $e::class, 'where' => $where], 500),
        };
    }

    private function say(Request $request, string $kind, string $text): Response
    {
        return $request->expectsJson() ? new JsonResponse(['message' => $text], 409) : back()->with($kind, $text);
    }
}

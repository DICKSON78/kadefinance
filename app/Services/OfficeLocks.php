<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\OfficeCabinet;
use App\Models\OfficeFile;
use App\Models\OfficePaper;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Code numbers on cabinets, files and papers. The number is asked besides the right to open: it keeps out somebody
 * who sits down at the computer of a colleague, and a colleague who may open the cabinet but not this file.
 */
class OfficeLocks
{
    /** Once written, the code is not asked again for this long. */
    public const MINUTES = 20;

    private const SESSION = 'office_locks';

    private const TRIES = 5;

    public function __construct(private readonly Alerts $alerts) {}

    public function isOpen(OfficeCabinet|OfficeFile|OfficePaper $holder): bool
    {
        $opened = request()->hasSession() ? (session(self::SESSION, [])[$this->key($holder)] ?? null) : null;

        // A new code closes it for everybody who had written the old one.
        return is_array($opened) && $opened[0] > now()->timestamp && hash_equals($opened[1], $this->mark($holder));
    }

    /** Back to the page somebody came from, where the code is asked. A page that may be closed itself is never gone back to. */
    public function ask(OfficeCabinet|OfficeFile|OfficePaper $closed, string $list): RedirectResponse
    {
        $back = url()->previous();
        try {
            $from = Route::getRoutes()->match(Request::create($back));
            $isSafe = str_starts_with($back, url('/').'/') && $back !== request()->fullUrl() && $from->getName() && ! $from->named('files.show', 'files.cabinet', 'files.written.show', 'files.written.edit', 'login', 'login.*');
        } catch (HttpException) {
            $isSafe = false;
        }

        return redirect()->to($isSafe ? $back : route($list))->with('ask_code', $closed->codeAsk(request()->fullUrl()));
    }

    /** @throws \DomainException */
    public function open(OfficeCabinet|OfficeFile|OfficePaper $holder, User $user, string $code): void
    {
        $tries = 'office-lock:'.$this->key($holder).':'.$user->id;
        if (RateLimiter::tooManyAttempts($tries, self::TRIES)) {
            throw new \DomainException('Too many wrong numbers. Try again in '.max(1, (int) ceil(RateLimiter::availableIn($tries) / 60)).' minutes, or ask a director for a new code.');
        }
        if (! Hash::check($code, (string) $holder->lock_code)) {
            RateLimiter::hit($tries, 900);
            AuditLog::record('LOCK_WRONG', $holder, $this->number($holder), 'Wrong code number written');
            if (RateLimiter::attempts($tries) === self::TRIES) {
                $this->alerts->officeLockTried($holder, $user);
            }
            throw new \DomainException('This is not the code. '.max(0, self::TRIES - RateLimiter::attempts($tries)).' more tries.');
        }
        RateLimiter::clear($tries);
        $this->remember($holder);
        AuditLog::record('LOCK_OPEN', $holder, $this->number($holder), 'Opened with its code number');
    }

    /** A director may put a new code without knowing the old one; that is written down and told to whoever locked it. */
    public function set(OfficeCabinet|OfficeFile|OfficePaper $holder, User $by, string $code): void
    {
        $was = $holder->lock_code;
        $forgotten = $was && ! $this->isOpen($holder);
        $before = $holder->locker;
        $holder->forceFill(['lock_code' => Hash::make($code), 'locked_by' => $by->id])->save();
        $this->remember($holder);
        AuditLog::record('LOCK', $holder, $this->number($holder), $forgotten ? 'A director put a new code number without the old one' : ($was ? 'New code number' : 'Closed with a code number'));
        if ($forgotten && $before && ! $before->is($by)) {
            $this->alerts->officeLockChanged($holder, $before, $by);
        }
    }

    public function remove(OfficeCabinet|OfficeFile|OfficePaper $holder): void
    {
        $holder->forceFill(['lock_code' => null, 'locked_by' => null])->save();
        AuditLog::record('LOCK', $holder, $this->number($holder), 'The code number is taken off');
    }

    /** Somebody is at work in it: it does not close under their hands. */
    public function goOn(OfficeCabinet|OfficeFile|OfficePaper $holder): void
    {
        if ($holder->lock_code && $this->isOpen($holder)) {
            $this->remember($holder);
        }
    }

    /** Closes again everything that was opened with a code. */
    public function closeAll(): void
    {
        session()->forget(self::SESSION);
    }

    /** @return list<int> Cabinets, files or papers that are open now with their code. */
    public function opened(string $kind): array
    {
        $open = array_filter(request()->hasSession() ? session(self::SESSION, []) : [], fn (array $one): bool => $one[0] > now()->timestamp);

        return array_values(array_map(fn (string $key): int => (int) substr($key, strlen($kind) + 1), array_filter(array_keys($open), fn (string $key): bool => str_starts_with($key, $kind.':'))));
    }

    private function remember(OfficeCabinet|OfficeFile|OfficePaper $holder): void
    {
        session([self::SESSION => [$this->key($holder) => [now()->addMinutes(self::MINUTES)->timestamp, $this->mark($holder)]] + session(self::SESSION, [])]);
    }

    private function key(OfficeCabinet|OfficeFile|OfficePaper $holder): string
    {
        return match (true) {
            $holder instanceof OfficeCabinet => 'cabinet', $holder instanceof OfficeFile => 'file', default => 'paper'
        }.':'.$holder->id;
    }

    private function mark(OfficeCabinet|OfficeFile|OfficePaper $holder): string
    {
        return hash('sha256', (string) $holder->lock_code);
    }

    private function number(OfficeCabinet|OfficeFile|OfficePaper $holder): string
    {
        return $holder instanceof OfficeCabinet ? $holder->name : $holder->number;
    }
}

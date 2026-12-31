<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Auth\Concerns\SignsPeopleIn;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\WorkAccount;
use App\Services\WorkAccounts;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/** Signing in with Google or Microsoft, and connecting such an account on the profile page. */
class WorkAccountController extends Controller
{
    use SignsPeopleIn;

    public function __construct(private readonly WorkAccounts $accounts) {}

    public function go(Request $request, string $provider): RedirectResponse
    {
        abort_unless(isset(WorkAccounts::open()[$provider]), 404);

        return Auth::check() ? redirect()->route('dashboard') : redirect()->away($this->accounts->start($request, $provider));
    }

    public function back(Request $request, string $provider): RedirectResponse
    {
        abort_unless($name = WorkAccounts::open()[$provider] ?? null, 404);

        try {
            $found = $this->accounts->finish($request, $provider);
        } catch (\DomainException $problem) {
            return Auth::check() ? $this->toProfile()->with('error', $problem->getMessage()) : redirect()->route('login')->withErrors(['email' => $problem->getMessage()]);
        }
        $account = WorkAccount::with('user')->where(['provider' => $provider, 'subject' => $found['subject']])->first();

        if ($found['connect'] !== null) {
            return $this->connect($request, $provider, $name, $found, $account);
        }
        if (Auth::check()) {
            return redirect()->route('dashboard');
        }
        if (! $account?->user) {
            return redirect()->route('login')->withErrors(['email' => "This {$name} account is not connected to anybody here. Sign in with your password, then connect it under My profile."]);
        }
        $account->update(['last_used_at' => now()]);

        return $this->admit($request, $account->user);
    }

    /**
     * Asks for the password, so that a computer left open is not enough to add a way in. The next page leads on to
     * the provider: browsers refuse a form that ends on another site.
     */
    public function start(Request $request, string $provider): View
    {
        abort_unless($name = WorkAccounts::open()[$provider] ?? null, 404);
        $this->checkPassword($request);

        return view('auth.leaving', ['name' => $name, 'address' => $this->accounts->start($request, $provider, $request->user()->id)]);
    }

    public function destroy(Request $request, string $provider): RedirectResponse
    {
        $this->checkPassword($request);
        $name = WorkAccounts::PROVIDERS[$provider]['name'];
        if ($request->user()->workAccounts()->where('provider', $provider)->delete()) {
            AuditLog::record('UPDATE', $request->user(), $request->user()->username, "{$name} account disconnected");
        }

        return $this->toProfile()->with('success', "Your {$name} account no longer signs you in.");
    }

    /** @param  array{subject: string, email: ?string, connect: ?int}  $found */
    private function connect(Request $request, string $provider, string $name, array $found, ?WorkAccount $account): RedirectResponse
    {
        $user = $request->user();
        if ($user?->id !== $found['connect']) {
            return redirect()->route('login')->withErrors(['email' => 'Sign in first, then connect the account again.']);
        }
        if ($account && $account->user_id !== $user->id) {
            return $this->toProfile()->with('error', "This {$name} account already signs in somebody else.");
        }
        $user->workAccounts()->updateOrCreate(['provider' => $provider], ['subject' => $found['subject'], 'email' => $found['email']]);
        AuditLog::record('UPDATE', $user, $user->username, "{$name} account connected: ".($found['email'] ?? 'no email'));

        return $this->toProfile()->with('success', "Done. From now on you can sign in with {$name}.");
    }

    private function toProfile(): RedirectResponse
    {
        return redirect()->route('users.profile')->withFragment('work-accounts');
    }

    private function checkPassword(Request $request): void
    {
        $request->validateWithBag('workAccount', ['password' => ['required', 'current_password']], ['password.current_password' => 'That is not your password.']);
    }
}

<?php

namespace App\Http\Controllers;

use App\Http\Middleware\RequireOpenTill;
use App\Models\InstitutionSetting;
use App\Models\TillSession;
use App\Services\Till;
use App\Support\ReportPeriod;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TillController extends Controller
{
    public function __construct(private Till $till) {}

    public function index(Request $request): View
    {
        $user = $request->user();
        $period = ReportPeriod::fromRequest($request);
        $mine = TillSession::openFor($user);
        // A cashier sees their own drawer; whoever reviews sees all of them.
        $sessions = TillSession::query()->unless($user->can('till.review'), fn ($query) => $query->where('user_id', $user->id));
        $inPeriod = (clone $sessions)->whereDate('opened_at', '>=', $period->start)->whereDate('opened_at', '<=', $period->end);

        return view('accounting.till', [
            'period' => $period,
            'mine' => $mine,
            'expected' => $mine ? $this->till->expected($mine) : null,
            'last' => TillSession::where('user_id', $user->id)->whereNotNull('closed_at')->latest('closed_at')->first(),
            'open' => $user->can('till.review') ? TillSession::with('user', 'branch')->whereNull('closed_at')->get()
                ->map(fn (TillSession $session) => ['session' => $session, 'expected' => $this->till->expected($session)]) : collect(),
            'short' => (float) (clone $inPeriod)->where('difference', '<', 0)->sum('difference'),
            'over' => (float) (clone $inPeriod)->where('difference', '>', 0)->sum('difference'),
            'sessions' => $inPeriod->with('user', 'branch', 'reviewer')->whereNotNull('closed_at')->latest('closed_at')->paginate(20)->withQueryString(),
            'required' => Tenant::currentId() ? (bool) InstitutionSetting::getValue(Tenant::currentId(), RequireOpenTill::SETTING) : false,
        ]);
    }

    public function open(Request $request): RedirectResponse
    {
        $data = $request->validate(['opening_amount' => ['required', 'numeric', 'min:0']]);
        abort_unless($request->user()->institution_id, 403, 'Only staff of an institution have a till.');

        return $this->attempt(function () use ($request, $data): string {
            $this->till->open($request->user(), (float) $data['opening_amount']);

            return 'Till opened with TZS '.number_format((float) $data['opening_amount']).'.';
        });
    }

    public function show(Request $request, TillSession $session): View
    {
        abort_unless($session->user_id === $request->user()->id || $request->user()->can('till.review'), 404);

        return view('accounting.till_show', [
            'session' => $session->load('user', 'branch', 'reviewer', 'safeMovements.maker'),
            'expected' => $session->expected_amount ?? $this->till->expected($session),
            'lines' => $this->till->movements($session)->with('journal')->orderBy('id')->get(),
        ]);
    }

    /** Cash from the safe into the drawer, or back. */
    public function move(Request $request, TillSession $session): RedirectResponse
    {
        abort_unless($session->user_id === $request->user()->id || $request->user()->can('till.review'), 404);
        $data = $request->validate(['way' => ['required', 'in:in,out'], 'amount' => ['required', 'numeric', 'min:1'], 'note' => ['nullable', 'string', 'max:255']]);

        return $this->attempt(function () use ($request, $session, $data): string {
            $this->till->moveCash($session, $data['way'] === 'in' ? (float) $data['amount'] : -(float) $data['amount'], $data['note'] ?? null, $request->user());

            return 'TZS '.number_format((float) $data['amount']).($data['way'] === 'in' ? ' went into the drawer.' : ' went back to the safe.');
        });
    }

    public function close(Request $request, TillSession $session): RedirectResponse
    {
        abort_unless($session->user_id === $request->user()->id || $request->user()->can('till.review'), 404);
        $data = $request->validate(['counted_amount' => ['required', 'numeric', 'min:0'], 'note' => ['nullable', 'string', 'max:255']]);

        return $this->attempt(function () use ($session, $data): string {
            $closed = $this->till->close($session, (float) $data['counted_amount'], $data['note'] ?? null);

            return $closed->difference == 0 ? 'Till closed. The count matches.' : 'Till closed. The difference of TZS '.number_format($closed->difference).' was posted.';
        });
    }

    public function review(Request $request, TillSession $session): RedirectResponse
    {
        abort_if($session->closed_at === null || $session->user_id === $request->user()->id, 403, 'Someone else has to check a closed till.');
        $session->update(['reviewed_by' => $request->user()->id, 'reviewed_at' => now()]);

        return back()->with('success', 'Till of '.$session->user->name.' checked.');
    }

    /** Whether cashiers must open a till before they handle cash. */
    public function rule(Request $request): RedirectResponse
    {
        $on = $request->boolean('required');
        InstitutionSetting::setValue((int) Tenant::currentId(), RequireOpenTill::SETTING, $on ? '1' : '0');

        return back()->with('success', $on ? 'Cashiers must now open their till first.' : 'A till is no longer required.');
    }

    private function attempt(callable $work): RedirectResponse
    {
        try {
            return back()->with('success', $work());
        } catch (\DomainException $problem) {
            return back()->withErrors(['general' => $problem->getMessage()])->withInput();
        }
    }
}

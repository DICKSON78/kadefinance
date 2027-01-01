<?php

namespace App\Http\Controllers;

use App\Models\AccountingPeriod;
use App\Models\AuditLog;
use App\Services\MonthClosing;
use App\Services\YearEnd;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AccountingPeriodController extends Controller
{
    public function index()
    {
        $periods = AccountingPeriod::orderByDesc('start_date')->get();

        $currentMonth = today()->format('Y-m');
        $currentPeriod = AccountingPeriod::where('status', 'Open')
            ->where('start_date', '<=', today()->endOfMonth()->toDateString())
            ->where('end_date', '>=', today()->startOfMonth()->toDateString())
            ->first();

        $institution = Tenant::institution();
        // Books close in order, so only the first open one has a list to go through.
        $next = $periods->where('status', 'Open')->sortBy('start_date')->first();

        return view('accounting.periods', compact('periods', 'currentMonth', 'currentPeriod', 'next') + ['checklist' => $next && $institution ? app(MonthClosing::class)->checklist($next, $institution) : [], 'years' => Tenant::currentId() ? app(YearEnd::class)->years(Tenant::currentId()) : collect()]);
    }

    public function create(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->ensureFree($data['start_date'], $data['end_date']);

        $institution = Tenant::institution();

        $period = AccountingPeriod::create([
            'name' => $data['name'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'status' => 'Open',
            'notes' => $data['notes'] ?? null,
            'institution_id' => $institution?->id,
            'created_by' => Auth::id(),
        ]);

        AuditLog::record('CREATE', $period, $period->name, 'Accounting period opened: '.$this->describe($period));

        return redirect()->route('accounting.periods')->with('success', 'Accounting period "'.$data['name'].'" created.');
    }

    public function current()
    {
        $start = today()->startOfMonth()->toDateString();

        $existing = AccountingPeriod::where('start_date', $start)->first();

        if (! $existing) {
            $this->ensureFree($start, today()->endOfMonth()->toDateString());
            $institution = Tenant::institution();

            $period = AccountingPeriod::create([
                'name' => today()->format('F Y'),
                'start_date' => $start,
                'end_date' => today()->endOfMonth()->toDateString(),
                'status' => 'Open',
                'institution_id' => $institution?->id,
                'created_by' => Auth::id(),
            ]);

            AuditLog::record('CREATE', $period, $period->name, 'Accounting period opened: '.$this->describe($period));

            return redirect()->route('accounting.periods')->with('success', 'Current period created: '.today()->format('F Y'));
        }

        return redirect()->route('accounting.periods')->with('info', 'Current period already exists.');
    }

    public function close(AccountingPeriod $period, MonthClosing $closing)
    {
        abort_unless($period->status === 'Open', 409, 'This period is already closed.');
        // Books close in order; the current month stays open while last month is closed.
        $earlierIsOpen = AccountingPeriod::where('start_date', '<', $period->start_date)
            ->whereNotIn('status', ['Closed', 'Locked'])
            ->exists();

        if ($earlierIsOpen) {
            return back()->withErrors(['general' => 'Close the earlier open periods first.']);
        }

        $closing->ensureReady($period, Tenant::institution());
        // What was left open is written down, so that nobody has to guess later.
        $left = collect($closing->checklist($period, Tenant::institution()))->where('is_done', false)->pluck('what');

        $period->update([
            'status' => 'Closed',
            'closed_by' => Auth::id(),
            'closed_at' => now(),
        ]);

        AuditLog::record('CLOSE', $period, $period->name, 'Accounting period closed: '.$this->describe($period).($left->isEmpty() ? '' : '. Not done: '.$left->implode('; ')));

        return redirect()->route('accounting.periods')->with('success', 'Period "'.$period->name.'" closed.');
    }

    public function lock(AccountingPeriod $period)
    {
        if ($period->status !== 'Closed') {
            return back()->withErrors(['general' => 'Only closed periods can be locked.']);
        }

        $period->update(['status' => 'Locked']);

        AuditLog::record('LOCK', $period, $period->name, 'Accounting period locked for good: '.$this->describe($period));

        return redirect()->route('accounting.periods')->with('success', 'Period "'.$period->name.'" locked.');
    }

    public function open(Request $request, AccountingPeriod $period)
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];
        if ($period->status === 'Locked') {
            return back()->withErrors(['general' => 'Locked periods cannot be reopened.']);
        }

        if (AccountingPeriod::where('start_date', '>', $period->start_date)->whereIn('status', ['Closed', 'Locked'])->exists()) {
            return back()->withErrors(['general' => 'Reopen the later closed periods first.']);
        }

        $period->update([
            'status' => 'Open',
            'closed_by' => null,
            'closed_at' => null,
        ]);

        AuditLog::record('REOPEN', $period, $period->name, 'Accounting period opened again: '.$this->describe($period).'. Reason: '.$reason);

        return redirect()->route('accounting.periods')->with('success', 'Period "'.$period->name.'" reopened.');
    }

    /** A day belongs to one period only, or it would be open and closed at once. */
    private function ensureFree(string $start, string $end): void
    {
        $other = AccountingPeriod::whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)->first();
        if ($other) {
            throw new \DomainException('These days are already in the period '.$this->describe($other).'.');
        }
    }

    private function describe(AccountingPeriod $period): string
    {
        return $period->name.', '.$period->start_date->format('d M Y').' to '.$period->end_date->format('d M Y');
    }
}

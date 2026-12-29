<?php

namespace App\Http\Controllers;

use App\Models\AccountingPeriod;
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

        return view('accounting.periods', compact('periods', 'currentMonth', 'currentPeriod') + ['years' => Tenant::currentId() ? app(YearEnd::class)->years(Tenant::currentId()) : collect()]);
    }

    public function create(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
        ]);

        $institution = Tenant::institution();

        AccountingPeriod::create([
            'name' => $data['name'],
            'start_date' => $data['start_date'],
            'end_date' => $data['end_date'],
            'status' => 'Open',
            'notes' => $request->notes ?? null,
            'institution_id' => $institution?->id,
            'created_by' => Auth::id(),
        ]);

        return redirect()->route('accounting.periods')->with('success', 'Accounting period "'.$data['name'].'" created.');
    }

    public function current()
    {
        $start = today()->startOfMonth()->toDateString();

        $existing = AccountingPeriod::where('start_date', $start)->first();

        if (! $existing) {
            $institution = Tenant::institution();

            AccountingPeriod::create([
                'name' => today()->format('F Y'),
                'start_date' => $start,
                'end_date' => today()->endOfMonth()->toDateString(),
                'status' => 'Open',
                'institution_id' => $institution?->id,
                'created_by' => Auth::id(),
            ]);

            return redirect()->route('accounting.periods')->with('success', 'Current period created: '.today()->format('F Y'));
        }

        return redirect()->route('accounting.periods')->with('info', 'Current period already exists.');
    }

    public function close(AccountingPeriod $period)
    {
        // Books close in order; the current month stays open while last month is closed.
        $earlierIsOpen = AccountingPeriod::where('start_date', '<', $period->start_date)
            ->whereNotIn('status', ['Closed', 'Locked'])
            ->exists();

        if ($earlierIsOpen) {
            return back()->withErrors(['general' => 'Close the earlier open periods first.']);
        }

        $period->update([
            'status' => 'Closed',
            'closed_by' => Auth::id(),
            'closed_at' => now(),
        ]);

        return redirect()->route('accounting.periods')->with('success', 'Period "'.$period->name.'" closed.');
    }

    public function lock(AccountingPeriod $period)
    {
        if ($period->status !== 'Closed') {
            return back()->withErrors(['general' => 'Only closed periods can be locked.']);
        }

        $period->update(['status' => 'Locked']);

        return redirect()->route('accounting.periods')->with('success', 'Period "'.$period->name.'" locked.');
    }

    public function open(AccountingPeriod $period)
    {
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

        return redirect()->route('accounting.periods')->with('success', 'Period "'.$period->name.'" reopened.');
    }
}

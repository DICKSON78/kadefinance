<?php

namespace App\Http\Controllers;

use App\Models\YearClosing;
use App\Services\YearEnd;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class YearClosingController extends Controller
{
    public function __construct(private readonly YearEnd $years) {}

    public function store(Request $request): RedirectResponse
    {
        abort_unless(Tenant::currentId() !== null, 404);
        $data = $request->validate(['year' => ['required', 'integer', 'between:2000,2100'], 'reserve' => ['nullable', 'numeric', 'between:0,100']]);
        try {
            $closing = $this->years->close(Tenant::institution(), (int) $data['year'], (float) ($data['reserve'] ?? 0), $request->user()->id);
        } catch (\DomainException $problem) {
            return back()->withErrors(['general' => $problem->getMessage()]);
        }

        return back()->with('success', "{$closing->year} is closed. TZS ".number_format(abs($closing->profit)).($closing->profit >= 0 ? ' of profit was kept.' : ' of loss was taken from kept earnings.'));
    }

    public function reopen(Request $request, YearClosing $closing): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];
        try {
            $this->years->reopen($closing, $reason, $request->user()->id);
        } catch (\DomainException $problem) {
            return back()->withErrors(['general' => $problem->getMessage()]);
        }

        return back()->with('success', "{$closing->year} is open again.");
    }
}

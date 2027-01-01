<?php

namespace App\Http\Controllers\Insurance;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Insurance\LossReport;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Losses customers wrote on their own page, waiting for somebody to register a claim. */
class LossReportController extends Controller
{
    public function index(Request $request): View
    {
        $status = in_array($request->query('status'), [LossReport::REGISTERED, LossReport::CLOSED, 'all'], true) ? $request->query('status') : LossReport::NEW;
        $counts = LossReport::query()->toBase()->selectRaw('status, COUNT(*) as number')->groupBy('status')->pluck('number', 'status');

        return view('insurer.claims.reported', [
            'status' => $status, 'counts' => $counts,
            'waiting' => (float) LossReport::where('status', LossReport::NEW)->sum('estimate'),
            'oldest' => LossReport::where('status', LossReport::NEW)->oldest()->value('created_at'),
            'reports' => LossReport::with('policy.customer', 'policy.product', 'item', 'claim', 'answerer')->when($status !== 'all', fn ($query) => $query->where('status', $status))->latest('id')->listing(),
        ]);
    }

    /** The customer reads the answer on their page. */
    public function close(Request $request, LossReport $report): RedirectResponse
    {
        abort_unless($report->status === LossReport::NEW, 409, 'This report was already answered.');
        $answer = $request->validate(['answer' => ['required', 'string', 'max:500']])['answer'];
        $report->update(['status' => LossReport::CLOSED, 'answer' => $answer, 'answered_by' => $request->user()->id, 'answered_at' => now()]);
        AuditLog::record('UPDATE', $report, $report->policy->policy_no, "A reported loss was not registered: {$answer}");

        return back()->with('success', 'Closed. The customer reads your answer on their page.');
    }
}

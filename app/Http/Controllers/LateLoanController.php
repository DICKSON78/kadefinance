<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Collection as FollowUp;
use App\Models\Loan;
use App\Models\RepaymentSchedule;
use App\Models\User;
use App\Services\CollectionCases;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\View\View;

/** Loans with a missed installment, and what staff did about each one. */
class LateLoanController extends Controller
{
    private const FILTERS = ['all', 'mine', 'due', 'not_contacted', 'broken', 'hardship'];

    public function index(Request $request): View
    {
        $show = in_array($request->query('show'), self::FILTERS, true) ? $request->query('show') : 'all';
        $late = fn ($query) => $query->where('balance', '>', 0)->whereDate('due_date', '<', today());

        $loans = Loan::whereIn('status', ['Disbursed', 'Active'])->whereHas('schedules', $late)
            ->when($request->filled('officer'), fn ($query) => $query->where('loan_officer_id', $request->integer('officer')))
            ->with(['client', 'loanOfficer', 'schedules' => $late, 'followUps', 'repayments', 'collectionCase.assignee'])->get()
            ->map(fn (Loan $loan): array => [
                'loan' => $loan,
                'amount' => (float) $loan->schedules->sum(fn (RepaymentSchedule $schedule) => $schedule->balance),
                'days' => (int) $loan->schedules->min('due_date')->diffInDays(today()),
                'last' => $loan->followUps->first(),
                'promise' => $loan->followUps->first()?->promiseState($loan->repayments),
                'case' => $loan->collectionCase,
            ])->sortByDesc('days')->values();

        return view('loans.late', [
            'show' => $show,
            'totals' => [
                'loans' => $loans->count(),
                'amount' => $loans->sum('amount'),
                'not_contacted' => $loans->whereNull('last')->count(),
                'broken' => $loans->where('promise', 'broken')->count(),
            ],
            'loans' => match ($show) {
                'not_contacted' => $loans->whereNull('last')->values(),
                'broken' => $loans->where('promise', 'broken')->values(),
                'mine' => $loans->filter(fn (array $row) => ($row['case']?->assigned_to ?? $row['loan']->loan_officer_id) === $request->user()->id)->values(),
                'due' => $loans->filter(fn (array $row) => $row['case']?->next_action_on?->lte(today()))->values(),
                'hardship' => $loans->filter(fn (array $row) => $row['case']?->status === 'Hardship')->values(),
                default => $loans,
            },
            'officers' => User::whereIn('id', Loan::whereNotNull('loan_officer_id')->select('loan_officer_id'))->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, Loan $loan, CollectionCases $cases): RedirectResponse
    {
        abort_unless(in_array($loan->status, ['Disbursed', 'Active'], true), 403, 'Only open loans are followed up.');

        $data = $request->validate([
            'strategy' => ['required', 'in:'.implode(',', FollowUp::WAYS)],
            'last_action_note' => ['required', 'string', 'max:500'],
            'outcome' => ['nullable', 'in:'.implode(',', FollowUp::OUTCOMES)],
            'next_action_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'promise_date' => ['nullable', 'required_with:promise_amount', 'date', 'after_or_equal:today'],
            'promise_amount' => ['nullable', 'required_with:promise_date', 'numeric', 'min:1'],
        ]);

        $late = $loan->schedules()->where('balance', '>', 0)->whereDate('due_date', '<', today())->orderBy('due_date')->get();
        $followUp = $loan->followUps()->create([
            ...Arr::except($data, 'next_action_on'),
            'client_id' => $loan->client_id,
            'institution_id' => $loan->institution_id,
            'collection_officer_id' => $request->user()->id,
            'days_overdue' => (int) ($late->first()?->due_date->diffInDays(today()) ?? 0),
            'total_overdue' => $late->sum('balance'),
            'last_action_date' => now(),
        ]);
        $cases->followed($followUp, $loan, $data['next_action_on'] ?? null);
        AuditLog::record('FOLLOW_UP', $followUp, $loan->loan_no, $data['strategy'].': '.$data['last_action_note']);

        return back()->with('success', 'Follow-up saved for '.$loan->loan_no.'.');
    }
}

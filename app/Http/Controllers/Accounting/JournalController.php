<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\BankReconciliation;
use App\Models\Coa;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class JournalController extends Controller
{
    public function index(Request $request)
    {
        $query = JournalEntry::with(['lines.coa', 'createdBy']);

        if ($request->filled('from')) {
            $query->whereDate('entry_date', '>=', $request->from);
        }
        if ($request->filled('to')) {
            $query->whereDate('entry_date', '<=', $request->to);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $journals = $query->orderByDesc('id')->paginate(20)->withQueryString();

        return view('accounting.journals.index', compact('journals'));
    }

    public function create()
    {
        $coas = Coa::where('is_active', true)->orderBy('code')->get();
        return view('accounting.journals.create', ['coas' => $coas]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'entry_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.coa_id' => ['required', 'exists:coas,id'],
            'lines.*.debit' => ['required', 'numeric', 'min:0'],
            'lines.*.credit' => ['required', 'numeric', 'min:0'],
            'lines.*.memo' => ['nullable', 'string'],
        ]);

        $totalDebit = array_sum(array_column($request->lines, 'debit'));
        $totalCredit = array_sum(array_column($request->lines, 'credit'));

        if (round($totalDebit, 0) !== round($totalCredit, 0)) {
            return back()->withErrors(['general' => 'Debit (TZS ' . number_format($totalDebit, 2) . ') does not match Credit (TZS ' . number_format($totalCredit, 2) . ')']);
        }

        $linesData = collect($request->lines)->filter(fn ($l) => $l['debit'] > 0 || $l['credit'] > 0);
        if ($linesData->count() < 2) {
            return back()->withErrors(['general' => 'An entry must have at least 2 lines.']);
        }

        DB::transaction(function () use ($request, $linesData) {
            $entry = JournalEntry::create([
                'journal_no' => 'JE-' . date('Y') . '-' . str_pad((JournalEntry::max('id') ?? 0) + 1, 5, '0', STR_PAD_LEFT),
                'entry_date' => $request->entry_date,
                'description' => $request->description,
                'status' => 'Draft',
                'created_by' => Auth::id(),
            ]);

            foreach ($linesData as $line) {
                JournalEntryLine::create([
                    'journal_id' => $entry->id,
                    'coa_id' => $line['coa_id'],
                    'debit' => $line['debit'],
                    'credit' => $line['credit'],
                    'memo' => $line['memo'] ?? null,
                ]);
            }
        });

        return redirect()->route('accounting.journals')
            ->with('success', 'Journal entry registered successfully.');
    }

    public function show(JournalEntry $journal)
    {
        $journal->load(['lines.coa', 'createdBy', 'approvedBy']);
        return view('accounting.journals.show', compact('journal'));
    }

    public function post(JournalEntry $journal)
    {
        abort_unless($journal->status === 'Draft', 403, 'The journal entry must be in Draft status.');

        $journal->update([
            'status' => 'Posted',
            'approved_by' => Auth::id(),
            'approved_at' => now(),
        ]);

        return back()->with('success', 'The journal entry has been posted successfully.');
    }

    public function void(Request $request, JournalEntry $journal)
    {
        abort_unless($journal->status === 'Posted', 403, 'The journal must be posted before it can be voided.');

        $request->validate(['reason' => ['required', 'string']]);

        $journal->update([
            'status' => 'Voided',
            'description' => $journal->description . ' [VOIDED: ' . $request->reason . ']',
        ]);

        return back()->with('info', 'The journal entry has been voided.');
    }

    public function trialBalance(Request $request)
    {
        $query = Coa::query()
            ->where('is_active', true)
            ->whereHas('journalLines', fn ($q) => $q->whereHas('journal', fn ($jq) => $jq->where('status', 'Posted')))
            ->withSum(['journalLines' => fn ($q) => $q->whereHas('journal', fn ($jq) => $jq->where('status', 'Posted'))], 'debit')
            ->withSum(['journalLines' => fn ($q) => $q->whereHas('journal', fn ($jq) => $jq->where('status', 'Posted'))], 'credit')
            ->orderBy('code');

        if ($request->filled('from')) {
            $query->whereHas('journalLines', fn ($q) => $q->whereHas('journal', fn ($jq) => $jq->whereDate('entry_date', '>=', $request->from)));
        }
        if ($request->filled('to')) {
            $query->whereHas('journalLines', fn ($q) => $q->whereHas('journal', fn ($jq) => $jq->whereDate('entry_date', '<=', $request->to)));
        }

        $accounts = $query->get()
            ->filter(fn ($a) => $a->journal_lines_sum_debit > 0 || $a->journal_lines_sum_credit > 0)
            ->values();

        $totalDebit = $accounts->sum('journal_lines_sum_debit');
        $totalCredit = $accounts->sum('journal_lines_sum_credit');

        return view('accounting.trial_balance', compact('accounts', 'totalDebit', 'totalCredit'));
    }

    public function incomeStatement(Request $request)
    {
        $from = $request->from ? \Carbon\Carbon::parse($request->from)->startOfDay() : now()->startOfYear();
        $to = $request->to ? \Carbon\Carbon::parse($request->to)->endOfDay() : now();

        $income = Coa::where('type', 'Income')
            ->where('is_active', true)
            ->withSum(['journalLines' => fn ($q) => $q->whereHas('journal', fn ($jq) => $jq->where('status', 'Posted')->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to))], 'credit')
            ->orderBy('code')
            ->get()
            ->filter(fn ($c) => $c->journal_lines_sum_credit > 0)
            ->values();

        $expenses = Coa::where('type', 'Expense')
            ->where('is_active', true)
            ->withSum(['journalLines' => fn ($q) => $q->whereHas('journal', fn ($jq) => $jq->where('status', 'Posted')->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $to))], 'debit')
            ->orderBy('code')
            ->get()
            ->filter(fn ($c) => $c->journal_lines_sum_debit > 0)
            ->values();

        $totalIncome = $income->sum('journal_lines_sum_credit');
        $totalExpenses = $expenses->sum('journal_lines_sum_debit');
        $netIncome = $totalIncome - $totalExpenses;

        return view('accounting.income_statement', compact('income', 'expenses', 'totalIncome', 'totalExpenses', 'netIncome', 'from', 'to'));
    }

    public function balanceSheet(Request $request)
    {
        $assets = Coa::where('type', 'Asset')
            ->where('is_active', true)
            ->withSum(['journalLines' => fn ($q) => $q->whereHas('journal', fn ($jq) => $jq->where('status', 'Posted'))], 'debit')
            ->withSum(['journalLines' => fn ($q) => $q->whereHas('journal', fn ($jq) => $jq->where('status', 'Posted'))], 'credit')
            ->orderBy('code')
            ->get()
            ->filter(fn ($c) => $c->journal_lines_sum_debit > 0 || $c->journal_lines_sum_credit > 0)
            ->values();

        $liabilities = Coa::where('type', 'Liability')
            ->where('is_active', true)
            ->withSum(['journalLines' => fn ($q) => $q->whereHas('journal', fn ($jq) => $jq->where('status', 'Posted'))], 'credit')
            ->orderBy('code')
            ->get()
            ->filter(fn ($c) => $c->journal_lines_sum_credit > 0)
            ->values();

        $equity = Coa::where('type', 'Equity')
            ->where('is_active', true)
            ->withSum(['journalLines' => fn ($q) => $q->whereHas('journal', fn ($jq) => $jq->where('status', 'Posted'))], 'credit')
            ->orderBy('code')
            ->get()
            ->filter(fn ($c) => $c->journal_lines_sum_credit > 0)
            ->values();

        $totalAssets = $assets->sum(fn ($a) => $a->journal_lines_sum_debit - $a->journal_lines_sum_credit);
        $totalLiabilities = $liabilities->sum('journal_lines_sum_credit');
        $totalEquity = $equity->sum('journal_lines_sum_credit');

        return view('accounting.balance_sheet', compact('assets', 'liabilities', 'equity', 'totalAssets', 'totalLiabilities', 'totalEquity'));
    }

    /**
     * General Ledger — per-account running balance (Akaunting step 3).
     */
    public function generalLedger(Request $request)
    {
        $accounts = Coa::where('is_active', true)->orderBy('code')->get();

        $from = $request->filled('from') ? $request->from : null;
        $to = $request->filled('to') ? $request->to : today()->toDateString();
        $coaId = $request->filled('coa_id') ? $request->integer('coa_id') : null;

        $allLines = JournalEntryLine::with(['coa', 'journal'])
            ->whereHas('journal', fn ($j) => $j->where('status', 'Posted')
                ->when($from, fn ($j2) => $j2->whereDate('entry_date', '>=', $from))
                ->when($to, fn ($j3) => $j3->whereDate('entry_date', '<=', $to)))
            ->when($coaId, fn ($q) => $q->where('coa_id', $coaId))
            ->orderByRaw('(SELECT entry_date FROM journal_entries je WHERE je.id = journal_entry_lines.journal_id), journal_id, id')
            ->get();

        $ids = $allLines->pluck('coa_id')->unique();
        $priors = $ids->isEmpty() ? collect() : JournalEntryLine::whereIn('coa_id', $ids)
            ->whereHas('journal', fn ($j) => $j->where('status', 'Posted')
                ->when($from, fn ($j2) => $j2->whereDate('entry_date', '<', $from)))
            ->get(['coa_id', 'debit', 'credit']);

        $groups = $allLines->groupBy('coa_id');
        $coas = collect();
        foreach ($groups as $cid => $lines) {
            $coa = $lines->first()->coa;
            $opening = $this->signedBalance($priors->where('coa_id', $cid), $coa->normal_balance);
            $rows = [];
            $running = $opening;
            foreach ($lines as $line) {
                $signed = $coa->normal_balance === 'Credit'
                    ? (float) $line->credit - (float) $line->debit
                    : (float) $line->debit - (float) $line->credit;
                $running += $signed;
                $rows[] = (object) [
                    'date' => $line->journal->entry_date->format('Y-m-d'),
                    'journal_no' => $line->journal->journal_no,
                    'memo' => $line->memo ?: $line->journal->description,
                    'debit' => (float) $line->debit,
                    'credit' => (float) $line->credit,
                    'running' => $running,
                ];
            }
            $coas->push((object) [
                'coa' => $coa,
                'opening' => $opening,
                'rows' => $rows,
                'closing' => $running,
            ]);
        }
        $coas = $coas->sortBy(fn ($c) => $c->coa->code)->values();

        if ($request->query('export') === 'csv') {
            $fh = fopen('php://temp', 'r+');
            fputcsv($fh, ['Date', 'Journal No', 'Account Code', 'Account Name', 'Memo', 'Debit', 'Credit', 'Balance']);
            foreach ($coas as $block) {
                foreach ($block->rows as $row) {
                    fputcsv($fh, [$row->date, $row->journal_no, $block->coa->code, $block->coa->name, $row->memo, number_format($row->debit, 2), number_format($row->credit, 2), number_format($row->running, 2)]);
                }
            }
            rewind($fh);
            $csv = stream_get_contents($fh);
            return response($csv, 200, [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="general-ledger-' . now()->format('Ymd') . '.csv"',
            ])->header('Content-Length', strlen($csv));
        }

        return view('accounting.general_ledger', compact('accounts', 'coas', 'from', 'to', 'coaId'));
    }

    /**
     * Cash Flow statement (Akaunting step): operating / investing / financing.
     */
    public function cashFlow(Request $request)
    {
        $from = $request->filled('from') ? $request->from : null;
        $to = $request->filled('to') ? $request->to : today()->toDateString();

        $cashAccounts = Coa::where('is_active', true)
            ->where(fn ($q) => $q->whereIn('code', ['1000', '1100'])
                ->orWhere(fn ($q2) => $q2->where('type', 'Asset')
                    ->where(fn ($q3) => $q3->where('name', 'like', '%Cash%')->orWhere('name', 'like', '%Bank%'))))
            ->pluck('id');

        $entries = JournalEntry::with(['lines' => fn ($q) => $q->with('coa')])
            ->where('status', 'Posted')
            ->when($from, fn ($q2) => $q2->whereDate('entry_date', '>=', $from))
            ->when($to, fn ($q3) => $q3->whereDate('entry_date', '<=', $to))
            ->whereHas('lines', fn ($q4) => $q4->whereIn('coa_id', $cashAccounts))
            ->orderBy('entry_date')
            ->get();

        $opening = 0.0;
        if ($from) {
            $opening = (float) JournalEntryLine::whereIn('coa_id', $cashAccounts)
                ->whereHas('journal', fn ($j) => $j->where('status', 'Posted')->whereDate('entry_date', '<', $from))
                ->sum(DB::raw('debit - credit'));
        }

        $sections = ['Operating' => [], 'Investing' => [], 'Financing' => []];
        foreach ($entries as $entry) {
            $cashLines = $entry->lines->whereIn('coa_id', $cashAccounts);
            $motion = (float) $cashLines->sum(fn ($l) => $l->debit - $l->credit);
            $offsets = $entry->lines->whereNotIn('coa_id', $cashAccounts);

            $weights = ['Operating' => 0.0, 'Investing' => 0.0, 'Financing' => 0.0];
            foreach ($offsets as $line) {
                $code = $line->coa?->code ?? '';
                $amount = abs((float) $line->credit - (float) $line->debit);
                $weights[$this->flowSection($code)] += $amount;
            }
            $section = array_keys($weights, max($weights))[0] ?? 'Operating';

            $sections[$section][] = (object) [
                'date' => $entry->entry_date->format('Y-m-d'),
                'journal_no' => $entry->journal_no,
                'description' => $entry->description,
                'amount' => $motion,
            ];
        }

        foreach ($sections as $s => $rows) {
            $sections[$s . 'Total'] = collect($rows)->sum('amount');
        }
        $net = $sections['OperatingTotal'] + $sections['InvestingTotal'] + $sections['FinancingTotal'];
        $closing = $opening + $net;

        return view('accounting.cash_flow', compact('sections', 'opening', 'net', 'closing', 'from', 'to'));
    }

    /**
     * Bank & Cash Reconciliation (Akaunting-style).
     */
    public function reconciliationIndex()
    {
        $recons = BankReconciliation::with('coa')->orderByDesc('started_at')->orderByDesc('id')->get();

        $reconciledTotal = $recons->where('reconciled', true)->sum('closing_balance');
        $inProgressTotal = $recons->where('reconciled', false)->sum('closing_balance');

        return view('accounting.reconciliation.index', compact('recons', 'reconciledTotal', 'inProgressTotal'));
    }

    public function reconciliation(Request $request)
    {
        $accounts = $this->reconAccounts();

        $coaId = $request->filled('coa_id') ? $request->integer('coa_id') : ($accounts->first()?->id ?? null);
        $startedAt = $request->filled('started_at') ? $request->started_at : now()->startOfMonth()->toDateString();
        $endedAt = $request->filled('ended_at') ? $request->ended_at : now()->toDateString();
        $closing = $request->filled('closing_balance') ? $request->float('closing_balance') : 0;

        $opening = $this->accountOpeningBalance($coaId, $startedAt);
        $items = $this->reconItems($coaId, $startedAt, $endedAt);

        $clearedIds = $request->filled('cleared') ? $request->input('cleared') : [];
        $clearedAmount = $items->whereIn('id', $clearedIds)->sum(fn ($l) => $l->debit - $l->credit);
        $difference = $closing - $clearedAmount;

        return view('accounting.reconciliation.form', compact(
            'accounts', 'coaId', 'startedAt', 'endedAt', 'closing', 'opening',
            'items', 'clearedIds', 'clearedAmount', 'difference'
        ))->with('recon', null);
    }

    public function reconciliationStore(Request $request)
    {
        $request->validate([
            'coa_id' => ['required', 'integer', 'exists:coas,id'],
            'started_at' => ['required', 'date'],
            'ended_at' => ['required', 'date', 'after_or_equal:started_at'],
            'closing_balance' => ['required', 'numeric', 'min:0'],
            'reconciled' => ['nullable'],
        ]);

        $data = $this->reconcileData($request);

        BankReconciliation::create(array_merge($data, [
            'institution_id' => Auth::user()->institution_id,
            'prepared_by' => Auth::id(),
        ]));

        return redirect()->route('accounting.reconciliation.index')
            ->with('success', 'Reconciliation for ' . $data['started_at'] . ' to ' . $data['ended_at'] . ' has been saved.');
    }

    public function reconciliationEdit(BankReconciliation $recon)
    {
        $accounts = $this->reconAccounts();

        $coaId = $recon->coa_id;
        $startedAt = $recon->started_at->toDateString();
        $endedAt = $recon->ended_at->toDateString();
        $closing = $recon->closing_balance;

        $opening = $this->accountOpeningBalance($coaId, $startedAt);
        $items = $this->reconItems($coaId, $startedAt, $endedAt);

        $clearedIds = collect($recon->transactions ?? [])->map(fn ($id) => (int) $id)->all();
        $clearedAmount = $items->whereIn('id', $clearedIds)->sum(fn ($l) => $l->debit - $l->credit);
        $difference = $closing - $clearedAmount;

        return view('accounting.reconciliation.form', compact(
            'accounts', 'coaId', 'startedAt', 'endedAt', 'closing', 'opening',
            'items', 'clearedIds', 'clearedAmount', 'difference'
        ))->with('recon', $recon);
    }

    public function reconciliationUpdate(BankReconciliation $recon, Request $request)
    {
        $request->validate([
            'coa_id' => ['required', 'integer', 'exists:coas,id'],
            'started_at' => ['required', 'date'],
            'ended_at' => ['required', 'date', 'after_or_equal:started_at'],
            'closing_balance' => ['required', 'numeric', 'min:0'],
            'reconciled' => ['nullable'],
        ]);

        $recon->update($this->reconcileData($request));

        return redirect()->route('accounting.reconciliation.index')
            ->with('success', 'Reconciliation updated.');
    }

    public function reconciliationDestroy(BankReconciliation $recon)
    {
        $recon->delete();

        return redirect()->route('accounting.reconciliation.index')->with('success', 'Reconciliation deleted.');
    }

    private function reconcileData(Request $request): array
    {
        $coaId = $request->integer('coa_id');
        $startedAt = $request->started_at;
        $endedAt = $request->ended_at;
        $closing = $request->float('closing_balance');

        $opening = $this->accountOpeningBalance($coaId, $startedAt);
        $items = $this->reconItems($coaId, $startedAt, $endedAt);

        $cleared = $request->input('cleared', []);
        $clearedAmount = $items->whereIn('id', $cleared)->sum(fn ($l) => $l->debit - $l->credit);
        $difference = round($closing - $clearedAmount, 2);
        $reconciled = $request->boolean('reconciled') || abs($difference) < 0.01;

        return [
            'coa_id' => $coaId,
            'started_at' => $startedAt,
            'ended_at' => $endedAt,
            'opening_balance' => round($opening, 2),
            'cleared_amount' => round($clearedAmount, 2),
            'closing_balance' => $closing,
            'difference' => $difference,
            'transactions' => $cleared,
            'reconciled' => $reconciled,
        ];
    }

    private function reconAccounts()
    {
        return Coa::where('is_active', true)->where('type', 'Asset')
            ->where(fn ($q) => $q->whereIn('code', ['1000', '1100'])
                ->orWhere(fn ($q2) => $q2->where('name', 'like', '%Cash%')->orWhere('name', 'like', '%Bank%')))
            ->orderBy('code')->get();
    }

    private function accountOpeningBalance(?int $coaId, string $startedAt): float
    {
        if (! $coaId) {
            return 0;
        }
        return (float) JournalEntryLine::where('coa_id', $coaId)
            ->whereHas('journal', fn ($j) => $j->where('status', 'Posted')->whereDate('entry_date', '<', $startedAt))
            ->get()
            ->sum(fn ($l) => $l->debit - $l->credit);
    }

    private function reconItems(?int $coaId, string $startedAt, string $endedAt)
    {
        if (! $coaId) {
            return collect();
        }
        return JournalEntryLine::with(['journal', 'coa'])
            ->where('coa_id', $coaId)
            ->whereHas('journal', fn ($j) => $j->where('status', 'Posted')->whereBetween('entry_date', [$startedAt, $endedAt]))
            ->orderByRaw('(SELECT entry_date FROM journal_entries je WHERE je.id = journal_entry_lines.journal_id), journal_id, id')
            ->get();
    }

    private function signedBalance($lines, string $normalBalance): float
    {
        $d = (float) collect($lines)->sum('debit');
        $c = (float) collect($lines)->sum('credit');
        return $normalBalance === 'Credit' ? $c - $d : $d - $c;
    }

    private function flowSection(string $code): string
    {
        if (preg_match('/^4/', $code) || preg_match('/^5/', $code)) {
            return 'Operating';
        }
        if (preg_match('/^1[5-9]/', $code)) {
            return 'Investing';
        }
        if (preg_match('/^3/', $code) || preg_match('/^27/', $code)) {
            return 'Financing';
        }
        return 'Operating';
    }
}
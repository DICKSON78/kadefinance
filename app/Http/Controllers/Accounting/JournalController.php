<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\BankReconciliation;
use App\Models\Branch;
use App\Models\Coa;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Services\JournalPoster;
use App\Services\ListCards;
use App\Services\YearEnd;
use App\Support\Csv;
use App\Support\ReportPeriod;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class JournalController extends Controller
{
    public function index(Request $request)
    {
        $query = JournalEntry::withSum('lines', 'debit')->withCount('lines');

        if ($request->filled('from')) {
            $query->whereDate('entry_date', '>=', $request->from);
        }
        if ($request->filled('to')) {
            $query->whereDate('entry_date', '<=', $request->to);
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $query->where(fn ($found) => $found->where('journal_no', 'like', "%{$request->search}%")->orWhere('description', 'like', "%{$request->search}%"));
        }

        return view('accounting.journals.index', ['cards' => app(ListCards::class)->journals(),
            'journals' => $query->orderByDesc('entry_date')->orderByDesc('id')->listing(search: false),
            'counts' => JournalEntry::selectRaw('status, COUNT(*) as entries')->groupBy('status')->pluck('entries', 'status'),
        ]);
    }

    public function create(): View
    {
        return view('accounting.journals.create', ['coas' => Coa::where('is_active', true)->orderBy('code')->get(), 'branches' => Branch::orderBy('name')->get(['id', 'name']), 'journal' => new JournalEntry]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->write($request, new JournalEntry(['status' => 'Draft', 'created_by' => Auth::id()]));

        return redirect()->route('accounting.journals')
            ->with('success', 'Journal entry registered successfully.');
    }

    public function edit(JournalEntry $journal): View
    {
        $this->ensureOwnDraft($journal);

        return view('accounting.journals.create', [
            'journal' => $journal->load('lines'),
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'coas' => Coa::where('is_active', true)->orWhereIn('id', $journal->lines->pluck('coa_id'))->orderBy('code')->get(),
        ]);
    }

    public function update(Request $request, JournalEntry $journal): RedirectResponse
    {
        $this->ensureOwnDraft($journal);
        $this->write($request, $journal);
        AuditLog::record('UPDATE', $journal, $journal->journal_no, 'Draft journal changed: '.$journal->journal_no);

        return redirect()->route('accounting.journals.show', $journal)->with('success', 'Draft saved.');
    }

    /** What reached the books is voided, and what the system wrote is corrected where it came from. */
    private function ensureOwnDraft(JournalEntry $journal): void
    {
        abort_unless($journal->status === 'Draft' && $journal->reference_type === null, 403, 'Only a draft you wrote can be changed.');
    }

    private function write(Request $request, JournalEntry $journal): void
    {
        $data = $request->validate([
            'entry_date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:255'],
            'branch_id' => ['nullable', Tenant::exists('branches')],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.coa_id' => ['required', Tenant::exists('coas')],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.memo' => ['nullable', 'string', 'max:255'],
        ]);

        $lines = collect($data['lines'])->map(fn (array $line) => [
            'coa_id' => $line['coa_id'], 'debit' => (float) ($line['debit'] ?? 0), 'credit' => (float) ($line['credit'] ?? 0), 'memo' => $line['memo'] ?? null,
        ]);
        $debit = $lines->sum('debit');
        $credit = $lines->sum('credit');
        if (round($debit, 2) !== round($credit, 2)) {
            throw ValidationException::withMessages(['general' => 'Debit (TZS '.number_format($debit, 2).') does not match Credit (TZS '.number_format($credit, 2).')']);
        }

        $lines = $lines->filter(fn (array $line) => $line['debit'] > 0 || $line['credit'] > 0);
        if ($lines->count() < 2) {
            throw ValidationException::withMessages(['general' => 'An entry must have at least 2 lines.']);
        }

        DB::transaction(function () use ($journal, $data, $lines): void {
            if ($journal->exists) {
                // Someone may have posted it while this form was open.
                $this->ensureOwnDraft(JournalEntry::lockForUpdate()->findOrFail($journal->id));
                $journal->lines()->delete();
            } else {
                $journal->journal_no = 'JE-'.date('Y').'-'.str_pad((JournalEntry::withoutGlobalScopes()->max('id') ?? 0) + 1, 5, '0', STR_PAD_LEFT);
            }
            $journal->fill(['entry_date' => $data['entry_date'], 'description' => $data['description'], 'branch_id' => $data['branch_id'] ?? null])->save();
            $lines->each(fn (array $line) => JournalEntryLine::create(['journal_id' => $journal->id, ...$line]));
        });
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

        if (in_array($journal->reference_type, JournalPoster::AUTOMATIC_TYPES, true)) {
            return back()->withErrors(['general' => 'This journal was posted by a loan or deposit movement. Correct that movement (for a repayment, reverse it on the loan page) so that both records stay equal.']);
        }

        $journal->update([
            'status' => 'Voided',
            'description' => $journal->description.' [VOIDED: '.$request->reason.']',
        ]);

        return back()->with('info', 'The journal entry has been voided.');
    }

    public function trialBalance(Request $request): View
    {
        [$from, $to] = $this->dates($request);

        // The dates limit the movements that are added up, not only which accounts are listed.
        $branch = $this->branch($request);
        $accounts = $this->movements($from, $to, $branch?->id)->orderBy('code')->get()
            ->filter(fn (Coa $account) => $account->debits > 0 || $account->credits > 0)
            ->values();

        return view('accounting.trial_balance', [
            'accounts' => $accounts,
            'totalDebit' => (float) $accounts->sum('debits'),
            'totalCredit' => (float) $accounts->sum('credits'),
            'branch' => $branch,
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'from' => $from,
            'to' => $to,
        ]);
    }

    public function incomeStatement(Request $request): View
    {
        $period = ReportPeriod::fromRequest($request, 'year');
        $before = $period->previous();
        $now = $this->results($period->query()['from'], $period->query()['to']);
        $earlier = $this->results($before->query()['from'], $before->query()['to']);

        return view('accounting.income_statement', [
            'period' => $period,
            'before' => $before,
            // Every account used in either period, so that both columns add up.
            'accounts' => $now->union($earlier)->sortBy('code')->groupBy('type'),
            'now' => $now,
            'earlier' => $earlier,
            'totalIncome' => $now->where('type', 'Income')->sum('balance'),
            'totalExpenses' => $now->where('type', 'Expense')->sum('balance'),
        ]);
    }

    /** @return Collection<int, Coa> Income and expense accounts by id, each with its result for the dates. */
    private function results(string $from, string $to, bool $withClosing = false): Collection
    {
        // Net of both sides, so a reversed payment also takes its income back.
        return $this->movements($from, $to, without: $withClosing ? [] : YearEnd::TYPES)->whereIn('type', ['Income', 'Expense'])->get()
            ->each(function (Coa $account): void {
                $net = round($account->credits - $account->debits, 2);
                $account->balance = $account->type === 'Income' ? $net : -$net;
            })
            ->filter(fn (Coa $account) => $account->balance != 0)->keyBy('id');
    }

    public function balanceSheet(Request $request): View
    {
        $request->validate(['to' => ['nullable', 'date_format:Y-m-d']]);
        $date = $request->filled('to') ? CarbonImmutable::parse($request->to) : CarbonImmutable::today();
        $yearBefore = $date->subYear()->endOfYear()->startOfDay();
        $now = $this->position($date);
        $earlier = $this->position($yearBefore);

        return view('accounting.balance_sheet', [
            'date' => $date,
            'yearBefore' => $yearBefore,
            'accounts' => $now['accounts']->union($earlier['accounts'])->sortBy('code')->groupBy('type'),
            'now' => $now,
            'earlier' => $earlier,
            'totalAssets' => $now['Asset'],
            'totalLiabilities' => $now['Liability'],
            'totalEquity' => $now['Equity'],
        ]);
    }

    /** @return array<string, mixed> What is owned and owed at the end of a day, each account on the side its type normally has. */
    private function position(CarbonImmutable $date): array
    {
        $accounts = $this->movements(null, $date->toDateString())->get()
            ->each(function (Coa $account): void {
                $net = round($account->debits - $account->credits, 2);
                $account->balance = in_array($account->type, ['Asset', 'Expense'], true) ? $net : -$net;
            })
            ->filter(fn (Coa $account) => $account->balance != 0)->keyBy('id');

        // Profit not yet closed to retained earnings belongs to equity.
        $earnings = $accounts->where('type', 'Income')->sum('balance') - $accounts->where('type', 'Expense')->sum('balance');

        // Each new year starts from zero, and the profit of years that were not closed yet is shown as kept earnings.
        $thisYear = $this->results($date->startOfYear()->toDateString(), $date->toDateString(), withClosing: true);
        $thisYear = $thisYear->where('type', 'Income')->sum('balance') - $thisYear->where('type', 'Expense')->sum('balance');

        return [
            'accounts' => $accounts->whereIn('type', ['Asset', 'Liability', 'Equity']),
            'earnings' => $earnings,
            'thisYear' => $thisYear,
            'Asset' => $accounts->where('type', 'Asset')->sum('balance'),
            'Liability' => $accounts->where('type', 'Liability')->sum('balance'),
            'Equity' => $accounts->where('type', 'Equity')->sum('balance') + $earnings,
        ];
    }

    /** Every account with its balances, or the lines of one account with a running balance. */
    public function generalLedger(Request $request): View|StreamedResponse
    {
        [$from, $to] = $this->dates($request);
        $to ??= today()->toDateString();
        $before = $from ? $this->movements(null, CarbonImmutable::parse($from)->subDay()->toDateString())->get()->keyBy('id') : collect();

        $accounts = $this->movements($from, $to)->orderBy('code')->get()
            ->each(function (Coa $account) use ($before): void {
                $side = $account->normal_balance === 'Credit' ? -1 : 1;
                $earlier = $before->get($account->id);
                $account->opening = $side * round(($earlier?->debits ?? 0) - ($earlier?->credits ?? 0), 2);
                $account->closing = round($account->opening + $side * ($account->debits - $account->credits), 2);
            });
        $account = $request->filled('coa_id') ? $accounts->firstWhere('id', $request->integer('coa_id')) ?? abort(404) : null;

        if ($request->query('export') === 'csv') {
            return $this->ledgerCsv($account ? collect([$account]) : $accounts, $from, $to);
        }

        return view('accounting.general_ledger', [
            'accounts' => $accounts->filter(fn (Coa $row) => $row->opening != 0 || $row->debits > 0 || $row->credits > 0)->values(),
            'allAccounts' => $accounts,
            'account' => $account,
            'lines' => $account ? $this->ledgerLines($account, $from, $to) : collect(),
            'from' => $from,
            'to' => $to,
        ]);
    }

    /** @return Collection<int, JournalEntryLine> Posted lines of an account, each with the balance after it. */
    private function ledgerLines(Coa $account, ?string $from, string $to): Collection
    {
        $side = $account->normal_balance === 'Credit' ? -1 : 1;
        $running = $account->opening;

        return JournalEntryLine::with('journal')->where('coa_id', $account->id)
            ->whereHas('journal', fn ($journal) => $this->posted($journal, $from, $to))
            ->get()->sortBy([fn ($a, $b) => [$a->journal->entry_date, $a->id] <=> [$b->journal->entry_date, $b->id]])->values()
            ->each(function (JournalEntryLine $line) use (&$running, $side): void {
                $line->running = $running = round($running + $side * ($line->debit - $line->credit), 2);
            });
    }

    private function ledgerCsv(Collection $accounts, ?string $from, string $to): StreamedResponse
    {
        return response()->streamDownload(function () use ($accounts, $from, $to): void {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Date', 'Journal No', 'Account Code', 'Account Name', 'Memo', 'Debit', 'Credit', 'Balance']);
            foreach ($accounts as $account) {
                foreach ($this->ledgerLines($account, $from, $to) as $line) {
                    fputcsv($file, [
                        $line->journal->entry_date->format('Y-m-d'), $line->journal->journal_no, $account->code, $account->name,
                        $line->memo ?: $line->journal->description,
                        number_format($line->debit, 2, '.', ''), number_format($line->credit, 2, '.', ''), number_format($line->running, 2, '.', ''),
                    ]);
                }
            }
            fclose($file);
        }, 'general-ledger-'.$to.'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Cash in and out, grouped by what the money was for. */
    public function cashFlow(Request $request): View
    {
        $period = ReportPeriod::fromRequest($request, 'year');
        ['from' => $from, 'to' => $to] = $period->query();
        $cash = $this->cashAccounts()->pluck('id');

        $opening = (float) JournalEntryLine::whereIn('coa_id', $cash)
            ->whereHas('journal', fn ($journal) => $journal->where('status', 'Posted')->whereDate('entry_date', '<', $from))
            ->sum(DB::raw('debit - credit'));

        // The other side of each cash journal says what the money was for. Those lines add up to the
        // movement in cash, and money moved between two cash accounts leaves nothing to show.
        $sections = JournalEntryLine::with('coa')->whereNotIn('coa_id', $cash)
            ->whereHas('journal', fn ($journal) => $this->posted($journal, $from, $to)->whereHas('lines', fn ($line) => $line->whereIn('coa_id', $cash)))
            ->selectRaw('coa_id, SUM(credit) as money_in, SUM(debit) as money_out')->groupBy('coa_id')->get()
            ->sortBy('coa.code')->groupBy(fn (JournalEntryLine $line) => $this->flowSection($line->coa->code));
        $net = (float) $sections->flatten()->sum(fn ($line) => $line->money_in - $line->money_out);

        return view('accounting.cash_flow', [
            'period' => $period,
            'sections' => $sections,
            'opening' => $opening,
            'net' => $net,
            'closing' => $opening + $net,
        ]);
    }

    public function reconciliationIndex(): View
    {
        $recons = BankReconciliation::with('coa')->orderByDesc('ended_at')->orderByDesc('id')->get();

        return view('accounting.reconciliation.index', [
            'recons' => $recons,
            'accounts' => $this->cashAccounts()->map(fn (Coa $account) => [
                'account' => $account,
                'balance' => $this->accountOpeningBalance($account->id, today()->addDay()->toDateString()),
                'last' => $recons->where('coa_id', $account->id)->firstWhere('reconciled', true),
            ])->filter(fn (array $row) => $row['balance'] != 0 || $row['last'])->values(),
        ]);
    }

    public function reconciliation(Request $request): View
    {
        $request->validate(['started_at' => ['nullable', 'date'], 'ended_at' => ['nullable', 'date', 'after_or_equal:started_at']]);

        return $this->reconciliationForm(
            null,
            $request->integer('coa_id') ?: $this->cashAccounts()->first()?->id,
            $request->started_at ?? now()->startOfMonth()->toDateString(),
            $request->ended_at ?? today()->toDateString(),
        );
    }

    private function reconciliationForm(?BankReconciliation $recon, ?int $coaId, string $startedAt, string $endedAt): View
    {
        $items = $this->reconItems($coaId, $startedAt, $endedAt);

        return view('accounting.reconciliation.form', [
            'recon' => $recon,
            'accounts' => $this->cashAccounts(),
            'coaId' => $coaId,
            'startedAt' => $startedAt,
            'endedAt' => $endedAt,
            'opening' => $this->accountOpeningBalance($coaId, $startedAt),
            'items' => $items,
            'clearedIds' => $recon ? $items->pluck('id')->intersect($recon->transactions ?? [])->values() : collect(),
        ]);
    }

    public function reconciliationStore(Request $request): RedirectResponse
    {
        $data = $this->reconcileData($request);
        BankReconciliation::create([...$data, 'institution_id' => Auth::user()->institution_id, 'prepared_by' => Auth::id()]);

        return redirect()->route('accounting.reconciliation.index')
            ->with('success', $data['reconciled'] ? 'Reconciled. The books agree with the statement.' : 'Saved. A difference of '.number_format($data['difference'], 2).' is still open.');
    }

    public function reconciliationEdit(BankReconciliation $recon): View
    {
        return $this->reconciliationForm($recon, $recon->coa_id, $recon->started_at->toDateString(), $recon->ended_at->toDateString());
    }

    public function reconciliationUpdate(BankReconciliation $recon, Request $request): RedirectResponse
    {
        $recon->update($this->reconcileData($request));

        return redirect()->route('accounting.reconciliation.index')->with('success', 'Reconciliation updated.');
    }

    public function reconciliationDestroy(BankReconciliation $recon)
    {
        $recon->delete();

        return redirect()->route('accounting.reconciliation.index')->with('success', 'Reconciliation deleted.');
    }

    /** @return array<string, mixed> */
    private function reconcileData(Request $request): array
    {
        $data = $request->validate([
            'coa_id' => ['required', 'integer', Tenant::exists('coas')],
            'started_at' => ['required', 'date'],
            'ended_at' => ['required', 'date', 'after_or_equal:started_at'],
            'closing_balance' => ['required', 'numeric'],
            'cleared' => ['nullable', 'array'],
            'cleared.*' => ['integer'],
        ]);

        $opening = $this->accountOpeningBalance((int) $data['coa_id'], $data['started_at']);
        $cleared = $this->reconItems((int) $data['coa_id'], $data['started_at'], $data['ended_at'])->whereIn('id', $data['cleared'] ?? []);
        $clearedAmount = (float) $cleared->sum(fn ($line) => $line->debit - $line->credit);
        $difference = round($data['closing_balance'] - $opening - $clearedAmount, 2);

        return [
            'coa_id' => $data['coa_id'],
            'started_at' => $data['started_at'],
            'ended_at' => $data['ended_at'],
            'opening_balance' => round($opening, 2),
            'cleared_amount' => round($clearedAmount, 2),
            'closing_balance' => $data['closing_balance'],
            'difference' => $difference,
            'transactions' => $cleared->pluck('id')->all(),
            // Only equal figures count as reconciled, whoever prepares them.
            'reconciled' => abs($difference) < 0.01,
        ];
    }

    /** Where money is kept: cash, bank and mobile money. */
    private function cashAccounts(): Collection
    {
        return Coa::where('is_active', true)->where('type', 'Asset')
            ->where(fn ($query) => $query->whereIn('code', ['1000', '1100', '1200', '1300', '1400'])
                ->orWhere('name', 'like', '%Cash%')->orWhere('name', 'like', '%Bank%'))
            ->orderBy('code')->get();
    }

    /** @return array{?string, ?string} The optional dates of a report. */
    private function dates(Request $request): array
    {
        $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);

        return [$request->filled('from') ? $request->from : null, $request->filled('to') ? $request->to : null];
    }

    private function posted(Builder $journals, ?string $from, ?string $to): Builder
    {
        return $journals->where('status', 'Posted')
            ->when($from, fn ($query) => $query->whereDate('entry_date', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('entry_date', '<=', $to));
    }

    private function branch(Request $request): ?Branch
    {
        return $request->filled('branch') ? Branch::findOrFail($request->integer('branch')) : null;
    }

    /** What was posted to each account on each day or in each month, for a larger ledger elsewhere. */
    public function totals(Request $request): View|StreamedResponse
    {
        $period = ReportPeriod::fromRequest($request);
        $branch = $this->branch($request);
        $byMonth = $request->query('by') === 'month';
        $rows = JournalEntryLine::query()->whereHas('coa')->toBase()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_id')->join('coas', 'coas.id', '=', 'journal_entry_lines.coa_id')->leftJoin('branches', 'branches.id', '=', 'journal_entries.branch_id')
            ->where('journal_entries.status', 'Posted')->whereDate('journal_entries.entry_date', '>=', $period->start)->whereDate('journal_entries.entry_date', '<=', $period->end)
            ->when($branch, fn ($query) => $query->where('journal_entries.branch_id', $branch->id))
            ->groupBy('journal_entries.entry_date', 'branches.name', 'coas.code', 'coas.name')
            ->selectRaw('journal_entries.entry_date as day, branches.name as branch, coas.code, coas.name, SUM(debit) as debit, SUM(credit) as credit, COUNT(*) as entries')->get()
            ->groupBy(fn ($row) => substr((string) $row->day, 0, $byMonth ? 7 : 10).'|'.$row->branch.'|'.$row->code)
            ->map(fn (Collection $same, string $key) => ['when' => strtok($key, '|'), 'branch' => $same[0]->branch ?? '', 'code' => $same[0]->code, 'name' => $same[0]->name, 'debit' => round((float) $same->sum('debit'), 2), 'credit' => round((float) $same->sum('credit'), 2), 'entries' => (int) $same->sum('entries')])
            ->sortBy([['when', 'asc'], ['branch', 'asc'], ['code', 'asc']])->values();

        if ($request->query('export') === 'csv') {
            return Csv::download('journal-totals-'.$period->end->toDateString().'.csv', [['When', 'Branch', 'Code', 'Account', 'Debit', 'Credit', 'Lines'], ...$rows->map(fn (array $row) => array_values($row))]);
        }

        return view('accounting.journal_totals', ['period' => $period, 'rows' => $rows, 'branch' => $branch, 'branches' => Branch::orderBy('name')->get(['id', 'name']), 'byMonth' => $byMonth]);
    }

    /**
     * Accounts with what was posted to each side between the dates, as `debits` and `credits`.
     *
     * @param  list<string>  $without  Kinds of journals to leave out.
     */
    private function movements(?string $from, ?string $to, ?int $branchId = null, array $without = []): Builder
    {
        $lines = fn ($query) => $query->whereHas('journal', fn ($journal) => $this->posted($journal, $from, $to)->when($without, fn ($journal) => $journal->where(fn ($kind) => $kind->whereNull('reference_type')->orWhereNotIn('reference_type', $without)))->when($branchId, fn ($journal) => $journal->where('branch_id', $branchId)));

        return Coa::withSum(['journalLines as debits' => $lines], 'debit')->withSum(['journalLines as credits' => $lines], 'credit');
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

    /**
     * Lending and deposits are the everyday business of a lender, so they are operating cash
     * flows (IAS 7, paragraph 15). Investing is equipment; financing is capital and bank loans.
     */
    private function flowSection(string $code): string
    {
        return match (true) {
            str_starts_with($code, '17'), str_starts_with($code, '18') => 'Investing',
            str_starts_with($code, '3'), str_starts_with($code, '26') => 'Financing',
            default => 'Operating',
        };
    }
}

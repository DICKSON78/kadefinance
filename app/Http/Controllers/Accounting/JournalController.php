<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Models\Coa;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Services\ControlAccounts;
use App\Services\ListCards;
use App\Services\ManualJournals;
use App\Services\MoneyAccounts;
use App\Services\Statements;
use App\Support\Csv;
use App\Support\ReportPeriod;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class JournalController extends Controller
{
    public function __construct(private readonly ManualJournals $journals, private readonly ControlAccounts $control, private readonly Statements $statements) {}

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
        return view('accounting.journals.create', ['coas' => $this->choices(), 'branches' => Branch::orderBy('name')->get(['id', 'name']), 'journal' => new JournalEntry]);
    }

    public function store(Request $request): RedirectResponse
    {
        $this->write($request, new JournalEntry(['status' => 'Draft', 'created_by' => Auth::id()]));

        return redirect()->route('accounting.journals')
            ->with('success', 'Journal entry registered successfully.');
    }

    public function edit(JournalEntry $journal): View
    {
        ManualJournals::ensureOwnDraft($journal);

        return view('accounting.journals.create', [
            'journal' => $journal->load('lines'),
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'coas' => $this->choices(),
        ]);
    }

    public function update(Request $request, JournalEntry $journal): RedirectResponse
    {
        ManualJournals::ensureOwnDraft($journal);
        $this->write($request, $journal);

        return redirect()->route('accounting.journals.show', $journal)->with('success', 'Draft saved.');
    }

    /** @return Collection<int, Coa> Accounts that may be written on by hand. */
    private function choices(): Collection
    {
        return Coa::where('is_active', true)->whereNotIn('id', $this->control->ids(Tenant::require()))->orderBy('code')->get();
    }

    private function write(Request $request, JournalEntry $journal): void
    {
        $data = $request->validate([
            'entry_date' => ['required', 'date', 'before_or_equal:today'],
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

        $this->journals->write($journal, $data, $lines);
    }

    public function show(JournalEntry $journal)
    {
        $journal->load(['lines.coa', 'createdBy', 'approvedBy', 'voidedBy']);

        return view('accounting.journals.show', compact('journal'));
    }

    public function post(Request $request, JournalEntry $journal): RedirectResponse
    {
        $this->journals->post($journal, $request->user());

        return back()->with('success', 'The journal entry has been posted successfully.');
    }

    public function void(Request $request, JournalEntry $journal): RedirectResponse
    {
        $this->journals->void($journal, $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'], $request->user());

        return back()->with('info', 'The journal entry has been voided.');
    }

    /** Every account with its balances, or the lines of one account with a running balance. */
    public function generalLedger(Request $request): View|StreamedResponse
    {
        [$from, $to] = $this->dates($request);
        $to ??= today()->toDateString();
        $branch = $this->branch($request);
        $before = $from ? $this->statements->movements(null, CarbonImmutable::parse($from)->subDay()->toDateString(), $branch?->id)->get()->keyBy('id') : collect();

        $accounts = $this->statements->movements($from, $to, $branch?->id)->orderBy('code')->get()
            ->each(function (Coa $account) use ($before): void {
                $side = $account->normal_balance === 'Credit' ? -1 : 1;
                $earlier = $before->get($account->id);
                $account->opening = $side * round(($earlier?->debits ?? 0) - ($earlier?->credits ?? 0), 2);
                $account->closing = round($account->opening + $side * ($account->debits - $account->credits), 2);
            });
        $account = $request->filled('coa_id') ? $accounts->firstWhere('id', $request->integer('coa_id')) ?? abort(404) : null;

        if ($request->query('export') === 'csv') {
            return $this->ledgerCsv($account ? collect([$account]) : $accounts, $from, $to, $branch);
        }

        return view('accounting.general_ledger', [
            'accounts' => $accounts->filter(fn (Coa $row) => $row->opening != 0 || $row->debits > 0 || $row->credits > 0)->values(),
            'allAccounts' => $accounts,
            'account' => $account,
            'lines' => $account ? $this->ledgerLines($account, $from, $to, $branch) : collect(),
            'branch' => $branch,
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
            'from' => $from,
            'to' => $to,
        ]);
    }

    /** @return Collection<int, JournalEntryLine> Posted lines of an account, each with the balance after it. */
    private function ledgerLines(Coa $account, ?string $from, string $to, ?Branch $branch): Collection
    {
        $side = $account->normal_balance === 'Credit' ? -1 : 1;
        $running = $account->opening;

        return JournalEntryLine::with('journal')->where('coa_id', $account->id)
            ->whereHas('journal', fn ($journal) => $this->statements->posted($journal, $from, $to, $branch?->id))
            ->get()->sortBy([fn ($a, $b) => [$a->journal->entry_date, $a->id] <=> [$b->journal->entry_date, $b->id]])->values()
            ->each(function (JournalEntryLine $line) use (&$running, $side): void {
                $line->running = $running = round($running + $side * ($line->debit - $line->credit), 2);
            });
    }

    private function ledgerCsv(Collection $accounts, ?string $from, string $to, ?Branch $branch): StreamedResponse
    {
        return response()->streamDownload(function () use ($accounts, $from, $to, $branch): void {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Date', 'Journal No', 'Account Code', 'Account Name', 'Memo', 'Debit', 'Credit', 'Balance']);
            foreach ($accounts as $account) {
                foreach ($this->ledgerLines($account, $from, $to, $branch) as $line) {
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

    /** Where money is kept: cash, bank and mobile money. */
    private function cashAccounts(): Collection
    {
        return Coa::where('is_active', true)->whereIn('id', app(MoneyAccounts::class)->coaIds(Tenant::currentId()))->orderBy('code')->get();
    }

    /** @return array{?string, ?string} The optional dates of a report. */
    private function dates(Request $request): array
    {
        $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);

        return [$request->filled('from') ? $request->from : null, $request->filled('to') ? $request->to : null];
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
}

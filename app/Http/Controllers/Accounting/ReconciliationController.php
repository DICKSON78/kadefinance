<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\BankReconciliation;
use App\Models\BankStatement;
use App\Models\BankStatementLine;
use App\Models\Coa;
use App\Models\JournalEntryLine;
use App\Services\BankMatching;
use App\Services\ControlAccounts;
use App\Services\MoneyAccounts;
use App\Services\Reconciliations;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** The books of each bank account, phone line and cash box against what it really holds. */
class ReconciliationController extends Controller
{
    public function __construct(private readonly Reconciliations $reconciliations, private readonly BankMatching $matching, private readonly MoneyAccounts $money) {}

    public function index(): View
    {
        $recons = BankReconciliation::with(['coa', 'preparer', 'checker'])->orderByDesc('ended_at')->orderByDesc('id')->get();
        $accounts = $this->accounts();
        $held = $this->money->balances($accounts->modelKeys(), today()->toDateString());
        $open = $this->matching->open()->selectRaw('coa_id, COUNT(*) as entries, SUM(ABS(amount)) as amount')->groupBy('coa_id')->toBase()->get()->keyBy('coa_id');

        return view('accounting.reconciliation.index', [
            'recons' => $recons,
            'accounts' => $accounts->map(fn (Coa $account) => ['account' => $account, 'balance' => $held[$account->id] ?? 0.0, 'last' => $recons->where('coa_id', $account->id)->firstWhere('reconciled', true), 'open' => $open[$account->id] ?? null])
                ->filter(fn (array $row) => $row['balance'] != 0 || $row['last'] || $row['open'])->values(),
            'choices' => $accounts,
            'statements' => BankStatement::with('coa')->withCount(['lines', 'lines as open_count' => fn ($query) => $query->whereDoesntHave('matches')])->latest('id')->limit(20)->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $request->validate(['started_at' => ['nullable', 'date'], 'ended_at' => ['nullable', 'date', 'after_or_equal:started_at']]);
        $coaId = $request->integer('coa_id') ?: $this->accounts()->first()?->id;
        abort_unless($coaId && $this->accounts()->contains('id', $coaId), 404);
        $last = $this->reconciliations->before($coaId, today()->addDay()->toDateString());

        return $this->form(null, $coaId, $request->started_at ?? $last?->ended_at->addDay()->toDateString() ?? today()->startOfMonth()->toDateString(), $request->ended_at ?? today()->toDateString());
    }

    private function form(?BankReconciliation $recon, int $coaId, string $startedAt, string $endedAt): View
    {
        $items = $this->reconciliations->items($coaId, $startedAt, $endedAt, $recon);
        $matched = $this->reconciliations->matched($items);

        return view('accounting.reconciliation.form', [
            'recon' => $recon, 'accounts' => $this->accounts(), 'coaId' => $coaId, 'startedAt' => $startedAt, 'endedAt' => $endedAt,
            'opening' => $this->reconciliations->opening($coaId, $startedAt, $recon), 'items' => $items, 'matched' => $matched,
            'clearedIds' => $items->pluck('id')->intersect([...($recon?->transactions ?? []), ...$matched])->values(),
            'unexplained' => $this->reconciliations->unexplained($coaId, $endedAt),
            'statementBalance' => BankStatement::where('coa_id', $coaId)->whereDate('ends_on', '<=', $endedAt)->whereDate('ends_on', '>=', $startedAt)->whereNotNull('closing_balance')->latest('ends_on')->value('closing_balance'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        return $this->answer($this->reconciliations->save($this->data($request), $request->user()));
    }

    public function edit(BankReconciliation $recon): View
    {
        return $this->form($recon, $recon->coa_id, $recon->started_at->toDateString(), $recon->ended_at->toDateString());
    }

    public function update(BankReconciliation $recon, Request $request): RedirectResponse
    {
        return $this->answer($this->reconciliations->save([...$this->data($request), 'coa_id' => $recon->coa_id], $request->user(), $recon));
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        return $request->validate([
            'coa_id' => ['required', 'integer', Tenant::exists('coas')],
            'started_at' => ['required', 'date'],
            'ended_at' => ['required', 'date', 'after_or_equal:started_at', 'before_or_equal:today'],
            'closing_balance' => ['required', 'numeric'],
            'cleared' => ['nullable', 'array'],
            'cleared.*' => ['integer'],
        ]);
    }

    private function answer(BankReconciliation $recon): RedirectResponse
    {
        $open = $this->reconciliations->unexplained($recon->coa_id, $recon->ended_at->toDateString());

        return redirect()->route('accounting.reconciliation.index')->with($recon->reconciled ? 'success' : 'info', match (true) {
            $recon->reconciled => 'Reconciled. The books agree with the statement.',
            $recon->difference != 0 => 'Saved. A difference of '.number_format($recon->difference, 2).' is still open.',
            default => 'Saved. '.$open.' lines of the bank are not explained yet.',
        });
    }

    public function check(Request $request, BankReconciliation $recon): RedirectResponse
    {
        $this->reconciliations->check($recon, $request->user());

        return back()->with('success', 'Checked. It can no longer change.');
    }

    public function destroy(BankReconciliation $recon): RedirectResponse
    {
        $this->reconciliations->delete($recon);

        return redirect()->route('accounting.reconciliation.index')->with('success', 'Reconciliation deleted.');
    }

    public function import(Request $request): RedirectResponse
    {
        $data = $request->validate(['coa_id' => ['required', 'integer', Tenant::exists('coas')], 'file' => ['required', 'file', 'max:2048', 'extensions:csv,txt']], ['file.extensions' => 'Save the statement as CSV first, then choose that file.']);
        abort_unless($this->accounts()->contains('id', (int) $data['coa_id']), 404);
        $done = $this->matching->import(Tenant::require(), (int) $data['coa_id'], $request->file('file')->getRealPath(), $request->file('file')->getClientOriginalName(), $request->user());

        return redirect()->route('accounting.reconciliation.lines', $data['coa_id'])
            ->with('success', $done['lines'].' lines were read'.($done['known'] ? ', '.$done['known'].' were already here' : '').'. '.$done['matched'].' agree with the books by themselves.');
    }

    /** What the bank shows and the books do not. */
    public function lines(Coa $coa): View
    {
        abort_unless($this->accounts()->contains('id', $coa->id), 404);
        $lines = $this->matching->open($coa->id)->orderBy('happened_on')->orderBy('id')->paginate(50);
        $books = $lines->isEmpty() ? collect() : $this->matching->unmatchedBooks($coa->id, $lines->min('happened_on')->copy()->subDays(45), $lines->max('happened_on')->copy()->addDays(15))
            ->sortBy(fn (JournalEntryLine $book) => $book->journal->entry_date)->values();

        return view('accounting.reconciliation.lines', [
            'coa' => $coa, 'lines' => $lines, 'books' => $books,
            'joined' => BankStatementLine::where('coa_id', $coa->id)->whereHas('matches')->with('matches.bookLine.journal')->latest('happened_on')->latest('id')->limit(30)->get(),
            'counts' => ['all' => BankStatementLine::where('coa_id', $coa->id)->count(), 'open' => $this->matching->open($coa->id)->count(), 'in' => (float) $this->matching->open($coa->id)->where('amount', '>', 0)->sum('amount'), 'out' => -(float) $this->matching->open($coa->id)->where('amount', '<', 0)->sum('amount')],
            'others' => Coa::where('is_active', true)->whereNotIn('id', [...$this->money->coaIds($coa->institution_id), ...app(ControlAccounts::class)->ids($coa->institution_id)])->orderBy('code')->get(['id', 'code', 'name', 'type']),
        ]);
    }

    public function match(Request $request, BankStatementLine $line): RedirectResponse
    {
        $this->matching->match($line, array_map(intval(...), $request->validate(['books' => ['required', 'array', 'max:200'], 'books.*' => ['integer', 'distinct']], ['books.required' => 'Choose the entries that make this amount.'])['books']), $request->user());

        return back()->with('success', 'Joined.');
    }

    public function write(Request $request, BankStatementLine $line): RedirectResponse
    {
        $data = $request->validate(['coa_id' => ['required', 'integer', Tenant::exists('coas')], 'note' => ['required', 'string', 'max:200']]);
        if (in_array((int) $data['coa_id'], $this->money->coaIds($line->institution_id), true)) {
            throw new \DomainException('For money between two own accounts, use Move at Money Accounts, then join it here.');
        }
        app(ControlAccounts::class)->ensureFree((int) $line->institution_id, [$data['coa_id']]);
        $this->matching->write($line, (int) $data['coa_id'], $data['note'], $request->user());

        return back()->with('success', 'It is in the books and joined to the statement.');
    }

    public function unmatch(Request $request, BankStatementLine $line): RedirectResponse
    {
        $this->matching->unmatch($line, $request->user());

        return back()->with('success', 'Taken apart.');
    }

    /** @return Collection<int, Coa> */
    private function accounts(): Collection
    {
        return Coa::where('is_active', true)->whereIn('id', $this->money->coaIds(Tenant::require()))->orderBy('code')->get();
    }
}

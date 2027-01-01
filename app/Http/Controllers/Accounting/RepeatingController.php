<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Controllers\ExpenseController;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Coa;
use App\Models\InstitutionSetting;
use App\Models\JournalEntry;
use App\Models\PrepaidCost;
use App\Models\RecurringEntry;
use App\Models\Vendor;
use App\Services\BooksRoutine;
use App\Services\ControlAccounts;
use App\Services\Prepaids;
use App\Services\RecurringEntries;
use App\Services\Taxes;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Work that comes back every month: bills and journals that repeat, and costs paid ahead. */
class RepeatingController extends Controller
{
    public function index(ControlAccounts $control, Taxes $taxes): View
    {
        $entries = RecurringEntry::with('branch')->orderByDesc('is_active')->orderBy('name')->listing();
        $all = RecurringEntry::where('is_active', true)->get();
        $id = (int) Tenant::currentId();

        return view('accounting.repeating', [
            'entries' => $entries, 'active' => $all->count(), 'stopped' => RecurringEntry::where('is_active', false)->count(),
            'monthly' => $all->sum(fn (RecurringEntry $entry) => $entry->amount() / $entry->every_months), 'problems' => $all->whereNotNull('problem')->count(),
            'next' => $all->sortBy(fn (RecurringEntry $entry) => $entry->nextOn() ?? CarbonImmutable::maxValue())->first(),
            'accounts' => Coa::where('is_active', true)->where('type', 'Expense')->whereNotIn('id', $id ? $control->ids($id) : [])->orderBy('code')->get(['id', 'name']),
            'branches' => Branch::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'vendors' => Vendor::where('is_active', true)->orderBy('name')->get(['name', 'tin', 'withholding']), 'rules' => $taxes->rules($id),
            'byThemselves' => BooksRoutine::isOn($id),
        ]);
    }

    public function store(Request $request, RecurringEntries $recurring): RedirectResponse
    {
        $data = $request->validate([
            ...$this->timeRules(),
            'supplier' => ['required', 'string', 'max:255'],
            'coa_id' => ['required', Rule::exists('coas', 'id')->where('institution_id', Tenant::currentId())->where('type', 'Expense')],
            'amount' => ['required', 'numeric', 'min:1'], 'due_days' => ['nullable', 'integer', 'between:0,365'],
            ...ExpenseController::taxFields(),
        ]);

        return $this->keep($request, $recurring, RecurringEntry::BILL, $data, array_intersect_key($data, array_flip(['supplier', 'coa_id', 'amount', 'due_days', ...array_keys(ExpenseController::taxFields())])));
    }

    /** A journal that was written once becomes the pattern of the next ones. */
    public function fromJournal(Request $request, JournalEntry $journal, RecurringEntries $recurring): RedirectResponse
    {
        abort_unless($journal->reference_type === null, 403, 'Only a journal written by hand can repeat.');
        $lines = $journal->lines->map(fn ($line) => ['coa_id' => $line->coa_id, 'debit' => (float) $line->debit, 'credit' => (float) $line->credit, 'memo' => $line->memo])->all();

        return $this->keep($request, $recurring, RecurringEntry::JOURNAL, $request->validate($this->timeRules()) + ['branch_id' => $journal->branch_id], ['lines' => $lines]);
    }

    /** @param  array<string, mixed>  $data */
    private function keep(Request $request, RecurringEntries $recurring, string $kind, array $data, array $pattern): RedirectResponse
    {
        $entry = RecurringEntry::create([
            'institution_id' => Tenant::require(), 'branch_id' => $data['branch_id'] ?? null, 'kind' => $kind, 'name' => $data['name'], 'every_months' => $data['every_months'],
            'starts_on' => $data['starts_on'], 'ends_on' => $data['ends_on'] ?? null, 'data' => $pattern, 'created_by' => $request->user()->id,
        ]);
        AuditLog::record('CREATE', $entry, $entry->name, RecurringEntry::EVERY[$entry->every_months].", {$kind}: {$entry->name}, TZS ".number_format($entry->amount()));
        $written = $recurring->write($entry);

        return redirect()->route('accounting.repeating')->with('success', $entry->name.' will repeat.'.($written ? ' The one of '.$entry->starts_on->format('d M Y').' is written already.' : ''));
    }

    public function toggle(RecurringEntry $entry): RedirectResponse
    {
        $entry->update(['is_active' => ! $entry->is_active]);
        AuditLog::record('UPDATE', $entry, $entry->name, $entry->name.($entry->is_active ? ' repeats again' : ' no longer repeats'));

        return back()->with('success', $entry->is_active ? $entry->name.' repeats again. Days that passed are written tonight.' : $entry->name.' no longer repeats. What was written stays.');
    }

    /** Costs that were paid for months to come. */
    public function ahead(): View
    {
        $running = PrepaidCost::whereNull('stopped_at')->withSum('releases', 'amount')->get();
        $left = $running->filter(fn (PrepaidCost $cost) => $cost->left() > 0);

        return view('accounting.prepaid', [
            'costs' => PrepaidCost::with(['account', 'branch'])->withSum('releases', 'amount')->withCount('releases')->latest('starts_on')->latest('id')->listing(),
            'left' => $left->sum(fn (PrepaidCost $cost) => $cost->left()), 'running' => $left->count(), 'paid' => (float) $running->sum('amount'),
            'monthly' => $left->sum(fn (PrepaidCost $cost) => $cost->amount / $cost->months),
            'due' => $left->sum(fn (PrepaidCost $cost) => array_sum($cost->due(CarbonImmutable::today()->startOfMonth()->subMonth()))),
            'byThemselves' => BooksRoutine::isOn((int) Tenant::currentId()),
        ]);
    }

    public function release(Request $request, Prepaids $prepaids): RedirectResponse
    {
        $data = $request->validate(['month' => ['required', 'date_format:Y-m', 'before_or_equal:'.today()->format('Y-m')]]);
        $total = $prepaids->releaseAll((int) Tenant::require(), CarbonImmutable::createFromFormat('!Y-m', $data['month']), $request->user()->id);

        return back()->with($total > 0 ? 'success' : 'error', $total > 0 ? 'TZS '.number_format($total).' became a cost.' : 'Every month up to then is a cost already.');
    }

    /** Whether the system posts depreciation, costs paid ahead and the tax in fees each month by itself. */
    public function byThemselves(Request $request): RedirectResponse
    {
        $isOn = (bool) $request->validate(['on' => ['required', 'boolean']])['on'];
        $institution = Tenant::institution();
        InstitutionSetting::setValue($institution->id, BooksRoutine::SETTING, $isOn ? '1' : '0');
        AuditLog::record('UPDATE', $institution, $institution->code, $isOn ? 'Monthly entries are posted by the system' : 'Monthly entries are posted by hand');

        return back()->with('success', $isOn ? 'The system now posts them when a month ends.' : 'From now on somebody posts them by hand.');
    }

    /** @return array<string, list<mixed>> */
    private function timeRules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'], 'every_months' => ['required', Rule::in(array_keys(RecurringEntry::EVERY))],
            'starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.today()->subYear()->toDateString()], 'ends_on' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'branch_id' => ['nullable', Tenant::exists('branches')],
        ];
    }
}

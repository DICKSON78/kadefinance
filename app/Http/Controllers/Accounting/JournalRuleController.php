<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Coa;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\JournalRule;
use App\Services\ControlAccounts;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Journals that are written often: choose the accounts once, then only fill in the amount. */
class JournalRuleController extends Controller
{
    public function index(): View
    {
        return view('accounting.journal_rules', [
            'rules' => JournalRule::orderBy('name')->get(),
            'accounts' => Coa::where('is_active', true)->orderBy('code')->get(['id', 'code', 'name'])->keyBy('id'),
            'branches' => Branch::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $rule = JournalRule::create([...$this->data($request), 'institution_id' => Tenant::currentId(), 'is_active' => true]);
        AuditLog::record('CREATE', $rule, $rule->name, 'Journal rule added');

        return back()->with('success', 'Saved.');
    }

    public function update(Request $request, JournalRule $rule): RedirectResponse
    {
        $rule->update([...$this->data($request), 'is_active' => $request->boolean('is_active')]);
        AuditLog::record('UPDATE', $rule, $rule->name, 'Journal rule changed');

        return back()->with('success', 'Saved.');
    }

    public function destroy(JournalRule $rule): RedirectResponse
    {
        $rule->delete();
        AuditLog::record('DELETE', $rule, $rule->name, 'Journal rule removed');

        return back()->with('success', 'Removed. Journals written with it stay.');
    }

    /** Writes a draft, which is posted the same way as any other journal. */
    public function write(Request $request, JournalRule $rule, ControlAccounts $control): RedirectResponse
    {
        abort_unless($rule->is_active, 403, 'This rule is switched off.');
        $control->ensureFree(Tenant::require(), [...$request->only('debit_id', 'credit_id')]);
        $data = $request->validate([
            'entry_date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'amount' => ['required', 'numeric', 'min:0.01'],
            'debit_id' => ['required', Rule::in($rule->debit_accounts)],
            'credit_id' => ['required', 'different:debit_id', Rule::in($rule->credit_accounts)],
            'branch_id' => ['nullable', Tenant::exists('branches')],
            'note' => ['nullable', 'string', 'max:255'],
        ], ['credit_id.different' => 'Choose two different accounts.']);

        $journal = DB::transaction(function () use ($rule, $data, $request): JournalEntry {
            $journal = JournalEntry::create([
                'entry_date' => $data['entry_date'], 'description' => $data['note'] ?? $rule->name, 'status' => 'Draft', 'branch_id' => $data['branch_id'] ?? null, 'created_by' => $request->user()->id,
            ]);
            $amount = round((float) $data['amount'], 2);
            JournalEntryLine::create(['journal_id' => $journal->id, 'coa_id' => $data['debit_id'], 'debit' => $amount, 'credit' => 0, 'memo' => $rule->name]);
            JournalEntryLine::create(['journal_id' => $journal->id, 'coa_id' => $data['credit_id'], 'debit' => 0, 'credit' => $amount, 'memo' => $rule->name]);

            AuditLog::record('CREATE', $journal, $journal->journal_no, 'Journal written with the rule '.$rule->name.', TZS '.number_format($amount, 2));

            return $journal;
        });

        return redirect()->route('accounting.journals.show', $journal)->with('success', 'The journal is ready. Look at it and post it.');
    }

    /** @return array<string, mixed> */
    private function data(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'debit_accounts' => ['required', 'array', 'min:1'],
            'debit_accounts.*' => ['integer', Tenant::exists('coas')],
            'credit_accounts' => ['required', 'array', 'min:1'],
            'credit_accounts.*' => ['integer', Tenant::exists('coas')],
        ]);

        return [...$data, 'debit_accounts' => array_values(array_unique(array_map('intval', $data['debit_accounts']))), 'credit_accounts' => array_values(array_unique(array_map('intval', $data['credit_accounts'])))];
    }
}

<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Coa;
use App\Services\ControlAccounts;
use App\Services\RecordKeeper;
use App\Services\Statements;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CoaController extends Controller
{
    public function index(ControlAccounts $control): View
    {
        $kept = Tenant::currentId() ? array_flip($control->ids(Tenant::currentId())) : [];
        $posted = fn ($lines) => $lines->whereHas('journal', fn ($journal) => $journal->where('status', 'Posted'));
        $accounts = Coa::withCount('journalLines')
            ->withSum(['journalLines as debits' => $posted], 'debit')
            ->withSum(['journalLines as credits' => $posted], 'credit')
            ->orderBy('code')->get()
            ->each(function (Coa $account) use ($kept): void {
                $account->balance = ($account->normal_balance === 'Credit' ? -1 : 1) * round($account->debits - $account->credits, 2);
                $account->is_kept = isset($kept[$account->id]);
            });

        return view('accounting.coa.index', [
            'sections' => ['Operating' => 'Everyday business', 'Investing' => 'Investments', 'Financing' => 'Cost of borrowing', 'Tax' => 'Income tax'],
            'accounts' => $accounts->groupBy('type'),
            'types' => ['Asset' => 'Assets', 'Liability' => 'Liabilities', 'Equity' => 'Equity', 'Income' => 'Income', 'Expense' => 'Expenses'],
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', Rule::unique('coas', 'code')->where('institution_id', Tenant::currentId())],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:Asset,Liability,Equity,Income,Expense'],
            'normal_balance' => ['required', 'in:Debit,Credit'],
            'parent_id' => ['nullable', Tenant::exists('coas')],
            'description' => ['nullable', 'string'],
            'section' => ['nullable', Rule::in(Statements::SECTIONS)],
        ]);

        $data['is_active'] = true;
        $data['institution_id'] = Tenant::currentId();

        $coa = Coa::create($data);
        AuditLog::record('CREATE', $coa, $coa->code, 'New account '.$coa->code.' '.$coa->name.', '.$coa->type);

        return redirect()->route('accounting.coa')
            ->with('success', 'Account created: '.$data['code'].' – '.$data['name']);
    }

    /** The code and type stay: posted journals and statements depend on them. */
    public function update(Request $request, Coa $coa, ControlAccounts $control): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'is_active' => ['required', 'boolean'],
            'by_hand' => ['nullable', 'boolean'],
            'section' => ['nullable', Rule::in(Statements::SECTIONS)],
        ]);
        if (! $data['is_active'] && $coa->is_active && $control->isUsedBySystem($coa)) {
            throw new \DomainException($coa->name.' is used by the work itself, so it stays on.');
        }
        $coa->fill($data);
        // The answer is kept only when somebody changed it; until then the kind of the account decides.
        if (array_key_exists('by_hand', $data) && $data['by_hand'] !== null && (bool) $data['by_hand'] === ! in_array($coa->id, $control->ids((int) $coa->institution_id), true)) {
            $coa->by_hand = $coa->getOriginal('by_hand');
        }
        $coa->save();
        AuditLog::record('UPDATE', $coa, $coa->code, 'Changed account '.$coa->code.' '.$coa->name.($coa->wasChanged('by_hand') ? ($coa->by_hand ? ': journals by hand are allowed' : ': no journals by hand') : ''));

        return back()->with('success', 'Account '.$coa->code.' saved.');
    }

    public function destroy(Coa $coa, RecordKeeper $keeper): RedirectResponse
    {
        $keeper->delete('account', $coa);

        return redirect()->route('accounting.coa')->with('success', 'Account deleted.');
    }
}

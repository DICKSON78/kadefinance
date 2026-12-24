<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Coa;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class CoaController extends Controller
{
    public function index(): View
    {
        $posted = fn ($lines) => $lines->whereHas('journal', fn ($journal) => $journal->where('status', 'Posted'));
        $accounts = Coa::withCount('journalLines')
            ->withSum(['journalLines as debits' => $posted], 'debit')
            ->withSum(['journalLines as credits' => $posted], 'credit')
            ->orderBy('code')->get()
            ->each(fn (Coa $account) => $account->balance = ($account->normal_balance === 'Credit' ? -1 : 1) * round($account->debits - $account->credits, 2));

        return view('accounting.coa.index', [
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
        ]);

        $data['is_active'] = true;
        $data['institution_id'] = Tenant::currentId();

        Coa::create($data);

        return redirect()->route('accounting.coa')
            ->with('success', 'Account created: '.$data['code'].' – '.$data['name']);
    }

    /** The code and type stay: posted journals and statements depend on them. */
    public function update(Request $request, Coa $coa): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string'],
            'is_active' => ['required', 'boolean'],
        ]);
        $coa->update($data);
        AuditLog::record('UPDATE', $coa, $coa->code, 'Changed account '.$coa->code.' '.$coa->name);

        return back()->with('success', 'Account '.$coa->code.' saved.');
    }

    public function destroy(Coa $coa)
    {
        if ($coa->journalLines()->exists()) {
            return back()->withErrors(['general' => 'This account has journal entries; it cannot be deleted.']);
        }
        $coa->delete();

        return redirect()->route('accounting.coa')->with('success', 'Account deleted.');
    }
}

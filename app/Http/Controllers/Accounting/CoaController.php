<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Coa;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CoaController extends Controller
{
    public function index(Request $request)
    {
        $query = Coa::withCount('journalLines')->orderBy('code');

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }
        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('code', 'like', "%{$request->search}%")
                    ->orWhere('name', 'like', "%{$request->search}%");
            });
        }

        $coas = $query->paginate(50)->withQueryString();

        $types = ['Asset' => 'Assets', 'Liability' => 'Liabilities', 'Equity' => 'Equity', 'Income' => 'Income', 'Expense' => 'Expenses'];
        $totals = Coa::selectRaw('type, COUNT(*) as accounts')->groupBy('type')->pluck('accounts', 'type');

        return view('accounting.coa.index', compact('coas', 'types', 'totals'));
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

        Coa::create($data);

        return redirect()->route('accounting.coa')
            ->with('success', 'Account created: '.$data['code'].' – '.$data['name']);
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

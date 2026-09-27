<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Coa;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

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
        $totals = Coa::selectRaw('type, SUM(CASE WHEN normal_balance = "Debit" THEN 1 ELSE 0 END) as dr_count, SUM(CASE WHEN normal_balance = "Credit" THEN 1 ELSE 0 END) as cr_count')
            ->groupBy('type')->pluck('dr_count', 'type');

        return view('accounting.coa.index', compact('coas', 'types', 'totals'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:20', 'unique:coas,code'],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'in:Asset,Liability,Equity,Income,Expense'],
            'normal_balance' => ['required', 'in:Debit,Credit'],
            'parent_id' => ['nullable', 'exists:coas,id'],
            'description' => ['nullable', 'string'],
        ]);

        $data['is_active'] = true;

        Coa::create($data);

        return redirect()->route('accounting.coa')
            ->with('success', 'Account created: ' . $data['code'] . ' – ' . $data['name']);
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
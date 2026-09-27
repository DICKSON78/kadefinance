<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Charge;
use App\Models\Coa;
use App\Models\Institution;
use App\Models\LoanProduct;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ChargeController extends Controller
{
    public function index()
    {
        $charges = Charge::orderBy('name')->get();
        $coaAccounts = Coa::where('is_active', true)->orderBy('code')->get();
        $products = LoanProduct::where('is_active', true)->orderBy('name')->get();

        $stats = [
            'total' => $charges->count(),
            'active' => $charges->where('is_active', true)->count(),
            'loan' => $charges->where('module', 'loan')->count(),
            'penalties' => $charges->where('is_penalty', true)->count(),
        ];

        return view('accounting.charges', compact('charges', 'coaAccounts', 'products', 'stats'));
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'id' => ['nullable', 'exists:charges,id'],
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:255'],
            'charge_type' => ['required', 'in:flat,percentage'],
            'amount' => ['nullable', 'numeric', 'min:0'],
            'percentage' => ['nullable', 'numeric', 'min:0'],
            'collection_type' => ['nullable', 'string', 'max:100'],
            'payment_mode' => ['nullable', 'string', 'max:100'],
            'income_account_id' => ['nullable', 'exists:coas,id'],
            'receivable_account_id' => ['nullable', 'exists:coas,id'],
            'is_penalty' => ['nullable', 'boolean'],
            'is_active' => ['nullable', 'boolean'],
            'module' => ['nullable', 'in:loan,savings,both'],
            'product_id' => ['nullable', 'exists:loan_products,id'],
            'description' => ['nullable', 'string'],
        ]);

        $institution = \App\Support\Tenant::institution();

        $payload = [
            'name' => $data['name'],
            'code' => strtoupper($data['code']),
            'charge_type' => $data['charge_type'],
            'amount' => $data['amount'] ?? 0,
            'percentage' => $data['percentage'] ?? 0,
            'collection_type' => $data['collection_type'] ?? 'disbursement',
            'payment_mode' => $data['payment_mode'] ?? 'deduct_from_loan',
            'income_account_id' => $data['income_account_id'] ?? null,
            'receivable_account_id' => $data['receivable_account_id'] ?? null,
            'is_penalty' => $request->boolean('is_penalty'),
            'is_active' => $request->boolean('is_active'),
            'module' => $data['module'] ?? 'loan',
            'product_id' => $data['product_id'] ?? null,
            'description' => $data['description'] ?? null,
        ];

        if (!empty($data['id'])) {
            $charge = Charge::findOrFail($data['id']);
            $charge->update($payload);

            AuditLog::create([
                'user_id' => Auth::id(),
                'username' => auth()->user()->username,
                'action' => 'UPDATE',
                'entity_type' => 'Charge',
                'entity_id' => $charge->id,
                'entity_code' => $charge->code,
                'summary' => 'Updated charge: ' . $charge->name,
                'institution_id' => $institution?->id,
            ]);

            return redirect()->route('accounting.charges')->with('success', 'Charge updated.');
        }

        $payload = array_merge($payload, [
            'institution_id' => $institution?->id,
            'branch_id' => Auth::user()->branch_id,
            'created_by' => Auth::id(),
        ]);

        $charge = Charge::create($payload);

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'CREATE',
            'entity_type' => 'Charge',
            'entity_id' => $charge->id,
            'entity_code' => $charge->code,
            'summary' => 'Created charge: ' . $charge->name,
            'institution_id' => $institution?->id,
        ]);

        return redirect()->route('accounting.charges')->with('success', 'Charge created.');
    }

    public function show(Charge $charge)
    {
        return response()->json($charge);
    }

    public function toggle(Charge $charge)
    {
        $charge->update(['is_active' => ! $charge->is_active]);

        return redirect()->route('accounting.charges')
            ->with('success', 'Charge "' . $charge->name . '" ' . ($charge->is_active ? 'activated' : 'deactivated') . '.');
    }
}
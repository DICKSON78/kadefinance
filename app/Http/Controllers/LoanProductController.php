<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Coa;
use App\Models\LoanProduct;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoanProductController extends Controller
{
    public function index()
    {
        $products = LoanProduct::withCount('loans')->orderByDesc('id')->paginate(20);
        return view('loans.products.index', compact('products'));
    }

    public function create()
    {
        return view('loans.products.create', ['product' => new LoanProduct]);
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);
        $data['code'] = $request->code ?? 'LP-' . str_pad((LoanProduct::max('id') ?? 0) + 1, 3, '0', STR_PAD_LEFT);
        $data['is_active'] = $request->boolean('is_active', true);
        $data['created_by'] = Auth::id();

        $product = LoanProduct::create($data);

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'CREATE',
            'entity_type' => 'LoanProduct',
            'entity_id' => $product->id,
            'entity_code' => $product->code,
            'summary' => 'Created loan product ' . $product->name,
        ]);

        return redirect()->route('loans.products')
            ->with('success', 'Loan product ' . $product->name . ' created.');
    }

    public function edit(LoanProduct $product)
    {
        return view('loans.products.create', ['product' => $product, 'editing' => true]);
    }

    public function update(Request $request, LoanProduct $product)
    {
        $data = $this->validateData($request);
        $data['is_active'] = $request->boolean('is_active', true);
        $product->update($data);

        return redirect()->route('loans.products')
            ->with('success', 'Product updated.');
    }

    public function destroy(LoanProduct $product)
    {
        if ($product->loans()->exists()) {
            return back()->withErrors(['general' => 'This product has loans; it cannot be deleted.']);
        }
        $product->delete();
        return redirect()->route('loans.products')->with('success', 'Product deleted.');
    }

    private function validateData(Request $request)
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string'],
            'interest_method' => ['required', 'in:flat,declining_balance'],
            'amortization_type' => ['nullable', 'string', 'in:equal_installments,equal_principal'],
            'interest_rate' => ['required', 'numeric', 'min:0'],
            'rate_frequency' => ['nullable', 'in:monthly,annually'],
            'min_amount' => ['required', 'numeric', 'min:0'],
            'max_amount' => ['required', 'numeric', 'min:0'],
            'min_duration' => ['required', 'integer', 'min:1'],
            'max_duration' => ['required', 'integer', 'min:1'],
            'duration_unit' => ['nullable', 'in:months,weeks'],
            'processing_fee_pct' => ['nullable', 'numeric', 'min:0'],
            'insurance_pct' => ['nullable', 'numeric', 'min:0'],
            'penalty_rate' => ['nullable', 'numeric', 'min:0'],
            'penalty_type' => ['nullable', 'in:percentage,flat'],
            'grace_period_principal' => ['nullable', 'integer', 'min:0'],
            'grace_period_interest' => ['nullable', 'integer', 'min:0'],
            'requires_collateral' => ['nullable', 'boolean'],
            'requires_guarantors' => ['nullable', 'integer'],
            'coa_loan_receivable' => ['nullable', 'exists:coas,id'],
            'coa_interest_income' => ['nullable', 'exists:coas,id'],
            'coa_fee_income' => ['nullable', 'exists:coas,id'],
            'coa_penalty_income' => ['nullable', 'exists:coas,id'],
            'coa_cash_account' => ['nullable', 'exists:coas,id'],
        ]);
    }
}
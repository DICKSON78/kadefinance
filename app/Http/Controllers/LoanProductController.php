<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Insurer;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Services\RecordKeeper;
use App\Support\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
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
        return view('loans.products.create', ['product' => new LoanProduct, 'insurers' => $this->insurers()]);
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);
        $data['code'] = $request->code ?? 'LP-'.str_pad((LoanProduct::withoutGlobalScopes()->max('id') ?? 0) + 1, 3, '0', STR_PAD_LEFT);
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
            'summary' => 'Created loan product '.$product->name,
        ]);

        return redirect()->route('loans.products')
            ->with('success', 'Loan product '.$product->name.' created.');
    }

    public function show(LoanProduct $product): View
    {
        $active = $product->loans()->whereIn('status', ['Disbursed', 'Active'])->get();

        return view('loans.products.show', [
            'product' => $product->loadCount('loans')->loadSum('loans', 'disbursed_amount'),
            // An unsaved loan on this product, only to describe its terms.
            'terms' => new Loan($product->loanTerms()),
            'activeLoans' => $active->count(),
            'outstanding' => $active->sum(fn (Loan $loan) => $loan->outstandingBalance),
            'loans' => $product->loans()->with(['client', 'product'])->latest('id')->paginate(20),
        ]);
    }

    public function edit(LoanProduct $product)
    {
        return view('loans.products.create', ['product' => $product, 'editing' => true, 'insurers' => $this->insurers($product->insurer_id)]);
    }

    public function update(Request $request, LoanProduct $product)
    {
        $data = $this->validateData($request);
        $data['is_active'] = $request->boolean('is_active', true);
        $product->update($data);

        return redirect()->route('loans.products')
            ->with('success', 'Product updated.');
    }

    public function destroy(LoanProduct $product, RecordKeeper $keeper): RedirectResponse
    {
        $keeper->delete('loan-product', $product);

        return redirect()->route('loans.products')->with('success', 'Product deleted.');
    }

    /** @return Collection<int, Insurer> Insurers in use, and the one the product already has. */
    private function insurers(?int $current = null): Collection
    {
        return Insurer::where('is_active', true)->orWhere('id', $current)->orderBy('name')->get(['id', 'name']);
    }

    private function validateData(Request $request)
    {
        $request->mergeIfMissing(['duration_unit' => 'months', 'penalty_type' => 'percentage']);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string'],
            'interest_method' => ['required', 'in:flat,declining_balance'],
            'amortization_type' => ['nullable', 'string', 'in:equal_installments,equal_principal'],
            'interest_rate' => ['required', 'numeric', 'min:0'],
            'rate_frequency' => ['nullable', 'in:monthly,annually'],
            'min_amount' => ['required', 'numeric', 'min:0'],
            'max_amount' => ['required', 'numeric', 'gte:min_amount'],
            'min_duration' => ['required', 'integer', 'min:1'],
            'max_duration' => ['required', 'integer', 'gte:min_duration'],
            'duration_unit' => ['nullable', 'in:months,weeks'],
            'processing_fee_pct' => ['nullable', 'numeric', 'min:0'],
            'insurance_pct' => ['nullable', 'numeric', 'min:0'],
            'insurer_id' => ['nullable', Tenant::exists('insurers')],
            'penalty_rate' => ['nullable', 'numeric', 'min:0', ...($request->input('penalty_type') === 'percentage' ? ['max:100'] : [])],
            'penalty_type' => ['nullable', 'in:percentage,flat'],
            // Every allowed tenure must leave at least one installment after the grace period.
            'grace_period_principal' => ['nullable', 'integer', 'min:0', 'lt:min_duration'],
            'grace_period_interest' => ['nullable', 'integer', 'min:0', 'lt:min_duration'],
            'requires_collateral' => ['nullable', 'boolean'],
            'requires_guarantors' => ['nullable', 'integer', 'min:0', 'max:2'],
            'max_installment_share' => ['nullable', 'numeric', 'min:1', 'max:100'],
            'coa_loan_receivable' => ['nullable', Tenant::exists('coas')],
            'coa_interest_income' => ['nullable', Tenant::exists('coas')],
            'coa_fee_income' => ['nullable', Tenant::exists('coas')],
            'coa_penalty_income' => ['nullable', Tenant::exists('coas')],
            'coa_cash_account' => ['nullable', Tenant::exists('coas')],
        ]);

        // One installment falls due per tenure unit.
        return ['repayment_frequency' => $data['duration_unit'] === 'weeks' ? 'weekly' : 'monthly'] + $data;
    }
}

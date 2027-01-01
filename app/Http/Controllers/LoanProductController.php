<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\BaseRate;
use App\Models\Insurer;
use App\Models\Loan;
use App\Models\LoanCategory;
use App\Models\LoanProduct;
use App\Services\Currencies;
use App\Services\GoodsLoans;
use App\Services\ListCards;
use App\Services\LoanPapers;
use App\Services\RecordKeeper;
use App\Support\LoanPeriods;
use App\Support\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class LoanProductController extends Controller
{
    public function index()
    {
        $products = LoanProduct::withCount('loans')->orderByDesc('id')->listing();

        return view('loans.products.index', compact('products') + ['cards' => app(ListCards::class)->products()]);
    }

    public function create()
    {
        return view('loans.products.create', ['baseRates' => BaseRate::orderBy('name')->get(), 'product' => new LoanProduct, 'categories' => $this->categories(), 'insurers' => $this->insurers()]);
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
            'institution_id' => $product->institution_id,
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
            'loans' => $product->loans()->with(['client', 'product'])->latest('id')->listing(),
        ]);
    }

    public function edit(LoanProduct $product)
    {
        return view('loans.products.create', ['product' => $product, 'editing' => true, 'categories' => $this->categories($product->loan_category_id), 'baseRates' => BaseRate::orderBy('name')->get(), 'insurers' => $this->insurers($product->insurer_id)]);
    }

    public function update(Request $request, LoanProduct $product)
    {
        $data = $this->validateData($request);
        $data['is_active'] = $request->boolean('is_active', true);
        $product->update($data);
        AuditLog::record('UPDATE', $product, $product->code, 'Updated loan product '.$product->name.AuditLog::changes($product));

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

    /** @return Collection<int, LoanCategory> */
    private function categories(?int $current = null): Collection
    {
        return LoanCategory::where(fn ($query) => $query->where('is_active', true)->orWhere('id', $current))->orderBy('name')->get(['id', 'name']);
    }

    private function validateData(Request $request)
    {
        $request->mergeIfMissing(['duration_unit' => 'months', 'penalty_type' => 'percentage']);

        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50', Tenant::unique('loan_products')->ignore($request->route('product'))],
            'description' => ['nullable', 'string'],
            'interest_method' => ['required', 'in:flat,declining_balance'],
            'amortization_type' => ['nullable', 'string', 'in:equal_installments,equal_principal'],
            'interest_rate' => ['nullable', 'required_without:base_rate_id', 'numeric', 'min:0', 'max:'.($request->input('rate_frequency') === 'annually' ? 300 : 100)],
            'rate_frequency' => ['nullable', Rule::in(array_keys(LoanProduct::RATE_PERIODS))],
            'min_amount' => ['required', 'numeric', 'min:0'],
            'max_amount' => ['required', 'numeric', 'gte:min_amount', 'max:100000000000'],
            'min_duration' => ['required', 'integer', 'min:1'],
            'max_duration' => ['required', 'integer', 'gte:min_duration', 'max:'.LoanPeriods::longest($request->input('duration_unit'))],
            'duration_unit' => ['nullable', Rule::in(array_keys(LoanPeriods::names()))],
            'processing_fee_pct' => ['nullable', 'numeric', 'between:0,50'],
            'insurance_pct' => ['nullable', 'numeric', 'between:0,50'],
            'insurer_id' => ['nullable', Tenant::exists('insurers')],
            'penalty_rate' => ['nullable', 'numeric', 'min:0', 'max:'.($request->input('penalty_type') === 'percentage' ? 100 : 10000000)],
            'penalty_type' => ['nullable', 'in:percentage,flat'],
            // Every allowed tenure must leave at least one installment after the grace period.
            'grace_period_principal' => ['nullable', 'integer', 'min:0', 'lt:min_duration'],
            'grace_period_interest' => ['nullable', 'integer', 'min:0', 'lt:min_duration'],
            'requires_collateral' => ['nullable', 'boolean'],
            'gives' => ['nullable', Rule::in(array_keys(GoodsLoans::PRODUCT_GIVES))],
            'currency' => ['nullable', Rule::in([Currencies::HOME, ...array_keys(Currencies::names())])],
            'requires_guarantors' => ['nullable', 'integer', 'min:0', 'max:2'],
            'base_rate_id' => ['nullable', Tenant::exists('base_rates')],
            'rate_margin' => ['nullable', 'numeric', 'between:-50,100'],
            'installment_fee' => ['nullable', 'numeric', 'min:0'],
            'installment_fee_pct' => ['nullable', 'numeric', 'between:0,50'],
            'day_count' => ['nullable', Rule::in(array_keys(LoanProduct::DAY_COUNTS))],
            'round_to' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'down_payment_pct' => ['nullable', 'numeric', 'min:0', 'max:90'],
            'deposit_pct' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'prepay_pct' => ['nullable', 'numeric', 'min:0', 'max:20'],
            'penalty_grace_days' => ['nullable', 'integer', 'min:0', 'max:90'],
            'pay_order' => ['nullable', Rule::in(array_keys(LoanProduct::payOrders()))],
            'pay_order_late' => ['nullable', Rule::in(array_keys(LoanProduct::payOrders()))],
            'min_cover' => ['nullable', 'numeric', 'min:0', 'max:1000'],
            'own_savings_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'guaranteed_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'cooling_days' => ['nullable', 'integer', 'min:0', 'max:3650'],
            'is_only_loan' => ['nullable', 'boolean'],
            'cycle_limits' => ['nullable', 'array', 'max:10'],
            'cycle_limits.*' => ['nullable', 'numeric', 'min:1000'],
            'loan_category_id' => ['nullable', Tenant::exists('loan_categories')],
            'min_score' => ['nullable', 'integer', 'between:1,100'],
            'bureau_days' => ['nullable', 'integer', 'between:0,3650'],
            'is_from_sales' => ['nullable', 'boolean'],
            'sales_share' => ['nullable', 'required_if:is_from_sales,1', 'numeric', 'min:0', 'max:100'],
            'sales_near_pct' => ['nullable', 'numeric', 'between:0,100'],
            'sales_breach_pct' => ['nullable', 'numeric', 'between:0,100', 'lte:sales_near_pct'],
            'max_installment_share' => ['nullable', 'numeric', 'min:1', 'max:100'],
            'own_papers' => ['nullable', 'boolean'],
            'papers' => ['nullable', 'array:'.implode(',', array_keys(LoanPapers::PAPERS))],
            'papers.*' => ['nullable', Rule::in(array_keys(LoanPapers::TIMES))],
            'coa_loan_receivable' => ['nullable', Tenant::exists('coas')],
            'coa_interest_income' => ['nullable', Tenant::exists('coas')],
            'coa_fee_income' => ['nullable', Tenant::exists('coas')],
            'coa_penalty_income' => ['nullable', Tenant::exists('coas')],
            'coa_cash_account' => ['nullable', Tenant::exists('coas')],
        ]);

        foreach (['rate_margin', 'installment_fee', 'installment_fee_pct', 'min_cover', 'own_savings_pct', 'guaranteed_pct', 'cooling_days', 'round_to', 'down_payment_pct', 'deposit_pct', 'prepay_pct', 'penalty_grace_days'] as $number) {
            $data[$number] ??= 0;
        }
        if ($base = BaseRate::find($data['base_rate_id'] ?? null)) {
            $data['interest_rate'] = $base->rateFor(today(), (float) $data['rate_margin'], $data['rate_frequency'] ?? 'monthly') ?? $data['interest_rate'] ?? 0;
        }
        $data['day_count'] ??= 'periods';
        $data['gives'] ??= 'Any';
        $data['currency'] ??= Currencies::HOME;
        if ($data['currency'] !== Currencies::HOME) {
            if ($data['gives'] === GoodsLoans::GOODS) {
                throw ValidationException::withMessages(['currency' => 'Goods are bought in shillings, so their loans are in shillings too.']);
            }
            $data['gives'] = 'Money';
            try {
                Currencies::rate(Tenant::require(), $data['currency']);
            } catch (\DomainException $e) {
                throw ValidationException::withMessages(['currency' => $e->getMessage()]);
            }
        }
        if (($data['rate_frequency'] ?? null) === 'once') {
            // A charge that does not grow with time cannot follow days, a balance or a base rate.
            $data = ['interest_method' => 'flat', 'day_count' => 'periods', 'base_rate_id' => null, 'rate_margin' => 0] + $data;
            $data['interest_rate'] ?? throw ValidationException::withMessages(['interest_rate' => 'Write the rate for the whole loan.']);
        }
        $old = $request->route('product');
        if ($data['interest_method'] === 'flat' && $old?->interest_method !== 'flat') {
            throw ValidationException::withMessages(['interest_method' => 'The law asks lenders to count interest on the balance that is left, so a new product cannot be flat. Regulation 11(4), GN 884 of 2019 as changed by GN 298 of 2025.']);
        }
        $data['broken_interest'] = $request->boolean('broken_interest', true);
        $data['pays_oldest_first'] = $request->boolean('pays_oldest_first');
        $data['is_only_loan'] = $request->boolean('is_only_loan');
        $data['is_from_sales'] = $request->boolean('is_from_sales');
        foreach (['sales_share' => 0, 'sales_near_pct' => 90, 'sales_breach_pct' => 70] as $field => $start) {
            $data[$field] ??= $start;
        }
        $data['papers'] = $request->boolean('own_papers') ? LoanPapers::clean($data['papers'] ?? []) : null;
        unset($data['own_papers']);
        // The ladder ends at the first empty step.
        $data['cycle_limits'] = collect($data['cycle_limits'] ?? [])->values()->takeWhile(fn ($step) => filled($step))->map(fn ($step) => (float) $step)->all() ?: null;

        // One installment falls due per tenure unit.
        return ['repayment_frequency' => ['weeks' => 'weekly', 'fortnights' => 'every_two_weeks', 'days' => 'daily'][$data['duration_unit']] ?? 'monthly'] + $data;
    }
}

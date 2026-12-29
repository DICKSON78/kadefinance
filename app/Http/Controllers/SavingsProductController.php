<?php

namespace App\Http\Controllers;

use App\Models\FixedDeposit;
use App\Models\RecurringDeposit;
use App\Models\SavingsProduct;
use App\Support\DepositInterest;
use App\Support\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class SavingsProductController extends Controller
{
    public function index()
    {
        $products = SavingsProduct::withCount('accounts')->orderByDesc('id')->paginate(20);

        return view('savings.products.index', compact('products'));
    }

    public function create()
    {
        return view('savings.products.create', ['product' => new SavingsProduct]);
    }

    public function store(Request $request)
    {
        $data = $this->validateData($request);
        $data['code'] = $request->code ?? 'SP-'.str_pad((SavingsProduct::withoutGlobalScopes()->max('id') ?? 0) + 1, 3, '0', STR_PAD_LEFT);
        $data['is_active'] = $request->boolean('is_active', true);
        $data['created_by'] = Auth::id();

        $steps = $this->steps($data);
        DB::transaction(fn () => SavingsProduct::create(Arr::except($data, 'steps'))->rateSteps()->createMany($steps));

        return redirect()->route('savings.products')
            ->with('success', 'Savings product created successfully.');
    }

    public function show(SavingsProduct $product): View
    {
        return view('savings.products.show', [
            'product' => $product->loadCount(['accounts', 'accounts as active_accounts_count' => fn ($query) => $query->where('status', 'Active')])
                ->loadSum('accounts', 'balance'),
            'accounts' => $product->accounts()->with('client')->latest('id')->paginate(20),
            'running' => match ($product->type) {
                'fixed_deposit' => ['count' => FixedDeposit::where('product_id', $product->id)->whereIn('status', ['Active', 'Matured'])->count(), 'money' => (float) FixedDeposit::where('product_id', $product->id)->whereIn('status', ['Active', 'Matured'])->sum('principal_amount')],
                'recurring_deposit' => ['count' => RecurringDeposit::where('product_id', $product->id)->whereIn('status', ['Active', 'Matured'])->count(), 'money' => (float) RecurringDeposit::where('product_id', $product->id)->sum('balance')],
                default => null,
            },
            'deposits' => $product->type === 'savings' ? null : ($product->type === 'fixed_deposit' ? FixedDeposit::query() : RecurringDeposit::query())->where('product_id', $product->id)->with('client')->latest('id')->paginate(20),
        ]);
    }

    public function edit(SavingsProduct $product)
    {
        return view('savings.products.create', ['product' => $product, 'editing' => true]);
    }

    public function update(Request $request, SavingsProduct $product)
    {
        $data = $this->validateData($request);
        $data['is_active'] = $request->boolean('is_active', true);
        $steps = $this->steps($data);
        DB::transaction(function () use ($product, $data, $steps): void {
            $product->update(Arr::except($data, 'steps'));
            // Deposits already open keep the rate they were given.
            $product->rateSteps()->delete();
            $product->rateSteps()->createMany($steps);
        });

        return redirect()->route('savings.products')
            ->with('success', 'Product updated successfully.');
    }

    /**
     * @param  array<string, mixed>  $data
     * @return list<array{from_days: int, from_amount: float, rate: float}>
     */
    private function steps(array $data): array
    {
        return collect($data['steps'] ?? [])->filter(fn (array $step) => filled($step['rate'] ?? null))
            ->map(fn (array $step) => ['from_days' => (int) ($step['from_days'] ?? 0), 'from_amount' => (float) ($step['from_amount'] ?? 0), 'rate' => (float) $step['rate']])
            ->unique(fn (array $step) => $step['from_days'].'|'.$step['from_amount'])->values()->all();
    }

    /** @return array<string, mixed> */
    private function validateData(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50', Tenant::unique('savings_products')->ignore($request->route('product'))],
            'type' => ['nullable', 'in:savings,fixed_deposit,recurring_deposit'],
            'interest_rate' => ['required', 'numeric', 'min:0'],
            'interest_frequency' => ['nullable', 'in:monthly,daily,annually'],
            'interest_posting_frequency' => ['nullable', 'in:monthly,quarterly,annually'],
            'min_balance' => ['nullable', 'numeric', 'min:0'],
            'min_balance_for_interest' => ['nullable', 'numeric', 'min:0'],
            'min_deposit' => ['nullable', 'numeric', 'min:0'],
            'min_withdrawal' => ['nullable', 'numeric', 'min:0'],
            'max_withdrawal_per_day' => ['nullable', 'numeric', 'min:0'],
            'withdrawal_limit_count' => ['nullable', 'integer', 'min:0'],
            'lock_in_period_days' => ['nullable', 'integer', 'min:0'],
            'days_in_year' => ['nullable', 'integer'],
            'min_days' => ['nullable', 'integer', 'min:1'],
            'max_days' => ['nullable', 'integer', 'gte:min_days'],
            'compounding' => ['nullable', Rule::in(array_keys(DepositInterest::COMPOUNDING))],
            'early_cut' => ['nullable', 'numeric', 'between:0,100'],
            'early_rate' => ['nullable', 'in:agreed,held'],
            'overdraft_max' => ['nullable', 'numeric', 'min:0'],
            'overdraft_rate' => ['nullable', 'numeric', 'between:0,100'],
            'dormant_days' => ['nullable', 'integer', 'min:1', 'max:36500'],
            'unclaimed_days' => ['nullable', 'integer', 'min:365', 'max:36500'],
            'steps' => ['nullable', 'array', 'max:30'],
            'steps.*.from_days' => ['nullable', 'integer', 'min:0'],
            'steps.*.from_amount' => ['nullable', 'numeric', 'min:0'],
            'steps.*.rate' => ['nullable', 'numeric', 'between:0,100'],
        ]);
        foreach (['early_cut' => 0, 'early_rate' => 'agreed', 'compounding' => 'none', 'overdraft_max' => 0, 'overdraft_rate' => 0] as $field => $usual) {
            $data[$field] ??= $usual;
        }
        $data['posts_itself'] = $request->boolean('posts_itself');

        return $data;
    }
}

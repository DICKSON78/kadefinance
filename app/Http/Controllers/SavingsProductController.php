<?php

namespace App\Http\Controllers;

use App\Models\SavingsProduct;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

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

        SavingsProduct::create($data);

        return redirect()->route('savings.products')
            ->with('success', 'Savings product created successfully.');
    }

    public function show(SavingsProduct $product): View
    {
        return view('savings.products.show', [
            'product' => $product->loadCount(['accounts', 'accounts as active_accounts_count' => fn ($query) => $query->where('status', 'Active')])
                ->loadSum('accounts', 'balance'),
            'accounts' => $product->accounts()->with('client')->latest('id')->paginate(20),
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
        $product->update($data);

        return redirect()->route('savings.products')
            ->with('success', 'Product updated successfully.');
    }

    private function validateData(Request $request)
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['nullable', 'string', 'max:50'],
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
        ]);
    }
}

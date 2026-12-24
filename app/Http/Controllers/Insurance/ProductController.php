<?php

namespace App\Http\Controllers\Insurance;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Insurance\Product;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ProductController extends Controller
{
    public function index(): View
    {
        return view('insurer.products.index', [
            'products' => Product::withCount(['policies as in_force_count' => fn ($query) => $query->inForce()])->orderByDesc('is_active')->orderBy('class')->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('insurer.products.form', ['product' => new Product(['class' => 'Motor', 'period_months' => 12, 'is_active' => true])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $product = Product::create($this->validated($request));
        AuditLog::record('CREATE', $product, $product->code, "Insurance product {$product->name} added");

        return redirect()->route('ins.products.show', $product)->with('success', "{$product->name} added.");
    }

    public function show(Product $product): View
    {
        return view('insurer.products.show', [
            'product' => $product,
            'policies' => $product->policies()->whereNotNull('policy_no')->with('customer')->latest('id')->limit(10)->get(),
            'inForce' => $product->policies()->inForce()->count(),
            'premium' => (float) $product->policies()->inForce()->sum('premium'),
            'sumInsured' => (float) $product->policies()->inForce()->sum('sum_insured'),
        ]);
    }

    public function edit(Product $product): View
    {
        return view('insurer.products.form', ['product' => $product]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $product->update($this->validated($request, $product));
        AuditLog::record('UPDATE', $product, $product->code, "Insurance product {$product->name} changed");

        return redirect()->route('ins.products.show', $product)->with('success', 'Changes saved. Policies already issued keep their old terms.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, ?Product $product = null): array
    {
        $percent = ['required', 'numeric', 'min:0', 'max:100'];
        $money = ['required', 'numeric', 'min:0', 'max:999999999999'];

        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'code' => ['required', 'string', 'max:20', Rule::unique('ins_products', 'code')->where('institution_id', Tenant::currentId())->ignore($product)],
            'class' => ['required', Rule::in(array_keys(Product::CLASSES))],
            'rate' => ['required', 'numeric', 'gt:0', 'max:100'],
            'min_premium' => $money, 'stamp_duty' => $money, 'excess_min' => $money,
            'authority_limit' => ['nullable', 'numeric', 'min:0', 'max:999999999999999'],
            'period_months' => ['required', 'integer', 'min:1', 'max:120'],
            'commission_rate' => $percent, 'vat_rate' => $percent, 'levy_rate' => $percent, 'excess_rate' => $percent, 'ibnr_rate' => $percent,
            'covers' => ['nullable', 'string', 'max:3000'], 'exclusions' => ['nullable', 'string', 'max:3000'],
        ]) + ['is_active' => $request->boolean('is_active')];
    }
}

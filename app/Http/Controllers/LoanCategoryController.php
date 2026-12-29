<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Loan;
use App\Models\LoanCategory;
use App\Models\LoanProduct;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Families of loan products, and how the loans of each are doing. */
class LoanCategoryController extends Controller
{
    public function index(): View
    {
        $loans = Loan::with('schedules')->whereNotNull('disbursement_date')->whereIn('status', ['Disbursed', 'Active', 'Paid', 'Written_Off'])->get()->groupBy('product_id');
        $products = LoanProduct::orderBy('name')->get(['id', 'name', 'loan_category_id']);
        $row = function (?LoanCategory $category) use ($loans, $products): array {
            $own = $products->where('loan_category_id', $category?->id);
            $given = $own->flatMap(fn (LoanProduct $product): Collection => $loans->get($product->id, collect()));
            $running = $given->whereIn('status', ['Disbursed', 'Active']);
            $owed = (float) $running->sum('outstanding_principal');

            return ['category' => $category, 'products' => $own->pluck('name'), 'loans' => $given->count(), 'lent' => (float) $given->sum('disbursed_amount'), 'owed' => $owed,
                'risk' => $owed > 0 ? round($running->filter(fn (Loan $loan) => $loan->daysOverdue() > 30)->sum('outstanding_principal') / $owed * 100, 1) : 0.0];
        };
        $rows = LoanCategory::orderByDesc('is_active')->orderBy('name')->get()->map($row);
        $rest = $row(null);

        return view('loans.categories', ['rows' => $rest['products']->isEmpty() ? $rows : $rows->push($rest)]);
    }

    public function store(Request $request): RedirectResponse
    {
        $category = LoanCategory::create($request->validate($this->rules()) + ['institution_id' => Tenant::idForCreate(), 'is_active' => true]);
        AuditLog::record('CREATE', $category, 'CATEGORY', 'New loan category: '.$category->name);

        return back()->with('success', $category->name.' is added. Choose it on the loan products.');
    }

    public function update(Request $request, LoanCategory $category): RedirectResponse
    {
        $category->update($request->validate($this->rules($category)) + ['is_active' => $request->boolean('is_active')]);
        AuditLog::record('UPDATE', $category, 'CATEGORY', 'Changed the loan category: '.$category->name);

        return back()->with('success', 'Saved.');
    }

    /** @return array<string, list<mixed>> */
    private function rules(?LoanCategory $category = null): array
    {
        return ['name' => ['required', 'string', 'max:255', Rule::unique('loan_categories')->where('institution_id', Tenant::idForCreate())->ignore($category)], 'description' => ['nullable', 'string', 'max:255']];
    }
}

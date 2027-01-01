<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Coa;
use App\Models\Expense;
use App\Models\PrepaidCost;
use App\Models\Vendor;
use App\Services\Budgets;
use App\Services\ControlAccounts;
use App\Services\Costs;
use App\Services\Taxes;
use App\Support\ReportPeriod;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Money spent, recorded without writing a journal by hand. */
class ExpenseController extends Controller
{
    public function __construct(private readonly Costs $costs, private readonly Taxes $taxes) {}

    public function index(Request $request, ControlAccounts $control): View
    {
        $period = ReportPeriod::fromRequest($request);
        $expenses = Expense::whereDate('expense_date', '>=', $period->start)->whereDate('expense_date', '<=', $period->end)
            ->when($request->filled('branch'), fn ($query) => $query->where('expenses.branch_id', $request->integer('branch')));
        $kept = (clone $expenses)->whereNull('reversed_at');
        $institutionId = Tenant::currentId();

        return view('accounting.expenses', [
            'period' => $period,
            'expenses' => (clone $expenses)->with('account', 'branch')->withCount('documents')->latest('expense_date')->latest('id')->listing(),
            'total' => (float) (clone $kept)->sum('amount'),
            'count' => (clone $kept)->count(), 'reversed' => (clone $expenses)->whereNotNull('reversed_at')->count(),
            'noReceipt' => (clone $kept)->whereNull('receipt_no')->whereHas('account', fn ($account) => $account->where('type', 'Expense'))->count(),
            'byAccount' => $kept->join('coas', 'coas.id', '=', 'expenses.coa_id')
                ->selectRaw('coas.name as label, SUM(expenses.amount) as value')->groupBy('coas.name')->orderByDesc('value')->pluck('value', 'label'),
            'accounts' => Coa::where('is_active', true)->whereIn('type', ['Expense', 'Liability'])->when($institutionId, fn ($query) => $query->whereNotIn('id', $control->ids($institutionId)))->orderBy('code')->get(['id', 'code', 'name', 'type'])->groupBy('type'),
            'branches' => Branch::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'vendors' => Vendor::where('is_active', true)->orderBy('name')->get(['name', 'tin', 'withholding']),
            'rules' => $this->taxes->rules((int) $institutionId),
        ]);
    }

    public function show(Expense $expense): View
    {
        return view('accounting.expense', [
            'expense' => $expense->load(['account', 'branch', 'vendor', 'creator', 'documents.checker']),
            'taxes' => $this->taxes->keptFrom('expense', $expense->id),
            'ahead' => PrepaidCost::where('source', 'expense')->where('source_id', $expense->id)->withSum('releases', 'amount')->first(),
        ]);
    }

    public function store(Request $request, Budgets $budgets): RedirectResponse
    {
        $data = $request->validate([
            'coa_id' => ['required', Rule::exists('coas', 'id')->where('institution_id', Tenant::currentId())->whereIn('type', ['Expense', 'Liability'])],
            'amount' => ['required', 'numeric', 'min:1'],
            'description' => ['required', 'string', 'max:255'],
            'payee' => ['nullable', 'string', 'max:255'],
            'expense_date' => ['required', 'date', 'before_or_equal:today'],
            'payment_method' => ['required', 'in:Cash,Bank,Mobile_Money'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'same_reference' => ['nullable', 'boolean'],
            'branch_id' => ['nullable', Tenant::exists('branches')],
            ...self::taxFields(),
        ]);

        $expense = $this->costs->expense((int) Tenant::require(), $data, $request->user()->id);
        $over = $budgets->overrun($expense->institution_id, $expense->coa_id, $expense->branch_id, $expense->expense_date);

        return back()->with('success', implode(' ', array_filter([
            'Expense of TZS '.number_format((float) $expense->amount).' recorded.',
            $expense->handed() < (float) $expense->amount ? 'TZS '.number_format($expense->handed()).' goes to '.$expense->payee.', and the rest is tax to hand over.' : null, $over,
        ])));
    }

    public function reverse(Request $request, Expense $expense): RedirectResponse
    {
        $this->costs->reverseExpense($expense, $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'], $request->user()->id);

        return back()->with('success', 'Expense reversed. The correcting journal is dated today.');
    }

    /** @return array<string, list<mixed>> The receipt, the taxes and the months of a cost; bills ask for the same. */
    public static function taxFields(): array
    {
        return [
            'tin' => ['nullable', 'string', 'max:20'],
            'receipt_no' => ['nullable', 'string', 'max:60'],
            'vat' => ['nullable', 'numeric', 'min:0'],
            'vat_claimed' => ['nullable', 'boolean'],
            'withholding' => ['nullable', Rule::in(array_keys(Taxes::KINDS))],
            'vat_kept' => ['nullable', Rule::in(array_keys(Taxes::VAT_KINDS))],
            'spread_months' => ['nullable', 'integer', 'between:1,60'],
        ];
    }
}

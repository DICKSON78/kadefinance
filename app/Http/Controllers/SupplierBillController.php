<?php

namespace App\Http\Controllers;

use App\Models\Branch;
use App\Models\Coa;
use App\Models\PrepaidCost;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\Vendor;
use App\Services\Budgets;
use App\Services\ControlAccounts;
use App\Services\Costs;
use App\Services\Taxes;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** What the office owes its suppliers: a bill is a cost when it arrives and stays a debt until it is paid. */
class SupplierBillController extends Controller
{
    private const FILTERS = ['unpaid' => 'Unpaid', 'late' => 'Past due', 'paid' => 'Paid', 'all' => 'All'];

    public function __construct(private readonly Costs $costs, private readonly Taxes $taxes) {}

    public function index(Request $request, ControlAccounts $control): View
    {
        $show = array_key_exists($request->query('show', 'unpaid'), self::FILTERS) ? $request->query('show', 'unpaid') : 'unpaid';
        $unpaid = SupplierBill::unpaid()->get();
        $ages = ['Not due yet' => [0, 0], '1 to 30 days late' => [1, 30], '31 to 60 days late' => [31, 60], 'More than 60 days late' => [61, PHP_INT_MAX]];

        return view('accounting.bills', [
            'show' => $show,
            'filters' => self::FILTERS,
            'bills' => SupplierBill::with('account', 'branch', 'payments')
                ->when($show === 'unpaid', fn ($query) => $query->unpaid())
                ->when($show === 'late', fn ($query) => $query->unpaid()->whereDate('due_date', '<', today()))
                ->when($show === 'paid', fn ($query) => $query->whereNull('reversed_at')->whereColumn('paid', '>=', 'amount'))
                ->when($request->filled('search'), fn ($query) => $query->where(fn ($match) => $match->where('supplier', 'like', '%'.$request->query('search').'%')->orWhere('bill_no', 'like', '%'.$request->query('search').'%')))
                ->orderBy('due_date', in_array($show, ['unpaid', 'late'], true) ? 'asc' : 'desc')->orderByDesc('id')->listing(search: false),
            'waiting' => $unpaid->unique('supplier')->count(), 'unpaid' => $unpaid->count(),
            'owed' => $unpaid->sum(fn (SupplierBill $bill) => $bill->left()),
            'late' => $unpaid->filter(fn (SupplierBill $bill) => $bill->daysLate() > 0)->sum(fn (SupplierBill $bill) => $bill->left()),
            'soon' => $unpaid->filter(fn (SupplierBill $bill) => $bill->due_date->betweenIncluded(today(), today()->addDays(7)))->sum(fn (SupplierBill $bill) => $bill->left()),
            'ages' => collect($ages)->map(fn (array $range) => $unpaid->filter(fn (SupplierBill $bill) => $bill->daysLate() >= $range[0] && $bill->daysLate() <= $range[1])->sum(fn (SupplierBill $bill) => $bill->left()))->filter(),
            'vendors' => Vendor::where('is_active', true)->orderBy('name')->get(['name', 'tin', 'withholding']), 'rules' => $this->taxes->rules((int) Tenant::currentId()),
            'accounts' => Coa::where('is_active', true)->where('type', 'Expense')->when(Tenant::currentId(), fn ($query, $id) => $query->whereNotIn('id', $control->ids($id)))->orderBy('code')->get(['id', 'name']),
            'branches' => Branch::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, Budgets $budgets): RedirectResponse
    {
        $data = $request->validate([
            'supplier' => ['required', 'string', 'max:255'],
            // The same bill typed twice would be paid twice.
            'bill_no' => ['required', 'string', 'max:100', Rule::unique('supplier_bills')->where('institution_id', Tenant::currentId())->where('supplier', $request->input('supplier'))->whereNull('reversed_at')],
            'description' => ['required', 'string', 'max:255'],
            'coa_id' => ['required', Rule::exists('coas', 'id')->where('institution_id', Tenant::currentId())->where('type', 'Expense')],
            'amount' => ['required', 'numeric', 'min:1'],
            'bill_date' => ['required', 'date', 'before_or_equal:today'],
            'due_date' => ['required', 'date', 'after_or_equal:bill_date'],
            'branch_id' => ['nullable', Tenant::exists('branches')],
            ...ExpenseController::taxFields(),
        ], ['bill_no.unique' => 'This bill of the supplier is already recorded.']);

        $bill = $this->costs->bill((int) Tenant::require(), $data, $request->user()->id);
        $over = $budgets->overrun($bill->institution_id, $bill->coa_id, $bill->branch_id, $bill->bill_date);

        return back()->with('success', trim('Bill of TZS '.number_format($bill->amount).' recorded. '.$over));
    }

    public function show(SupplierBill $bill): View
    {
        return view('accounting.bill', [
            'bill' => $bill->load(['account', 'branch', 'vendor', 'loan', 'payments', 'documents.checker']),
            'ahead' => PrepaidCost::where('source', 'supplier_bill')->where('source_id', $bill->id)->withSum('releases', 'amount')->first(),
        ]);
    }

    public function pay(Request $request, SupplierBill $bill): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'paid_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$bill->bill_date->toDateString()],
            'payment_method' => ['required', 'in:Cash,Bank,Mobile_Money'],
            'reference_no' => ['nullable', 'string', 'max:100'],
            'same_reference' => ['nullable', 'boolean'],
        ]);

        $payment = $this->costs->pay($bill, $data, $request->user()->id);

        return back()->with('success', 'Payment of TZS '.number_format($payment->amount).' recorded.'.($payment->handed() < $payment->amount ? ' TZS '.number_format($payment->handed()).' goes to '.$bill->supplier.', and the rest is tax to hand over.' : ''));
    }

    public function reversePayment(Request $request, SupplierPayment $payment): RedirectResponse
    {
        $this->costs->reversePayment($payment, $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'], $request->user()->id);

        return back()->with('success', 'Payment reversed. The bill is owed again.');
    }

    public function reverse(Request $request, SupplierBill $bill): RedirectResponse
    {
        $this->costs->reverseBill($bill, $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'], $request->user()->id);

        return back()->with('success', 'Bill reversed.');
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Coa;
use App\Models\SupplierBill;
use App\Services\JournalPoster;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** What the office owes its suppliers: a bill is a cost when it arrives and stays a debt until it is paid. */
class SupplierBillController extends Controller
{
    private const FILTERS = ['unpaid' => 'Unpaid', 'late' => 'Past due', 'paid' => 'Paid', 'all' => 'All'];

    public function index(Request $request): View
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
            'suppliers' => SupplierBill::distinct()->orderBy('supplier')->pluck('supplier'),
            'accounts' => Coa::where('is_active', true)->where('type', 'Expense')->orderBy('code')->get(['id', 'name']),
            'branches' => Branch::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request, JournalPoster $journals): RedirectResponse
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
        ], ['bill_no.unique' => 'This bill of the supplier is already recorded.']);

        DB::transaction(function () use ($data, $request, $journals): void {
            $bill = SupplierBill::create([...$data, 'created_by' => $request->user()->id]);
            $journals->post($journals->supplierBill($bill));
            AuditLog::record('CREATE', $bill, $bill->bill_no, "Bill from {$bill->supplier}, TZS ".number_format($bill->amount));
        });

        return back()->with('success', 'Bill of TZS '.number_format((float) $data['amount']).' recorded.');
    }

    public function pay(Request $request, SupplierBill $bill, JournalPoster $journals): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'paid_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$bill->bill_date->toDateString()],
            'payment_method' => ['required', 'in:Cash,Bank,Mobile_Money'],
            'reference_no' => ['nullable', 'string', 'max:100'],
        ]);

        try {
            DB::transaction(function () use ($bill, $data, $request, $journals): void {
                $bill = SupplierBill::whereKey($bill->id)->lockForUpdate()->firstOrFail();
                if ($data['amount'] > $bill->left()) {
                    throw new \DomainException('Only TZS '.number_format($bill->left()).' is still owed on this bill.');
                }

                $payment = $bill->payments()->create([...$data, 'institution_id' => $bill->institution_id, 'created_by' => $request->user()->id]);
                $bill->update(['paid' => round($bill->paid + $payment->amount, 2)]);
                $journals->post($journals->supplierPayment($payment));
                AuditLog::record('PAY', $bill, $bill->bill_no, "Paid {$bill->supplier} TZS ".number_format($payment->amount));
            });
        } catch (\DomainException $problem) {
            return back()->withErrors(['general' => $problem->getMessage()]);
        }

        return back()->with('success', 'Payment of TZS '.number_format((float) $data['amount']).' recorded.');
    }

    public function reverse(Request $request, SupplierBill $bill, JournalPoster $journals): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        DB::transaction(function () use ($bill, $data, $request, $journals): void {
            $bill = SupplierBill::whereKey($bill->id)->lockForUpdate()->firstOrFail();
            abort_if($bill->loan_id !== null, 409, 'This bill is for the goods of a loan. Take the payout of the loan back instead.');
            abort_if($bill->reversed_at !== null || $bill->paid > 0, 409, 'A bill that was paid or already reversed cannot be reversed.');

            if ($journal = $journals->existing('supplier_bill', $bill->id)) {
                $journals->post($journals->reversal($journal, 'supplier_bill_reversal', $bill->id, $data['reason'], $request->user()->id));
            }
            $bill->update(['reversed_at' => now(), 'reversal_reason' => $data['reason']]);
            AuditLog::record('REVERSE', $bill, $bill->bill_no, "Reversed the bill of {$bill->supplier}: ".$data['reason']);
        });

        return back()->with('success', 'Bill reversed.');
    }
}

<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Http\Controllers\VendorController;
use App\Models\AuditLog;
use App\Models\Expense;
use App\Models\SupplierBill;
use App\Models\SupplierPayment;
use App\Models\Vendor;
use App\Models\WithheldTax;
use App\Services\Taxes;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Everybody the office buys from: what we owe them, what we paid, and the tax kept back in their name. */
class SupplierController extends Controller
{
    public function index(): View
    {
        $unpaid = SupplierBill::unpaid()->get();
        $year = today()->startOfYear();

        return view('accounting.suppliers', [
            'suppliers' => Vendor::orderByDesc('is_active')->orderBy('name')->listing(),
            'owed' => $unpaid->groupBy('vendor_id')->map(fn ($bills) => $bills->sum(fn (SupplierBill $bill) => $bill->left())),
            'late' => $unpaid->sum(fn (SupplierBill $bill) => $bill->daysLate() > 0 ? $bill->left() : 0),
            'total' => Vendor::count(), 'active' => Vendor::where('is_active', true)->count(), 'noTin' => Vendor::where('is_active', true)->whereNull('tin')->count(),
            'paid' => (float) SupplierPayment::whereNull('reversed_at')->whereDate('paid_on', '>=', $year)->sum('amount') + (float) Expense::whereNotNull('vendor_id')->whereNull('reversed_at')->whereDate('expense_date', '>=', $year)->sum('amount'),
        ]);
    }

    public function show(Vendor $supplier): View
    {
        $bills = $supplier->bills()->whereNull('reversed_at')->get();
        $expenses = Expense::where('vendor_id', $supplier->id)->whereNull('reversed_at')->get(['id', 'amount']);

        return view('accounting.supplier', [
            'supplier' => $supplier->load('documents.checker'),
            'bills' => $supplier->bills()->with('account')->latest('bill_date')->latest('id')->listing(),
            'expenses' => Expense::where('vendor_id', $supplier->id)->with('account')->latest('expense_date')->limit(10)->get(),
            'taxes' => WithheldTax::standing()->with('payment')->where('vendor_id', $supplier->id)->latest('withheld_on')->latest('id')->limit(12)->get(),
            'owed' => $bills->sum(fn (SupplierBill $bill) => $bill->left()), 'late' => $bills->filter(fn (SupplierBill $bill) => $bill->daysLate() > 0)->count(),
            'billed' => (float) $bills->sum('amount'), 'count' => $bills->count(), 'spent' => (float) $expenses->sum('amount'), 'times' => $expenses->count(),
            'kept' => (float) WithheldTax::where('vendor_id', $supplier->id)->sum('amount'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $supplier = Vendor::create(VendorController::data($request) + $this->taxData($request) + ['for_loans' => false, 'institution_id' => Tenant::idForCreate(), 'created_by' => $request->user()->id, 'is_active' => true]);
        AuditLog::record('CREATE', $supplier, $supplier->name, 'New supplier, paid at '.$supplier->placeName());

        return redirect()->route('accounting.suppliers.show', $supplier)->with('success', $supplier->name.' is added.');
    }

    public function update(Request $request, Vendor $supplier): RedirectResponse
    {
        $before = [$supplier->placeName(), $supplier->name];
        $supplier->update(VendorController::data($request, $supplier) + $this->taxData($request) + ['is_active' => $request->boolean('is_active')]);
        if ($supplier->name !== $before[1]) {
            // Unpaid bills are looked for by this name.
            $supplier->bills()->update(['supplier' => $supplier->name]);
        }
        AuditLog::record('UPDATE', $supplier, $supplier->name, $before[0] === $supplier->placeName() ? 'Supplier changed'.AuditLog::changes($supplier) : 'Paid at '.$supplier->placeName().', before that '.$before[0]);

        return back()->with('success', 'Saved.');
    }

    /** @return array<string, mixed> */
    private function taxData(Request $request): array
    {
        return $request->validate(['vrn' => ['nullable', 'string', 'max:20'], 'withholding' => ['nullable', Rule::in(array_keys(Taxes::KINDS))]]);
    }
}

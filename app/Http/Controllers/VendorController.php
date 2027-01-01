<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Loan;
use App\Models\SupplierBill;
use App\Models\Vendor;
use App\Services\GoodsLoans;
use App\Support\MoneyPlaces;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** The shops and dealers that are paid for what borrowers take. */
class VendorController extends Controller
{
    public function index(): View
    {
        $running = Loan::where('gives', GoodsLoans::GOODS)->whereIn('status', ['Disbursed', 'Active']);
        $bills = SupplierBill::whereNotNull('loan_id')->unpaid()->get();

        return view('loans.vendors', [
            'vendors' => Vendor::where('for_loans', true)->withCount(['loans' => fn ($query) => $query->whereNotNull('disbursement_date')])->withSum(['loans' => fn ($query) => $query->whereNotNull('disbursement_date')], 'disbursed_amount')->orderByDesc('is_active')->orderBy('name')->listing(),
            'owed' => $bills->groupBy('vendor_id')->map(fn ($same) => $same->sum(fn (SupplierBill $bill) => $bill->left())),
            'late' => $bills->sum(fn (SupplierBill $bill) => $bill->daysLate() > 0 ? $bill->left() : 0),
            'total' => Vendor::where('for_loans', true)->count(), 'active' => Vendor::where('for_loans', true)->where('is_active', true)->count(),
            'given' => (float) Loan::where('gives', GoodsLoans::GOODS)->whereNotNull('disbursement_date')->sum('disbursed_amount'), 'loans' => (clone $running)->count(),
            'notDelivered' => (clone $running)->whereHas('goods', fn ($query) => $query->whereNull('delivered_on'))->with(['client', 'vendor', 'goods'])->oldest('disbursement_date')->get(),
        ]);
    }

    public function show(Vendor $vendor): View
    {
        $paidOut = $vendor->loans()->whereNotNull('disbursement_date')->get();
        $running = $paidOut->whereIn('status', ['Disbursed', 'Active']);

        return view('loans.vendor', [
            'vendor' => $vendor, 'loans' => $vendor->loans()->with(['client', 'goods'])->latest('id')->listing(),
            'bills' => $vendor->bills()->with('loan')->unpaid()->orderBy('due_date')->get(),
            'given' => (float) $paidOut->sum('disbursed_amount'), 'count' => $paidOut->count(), 'running' => $running->count(),
            'owedByBorrowers' => $running->sum('outstanding_principal'), 'late' => $running->filter(fn (Loan $loan) => $loan->daysOverdue() > 30)->count(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // Somebody the office already buys from may sell to borrowers as well.
        $known = Vendor::where('for_loans', false)->where('name', $request->input('name'))->first();
        if ($known) {
            $known->update(self::data($request, $known) + ['for_loans' => true, 'is_active' => true]);
            AuditLog::record('UPDATE', $known, $known->name, 'A supplier of the office now also sells goods to borrowers');

            return redirect()->route('loans.vendors.show', $known)->with('success', $known->name.' is added.');
        }
        $vendor = Vendor::create(self::data($request) + ['institution_id' => Tenant::idForCreate(), 'created_by' => $request->user()->id, 'is_active' => true]);
        AuditLog::record('CREATE', $vendor, $vendor->name, 'Sells goods to borrowers, paid at '.$vendor->placeName());

        return redirect()->route('loans.vendors.show', $vendor)->with('success', $vendor->name.' is added.');
    }

    /** Loans that wait for their payout still name the old account, so the change shows up when they are paid. */
    public function update(Request $request, Vendor $vendor): RedirectResponse
    {
        $before = $vendor->placeName();
        $vendor->update(self::data($request, $vendor) + ['is_active' => $request->boolean('is_active')]);
        AuditLog::record('UPDATE', $vendor, $vendor->name, $before === $vendor->placeName() ? 'Seller changed'.AuditLog::changes($vendor) : 'Paid at '.$vendor->placeName().', before that '.$before);

        return back()->with('success', 'Saved.');
    }

    /** @return array<string, mixed> */
    public static function data(Request $request, ?Vendor $vendor = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Tenant::unique('vendors', 'name')->ignore($vendor)],
            'sells' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:255'],
            'tin' => ['nullable', 'string', 'max:20'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:255'],
            'payout_method' => ['required', Rule::in(array_keys(MoneyPlaces::METHODS))],
            ...MoneyPlaces::rules('payout_method', $request->input('payout_method')),
        ], ['name.unique' => 'There is already a seller with this name.'], MoneyPlaces::labels());

        return [...$data, ...($data['payout_method'] === 'Cash' ? ['payout_provider' => null, 'payout_account' => null, 'payout_name' => null] : [])];
    }
}

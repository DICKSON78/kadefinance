<?php

namespace App\Http\Controllers;

use App\Models\FundingPartner;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanTransfer;
use App\Services\LoanTransfers;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/** Running loans sold to investors, and bought back. */
class LoanTransferController extends Controller
{
    public function __construct(private readonly LoanTransfers $transfers) {}

    public function index(): View
    {
        $sold = LoanTransfer::whereIn('status', [LoanTransfer::SOLD, LoanTransfer::RETURNING])->with('loan')->get()->filter(fn (LoanTransfer $transfer) => in_array($transfer->loan?->status, ['Disbursed', 'Active'], true));
        $done = LoanTransfer::whereNotNull('sale_adjustment_id')->get();

        return view('accounting.sold_loans', [
            'transfers' => LoanTransfer::with(['loan.client', 'partner'])->latest('id')->listing(),
            'running' => $sold->count(), 'withBorrowers' => $sold->sum(fn (LoanTransfer $transfer) => $transfer->loan->partnerPrincipal((float) $transfer->loan->outstanding_principal)),
            'price' => $done->sum('price'), 'gain' => $done->sum(fn (LoanTransfer $transfer) => $transfer->gain()), 'waiting' => LoanTransfer::whereIn('status', [LoanTransfer::WAITING, LoanTransfer::RETURNING])->count(),
        ]);
    }

    /** Choose the loans and the terms. */
    public function create(Request $request): View
    {
        $data = $request->validate(['product_id' => ['nullable', 'integer'], 'late' => ['nullable', 'integer', 'min:0', 'max:3650'], 'loan' => ['nullable', 'integer']]);
        $loans = $this->transfers->sellable()->with(['client', 'product'])
            ->withSum('schedules as owed', DB::raw('principal - paid_principal'))
            ->when($data['loan'] ?? null, fn (Builder $query, $id) => $query->whereKey($id))
            ->when($data['product_id'] ?? null, fn (Builder $query, $id) => $query->where('product_id', $id))
            ->when(isset($data['late']), fn (Builder $query) => $query->where(fn (Builder $days) => $days->whereNull('days_overdue')->orWhere('days_overdue', '<=', $data['late'])))
            ->orderBy('loan_no')->limit(200)->get();

        return view('accounting.sell_loans', [
            'loans' => $loans, 'chosen' => $data, 'partners' => FundingPartner::where('is_active', true)->orderBy('name')->get(), 'products' => LoanProduct::orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'funding_partner_id' => ['required', Tenant::exists('funding_partners')], 'loans' => ['required', 'array', 'min:1', 'max:200'], 'loans.*' => ['integer', 'distinct', Tenant::exists('loans')],
            'share_percent' => ['required', 'numeric', 'gt:0', 'max:100'], 'interest_percent' => ['required', 'numeric', 'between:0,100'], 'fee_percent' => ['required', 'numeric', 'between:0,100'],
            'price_percent' => ['required', 'numeric', 'gt:0', 'max:200'], 'sells_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
        ], ['loans.required' => 'Choose at least one loan.', 'sells_on.after_or_equal' => 'A sale cannot be of a past day.']);
        $partner = FundingPartner::findOrFail($data['funding_partner_id']);
        $terms = collect($data)->only(['share_percent', 'interest_percent', 'fee_percent', 'price_percent', 'sells_on'])->all();

        try {
            // The investor buys all of them or none.
            $done = DB::transaction(fn () => Loan::whereKey($data['loans'])->orderBy('id')->get()->map(fn (Loan $loan) => $this->transfers->sell($loan, $partner, $terms, $request->user()->id)));
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['general' => $e->getMessage()]);
        }
        $what = $done->count().' '.str('loan')->plural($done->count());

        return redirect()->route('accounting.sold_loans')->with('success', $done->first()->status === LoanTransfer::SOLD
            ? $what.' sold to '.$partner->name.' for TZS '.number_format($done->sum('price')).'.'
            : $what.' will be sold to '.$partner->name.' on '.$done->first()->sells_on->format('d M Y').'.');
    }

    public function back(Request $request, LoanTransfer $transfer): RedirectResponse
    {
        $data = $request->validate(['returns_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'], 'return_price_percent' => ['required', 'numeric', 'gt:0', 'max:200']], ['returns_on.after_or_equal' => 'A loan cannot come back on a past day.']);

        return $this->attempt(fn () => $this->transfers->buyBack($transfer, $data['returns_on'], (float) $data['return_price_percent'], $request->user()->id),
            $data['returns_on'] <= today()->toDateString() ? 'The loan is ours again.' : 'The loan comes back on that day.');
    }

    public function callOff(LoanTransfer $transfer): RedirectResponse
    {
        return $this->attempt(fn () => $this->transfers->callOff($transfer), 'Called off.');
    }

    private function attempt(callable $work, string $done): RedirectResponse
    {
        try {
            $work();
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', $done);
    }
}

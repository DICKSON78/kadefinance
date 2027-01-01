<?php

namespace App\Http\Controllers;

use App\Models\ClientRefund;
use App\Models\Loan;
use App\Models\SavingsAccount;
use App\Services\ClientRefunds;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Money that belongs to borrowers who paid more than they owed. */
class ClientRefundController extends Controller
{
    public function __construct(private readonly ClientRefunds $refunds) {}

    public function index(): View
    {
        $waiting = $this->refunds->waiting();
        $given = fn (string $since) => ClientRefund::whereNull('reversed_at')->whereDate('paid_on', '>=', $since)->toBase()->selectRaw('COUNT(*) as number, COALESCE(SUM(amount), 0) as amount')->first();

        return view('loans.refunds', [
            'waiting' => $waiting, 'month' => $given(today()->startOfMonth()->toDateString()), 'year' => $given(today()->startOfYear()->toDateString()), 'refunds' => ClientRefund::with('loan.client')->latest('id')->listing(),
            'savings' => SavingsAccount::whereIn('client_id', $waiting->pluck('loan.client_id'))->where('status', 'Active')->get(['id', 'account_no', 'client_id'])->groupBy('client_id'),
        ]);
    }

    public function store(Request $request, Loan $loan): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'], 'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'payment_method' => ['required', 'in:Cash,Bank,Mobile_Money,Savings'],
            'from_deposit' => ['nullable', 'boolean'], 'from_insurance' => ['nullable', 'boolean'], 'reference' => ['nullable', 'string', 'max:100'], 'savings_account_id' => ['nullable', 'required_if:payment_method,Savings', Tenant::exists('savings_accounts')],
        ]);
        try {
            $this->refunds->pay($loan, $data, $request->user()->id);
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', 'TZS '.number_format((float) $data['amount']).' given back.');
    }

    public function reverse(Request $request, ClientRefund $refund): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];
        try {
            $this->refunds->reverse($refund, $reason, $request->user()->id);
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', 'Reversed.');
    }
}

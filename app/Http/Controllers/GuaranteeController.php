<?php

namespace App\Http\Controllers;

use App\Models\Loan;
use App\Models\LoanGuarantee;
use App\Models\SavingsAccount;
use App\Services\Guarantees;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Savings held behind a loan. */
class GuaranteeController extends Controller
{
    public function __construct(private readonly Guarantees $guarantees) {}

    public function store(Request $request, Loan $loan): RedirectResponse
    {
        $data = $request->validate(['savings_account_id' => ['required', Tenant::exists('savings_accounts')], 'amount' => ['required', 'numeric', 'min:1']]);

        return $this->attempt(fn () => $this->guarantees->add($loan, SavingsAccount::findOrFail($data['savings_account_id']), round((float) $data['amount'], 2), $request->user()->id), 'The savings are held for this loan.');
    }

    public function release(LoanGuarantee $guarantee): RedirectResponse
    {
        return $this->attempt(fn () => $this->guarantees->release($guarantee), 'The savings are free again.');
    }

    public function take(Request $request, LoanGuarantee $guarantee): RedirectResponse
    {
        $amount = (float) $request->validate(['amount' => ['required', 'numeric', 'min:1']])['amount'];

        return $this->attempt(fn () => $this->guarantees->take($guarantee, $amount, $request->user()->id), 'TZS '.number_format($amount).' of the held savings paid the loan.');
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

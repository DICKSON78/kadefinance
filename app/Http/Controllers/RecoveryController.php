<?php

namespace App\Http\Controllers;

use App\Models\Loan;
use App\Models\LoanRecovery;
use App\Services\Recoveries;
use App\Support\Csv;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Loans that were written off, and what still comes back on them. */
class RecoveryController extends Controller
{
    public function index(Request $request, Recoveries $recoveries): View|StreamedResponse
    {
        $loans = Loan::where('status', 'Written_Off')->with('client', 'loanOfficer')->withSum(['recoveries as recovered' => fn ($query) => $query->standing()], 'amount')
            ->latest('written_off_at')->latest('id')->get()->map(fn (Loan $loan): array => ['loan' => $loan, 'owed' => $recoveries->owed($loan), 'recovered' => (float) $loan->recovered]);

        if ($request->boolean('csv')) {
            return Csv::download('written-off-loans-'.today()->toDateString().'.csv', collect([['Loan', 'Borrower', 'Written off on', 'Reason', 'Owed then', 'Recovered', 'Still owed']])
                ->concat($loans->map(fn (array $row) => [$row['loan']->loan_no, $row['loan']->client?->full_name, $row['loan']->written_off_at?->toDateString(), $row['loan']->write_off_reason, $row['owed'], $row['recovered'], max(0, $row['owed'] - $row['recovered'])])));
        }

        return view('loans.written_off', [
            'loans' => $loans, 'thisQuarter' => (float) LoanRecovery::standing()->whereDate('paid_on', '>=', today()->startOfQuarter())->sum('amount'),
        ]);
    }

    public function reverse(Request $request, LoanRecovery $recovery, Recoveries $recoveries): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];
        try {
            $recoveries->reverse($recovery, $reason, $request->user()->id);
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', $recovery->receipt_no.' has been reversed.');
    }
}

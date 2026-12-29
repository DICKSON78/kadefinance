<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Loan;
use App\Models\LoanSale;
use App\Services\SalesLoans;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** What a business that repays from its sales has sold. */
class LoanSalesController extends Controller
{
    public function store(Request $request, Loan $loan, SalesLoans $sales): RedirectResponse
    {
        abort_unless((float) $loan->sales_share > 0 && in_array($loan->status, ['Disbursed', 'Active'], true), 404);
        $data = $request->validate(['starts_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$loan->disbursement_date->toDateString()], 'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on', 'before_or_equal:today'], 'sales' => ['required', 'numeric', 'min:0', 'max:100000000000']]);
        try {
            $sale = $sales->report($loan, $data, $request->user()->id);
        } catch (\DomainException $problem) {
            return back()->withInput()->withErrors(['general' => $problem->getMessage()]);
        }

        return back()->with('success', 'TZS '.number_format((float) $sale->due).' of these sales is for the loan.');
    }

    public function destroy(LoanSale $sale): RedirectResponse
    {
        AuditLog::record('DELETE', $sale->loan, $sale->loan->loan_no, 'Sales of '.$sale->starts_on->format('d M').' to '.$sale->ends_on->format('d M Y').' removed, TZS '.number_format((float) $sale->sales));
        $sale->delete();

        return back()->with('success', 'Removed.');
    }
}

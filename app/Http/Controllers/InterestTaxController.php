<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\InstitutionSetting;
use App\Models\InterestTax;
use App\Models\InterestTaxPayment;
use App\Services\InterestTaxes;
use App\Support\Csv;
use App\Support\Tenant;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Withholding tax on the interest of savers. */
class InterestTaxController extends Controller
{
    public function __construct(private readonly InterestTaxes $taxes) {}

    public function index(): View
    {
        return view('savings.interest_tax', [
            'months' => $this->taxes->months(), 'rate' => InterestTaxes::rate((int) Tenant::currentId()),
            'paidThisYear' => (float) InterestTaxPayment::whereDate('paid_on', '>=', today()->startOfYear())->sum('amount'),
            'payments' => InterestTaxPayment::latest('paid_on')->limit(12)->get(),
        ]);
    }

    public function setRate(Request $request): RedirectResponse
    {
        $data = $request->validate(['rate' => ['required', 'numeric', 'between:0,50']]);
        $institution = Tenant::institution();
        InstitutionSetting::setValue($institution->id, InterestTaxes::SETTING, (string) (float) $data['rate']);
        AuditLog::record('UPDATE', $institution, $institution->code, 'Tax kept back from interest: '.(float) $data['rate'].'%');

        return back()->with('success', $data['rate'] > 0 ? (float) $data['rate'].'% is now kept back from interest.' : 'No tax is kept back from interest.');
    }

    public function pay(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'month' => ['required', 'date_format:Y-m'], 'payment_method' => ['required', 'in:Cash,Bank,Mobile_Money'], 'reference' => ['nullable', 'string', 'max:100'],
            'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
        ]);

        try {
            $payment = $this->taxes->handOver((int) Tenant::currentId(), $data['month'], $data['payment_method'], $data['reference'] ?? null, $data['paid_on'], $request->user()->id);
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', 'TZS '.number_format((float) $payment->amount).' is recorded as handed over.');
    }

    /** Who the tax of a month was kept back from, for the return. */
    public function download(string $month): Response
    {
        abort_unless(preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $month) === 1, 404);
        $first = now()->createFromFormat('!Y-m', $month);
        $rows = InterestTax::with('client')->whereDate('withheld_on', '>=', $first)->whereDate('withheld_on', '<=', $first->copy()->endOfMonth())->orderBy('withheld_on')->get();

        return Csv::download("interest-tax-{$month}.csv", collect([['Date', 'Client no', 'Name', 'ID number', 'Account', 'Interest', 'Rate %', 'Tax']])->concat($rows->map(fn (InterestTax $row) => [
            $row->withheld_on->toDateString(), $row->client?->client_no, $row->client?->full_name, $row->client?->id_number, $row->record_no, $row->interest, $row->rate, $row->tax,
        ])));
    }
}

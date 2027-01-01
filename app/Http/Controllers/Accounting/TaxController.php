<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Coa;
use App\Models\IncomeTaxYear;
use App\Models\Institution;
use App\Models\TaxPayment;
use App\Models\WithheldTax;
use App\Services\BooksRoutine;
use App\Services\IncomeTaxes;
use App\Services\InterestTaxes;
use App\Services\JournalPoster;
use App\Services\MoneyAccounts;
use App\Services\PdfPaper;
use App\Services\TaxDesk;
use App\Services\Taxes;
use App\Support\Csv;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Taxes of the institution: what is owed, when it is due, what was kept back, and the income tax of each year. */
class TaxController extends Controller
{
    public function __construct(private readonly TaxDesk $desk, private readonly Taxes $taxes, private readonly IncomeTaxes $income) {}

    public function index(MoneyAccounts $money): View
    {
        $institution = $this->institution();
        $months = collect(array_keys(TaxDesk::MONTHLY))->flatMap(fn (string $tax) => $this->desk->months($institution->id, $tax));
        $owed = $months->where('owed', '>', 0)->map(fn (array $row) => ['key' => $row['tax'], 'name' => $row['name'], 'period' => CarbonImmutable::parse($row['month'].'-01')->format('F Y'), 'month' => $row['month'], 'owed' => $row['owed'], 'due' => $row['due'], 'url' => null]);
        $payroll = Coa::where('code', JournalPoster::TAX_PAYABLE)->value('id');

        return view('accounting.taxes', [
            'owed' => $owed->concat($this->elsewhere($institution))->sortBy('due')->values(),
            'payroll' => $payroll ? -$money->balance($payroll) : 0.0,
            'payments' => TaxPayment::with('creator')->latest('paid_on')->latest('id')->listing(),
            'paidThisYear' => (float) TaxPayment::standing()->whereDate('paid_on', '>=', today()->startOfYear())->sum('amount'),
            'rules' => $this->taxes->rules($institution->id), 'incomeAccounts' => Coa::where('type', 'Income')->where('is_active', true)->orderBy('code')->get(['code', 'name']),
            'byThemselves' => BooksRoutine::isOn($institution->id),
        ]);
    }

    /** Taxes that have a page of their own. @return Collection<int, array<string, mixed>> */
    private function elsewhere(Institution $institution): Collection
    {
        $interest = $institution->isInsurer() ? collect() : app(InterestTaxes::class)->months()->where('owed', '>', 0)
            ->map(fn (array $row) => ['key' => 'interest', 'name' => 'Tax on the interest of savers', 'period' => $row['due']->subMonth()->format('F Y'), 'owed' => $row['owed'], 'due' => $row['due'], 'url' => route('savings.interest_tax')]);
        $parts = collect([today()->year - 1, today()->year])->flatMap(fn (int $year) => IncomeTaxYear::where('year', $year)->whereNotNull('estimate')->exists() ? $this->income->year($institution, $year)['parts'] : [])
            ->filter(fn (array $part) => $part['owed'] > 0 && $part['due'] <= today()->addMonths(3))
            ->map(fn (array $part) => ['key' => 'income', 'name' => 'Income tax, part '.substr($part['period'], -1).' of 4', 'period' => substr($part['period'], 0, 4), 'owed' => $part['owed'], 'due' => $part['due'], 'url' => route('accounting.income_tax', ['year' => substr($part['period'], 0, 4)])]);

        return $interest->concat($parts);
    }

    public function rules(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'rates' => ['required', 'array:'.implode(',', array_keys(Taxes::KINDS))], 'rates.*' => ['required', 'numeric', 'between:0,50'],
            'vat_rates' => ['required', 'array:'.implode(',', array_keys(Taxes::VAT_KINDS))], 'vat_rates.*' => ['required', 'numeric', 'between:0,18'],
            'vat_registered' => ['nullable', 'boolean'], 'vat_agent' => ['nullable', 'boolean'],
            'fee_tax' => ['required', 'in:none,vat,excise'], 'fee_rate' => ['nullable', 'required_unless:fee_tax,none', 'numeric', 'between:0,50'],
            'fee_from' => ['nullable', 'required_unless:fee_tax,none', 'date_format:Y-m'],
            'fee_codes' => ['nullable', 'required_unless:fee_tax,none', 'array'], 'fee_codes.*' => ['string', Rule::exists('coas', 'code')->where('institution_id', Tenant::currentId())->where('type', 'Income')],
        ], ['fee_from.required_unless' => 'Choose the first month the tax is counted from.', 'fee_codes.required_unless' => 'Choose at least one kind of fee.']);
        $this->taxes->save($this->institution(), ['vat_registered' => $request->boolean('vat_registered'), 'vat_agent' => $request->boolean('vat_agent')] + $data);

        return back()->with('success', 'Tax rules saved. They count for what is recorded from now on.');
    }

    public function pay(Request $request): RedirectResponse
    {
        $data = $request->validate(['tax' => ['required', Rule::in(array_keys(TaxDesk::MONTHLY))], 'month' => ['required', 'date_format:Y-m'], ...$this->paymentRules()]);
        $payment = $this->desk->handOver($this->institution()->id, $data['tax'], $data['month'], $data, $request->user()->id);

        return back()->with('success', TaxDesk::MONTHLY[$payment->tax][0].' of TZS '.number_format($payment->amount).' is recorded as handed over.');
    }

    public function reverse(Request $request, TaxPayment $payment): RedirectResponse
    {
        $this->desk->reverse($payment, $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'], $request->user()->id);

        return back()->with('success', 'Payment reversed. The tax is owed again.');
    }

    /** Whom tax was kept back from, for the return of a month and the certificates. */
    public function withheld(Request $request): View|Response
    {
        $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $rows = WithheldTax::when($request->query('month'), fn ($query, string $month) => $query->whereDate('withheld_on', '>=', $month.'-01')->whereDate('withheld_on', '<=', CarbonImmutable::parse($month.'-01')->endOfMonth()));
        if ($request->query('export') === 'csv') {
            return Csv::download('tax-kept-back-'.($request->query('month') ?? 'all').'.csv', [
                ['Date', 'Certificate', 'Paid to', 'TIN', 'Tax', 'Kind', 'What for', 'Price without VAT', 'Rate %', 'Kept back', 'Handed over on', 'Reference'],
                ...(clone $rows)->with('payment')->oldest('withheld_on')->get()->map(fn (WithheldTax $row) => [$row->withheld_on->toDateString(), $row->number(), $row->payee, $row->tin, TaxDesk::MONTHLY[$row->tax][0], Taxes::kindName($row), $row->what_for, $row->base, $row->rate, $row->amount, $row->payment?->paid_on->toDateString(), $row->payment?->reference]),
            ]);
        }

        return view('accounting.withheld', [
            'rows' => ($page = (clone $rows)->with('payment')->latest('withheld_on')->latest('id')->listing()),
            'standing' => WithheldTax::standing()->whereKey($page->modelKeys())->pluck('id')->all(),
            'total' => (float) (clone $rows)->sum('amount'), 'base' => (float) (clone $rows)->where('tax', WithheldTax::INCOME)->sum('base'), 'people' => (clone $rows)->distinct()->count('payee'),
            'waiting' => (float) (clone $rows)->whereNull('tax_payment_id')->sum('amount'), 'noTin' => (clone $rows)->whereNull('tin')->where('amount', '>', 0)->count(),
            'month' => $request->query('month'),
        ]);
    }

    public function certificate(WithheldTax $withheld): Response
    {
        abort_unless(WithheldTax::standing()->whereKey($withheld->id)->exists(), 404);

        return PdfPaper::show('accounting.withheld_pdf', ['row' => $withheld->load(['payment', 'vendor']), 'institution' => $withheld->institution_id ? Institution::find($withheld->institution_id) : null], $withheld->number().'.pdf');
    }

    public function income(Request $request): View
    {
        $request->validate(['year' => ['nullable', 'integer', 'between:2000,2100']]);
        $year = $request->integer('year') ?: today()->year;

        return view('accounting.income_tax', ['year' => $year] + $this->income->year($this->institution(), $year));
    }

    public function saveIncome(Request $request, int $year): RedirectResponse
    {
        abort_unless($year >= 2000 && $year <= 2100, 404);
        $data = $request->validate([
            'estimate' => ['nullable', 'numeric', 'min:0'],
            'adjustments' => ['nullable', 'array', 'max:40'], 'adjustments.*.label' => ['required_with:adjustments.*.amount', 'nullable', 'string', 'max:120'], 'adjustments.*.amount' => ['nullable', 'numeric'],
            'allowance' => ['nullable', 'numeric', 'min:0'], 'losses_used' => ['nullable', 'numeric', 'min:0'],
            'filed_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'reference' => ['nullable', 'string', 'max:100'],
        ]);
        if (array_key_exists('adjustments', $data)) {
            $data['adjustments'] = collect($data['adjustments'])->filter(fn (array $row) => (float) ($row['amount'] ?? 0) != 0)->map(fn (array $row) => ['label' => $row['label'], 'amount' => (float) $row['amount']])->values()->all();
            $data['losses_used'] = (float) ($data['losses_used'] ?? 0);

            // What was left as the books say keeps following the books.
            $books = $this->income->fromBooks($this->institution(), $year);
            $data['adjustments'] = $request->boolean('from_books') || $data['adjustments'] == $books['adjustments'] ? null : $data['adjustments'];
            $data['allowance'] = $request->boolean('from_books') || (float) ($data['allowance'] ?? 0) == $books['allowance'] ? null : $data['allowance'];
        }
        $this->income->save($this->institution(), $year, $data);

        return back()->with('success', "Income tax of {$year} saved.");
    }

    public function chargeIncome(Request $request, int $year): RedirectResponse
    {
        $change = $this->income->charge($this->institution(), $year, $request->user()->id);

        return back()->with('success', 'TZS '.number_format(abs($change)).($change > 0 ? ' was added to' : ' was taken from')." the tax of {$year} in the books.");
    }

    public function payIncome(Request $request, int $year): RedirectResponse
    {
        $data = $request->validate(['period' => ['required', Rule::in(["{$year}-Q1", "{$year}-Q2", "{$year}-Q3", "{$year}-Q4", "{$year}-END"])], 'amount' => ['required', 'numeric', 'min:1'], ...$this->paymentRules()]);
        $payment = $this->income->pay($this->institution()->id, $data, $request->user()->id);

        return back()->with('success', 'Income tax of TZS '.number_format($payment->amount).' is recorded as handed over.');
    }

    /** @return array<string, list<string>> */
    private function paymentRules(): array
    {
        return ['payment_method' => ['required', 'in:Cash,Bank,Mobile_Money'], 'reference' => ['nullable', 'string', 'max:100'], 'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today']];
    }

    private function institution(): Institution
    {
        Tenant::require();

        return Tenant::institution();
    }
}

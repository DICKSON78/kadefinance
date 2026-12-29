<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Models\Originator;
use App\Models\OriginatorPayment;
use App\Services\Originators;
use App\Support\Csv;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Agents, dealers and others who bring borrowers: how their loans do, and their commission. */
class OriginatorController extends Controller
{
    public function __construct(private readonly Originators $originators) {}

    public function index(Request $request): View|StreamedResponse
    {
        $rows = Originator::withCount('leads')->with(['loans' => fn ($loans) => $loans->whereNotNull('disbursement_date'), 'loans.schedules'])->orderByDesc('is_active')->orderBy('name')->get()->map(function (Originator $one): array {
            $running = $one->loans->whereIn('status', ['Disbursed', 'Active']);
            $owed = $running->sum('outstanding_principal');

            return ['one' => $one, 'loans' => $one->loans->count(), 'lent' => (float) $one->loans->sum('disbursed_amount'), 'outstanding' => $owed,
                // Principal of loans more than 30 days late, as in the portfolio reports.
                'risk' => $owed > 0 ? round($running->filter(fn (Loan $loan) => $loan->daysOverdue() > 30)->sum('outstanding_principal') / $owed * 100, 1) : 0.0, 'owed' => $one->owed()];
        });
        if ($request->query('export') === 'csv') {
            return Csv::download('who-brought-loans-'.today()->toDateString().'.csv', collect([['Name', 'Kind', 'Leads', 'Loans', 'Lent', 'Outstanding', 'At risk over 30 days %', 'Commission %', 'Commission owed']])
                ->concat($rows->map(fn (array $row) => [$row['one']->name, Originator::KINDS[$row['one']->kind], $row['one']->leads_count, $row['loans'], $row['lent'], $row['outstanding'], $row['risk'], $row['one']->commission_pct, $row['owed']])));
        }

        return view('loans.originators', ['rows' => $rows]);
    }

    public function show(Originator $originator): View
    {
        return view('loans.originator', ['originator' => $originator, 'owed' => $originator->owed(), 'loans' => $originator->loans()->with('client')->latest('id')->paginate(20), 'payments' => $originator->payments()->latest('id')->get(),
            'applyLink' => $originator->is_active && InstitutionSetting::getValue($originator->institution_id, 'apply_on') === '1' ? route('apply', ['code' => Tenant::institution()?->code, 'by' => $originator->id]) : null]);
    }

    public function store(Request $request): RedirectResponse
    {
        $originator = Originator::create($request->validate($this->rules()) + ['institution_id' => Tenant::idForCreate(), 'is_active' => true]);
        AuditLog::record('CREATE', $originator, $originator->name, 'Brings borrowers, '.$originator->commission_pct.'% commission');

        return back()->with('success', $originator->name.' is added.');
    }

    /** A new commission is for loans paid out from now on. */
    public function update(Request $request, Originator $originator): RedirectResponse
    {
        $originator->update($request->validate($this->rules($originator)) + ['is_active' => $request->boolean('is_active')]);
        AuditLog::record('UPDATE', $originator, $originator->name, $originator->commission_pct.'% commission');

        return back()->with('success', 'Saved.');
    }

    public function pay(Request $request, Originator $originator): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:1'], 'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'payment_method' => ['required', 'in:Cash,Bank,Mobile_Money'], 'reference' => ['nullable', 'string', 'max:100']]);

        return $this->attempt(fn () => $this->originators->pay($originator, $data, $request->user()->id), 'The commission is paid.');
    }

    public function reverse(Request $request, OriginatorPayment $payment): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];

        return $this->attempt(fn () => $this->originators->reverse($payment, $reason, $request->user()->id), 'The payment is reversed.');
    }

    private function attempt(callable $work, string $done): RedirectResponse
    {
        try {
            $work();
        } catch (\DomainException $problem) {
            return back()->withInput()->withErrors(['general' => $problem->getMessage()]);
        }

        return back()->with('success', $done);
    }

    /** @return array<string, list<mixed>> */
    private function rules(?Originator $originator = null): array
    {
        return ['name' => ['required', 'string', 'max:255', Rule::unique('originators')->where('institution_id', Tenant::idForCreate())->ignore($originator)], 'kind' => ['required', Rule::in(array_keys(Originator::KINDS))],
            'phone' => ['nullable', 'string', 'max:20'], 'email' => ['nullable', 'email', 'max:255'], 'commission_pct' => ['required', 'numeric', 'between:0,50']];
    }
}

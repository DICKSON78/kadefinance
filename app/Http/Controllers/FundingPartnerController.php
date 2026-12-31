<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\FundingPartner;
use App\Models\Loan;
use App\Models\PartnerPayment;
use App\Services\LossCover;
use App\Services\Partners;
use App\Support\Csv;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Lenders who share our loans, and what we owe them. */
class FundingPartnerController extends Controller
{
    public function __construct(private readonly Partners $partners, private readonly LossCover $cover) {}

    public function index(): View
    {
        return view('accounting.partners', [
            'partners' => FundingPartner::withCount(['loans as running' => fn ($query) => $query->whereIn('status', ['Disbursed', 'Active'])])->orderBy('name')->get()
                ->map(fn (FundingPartner $partner): array => ['partner' => $partner, 'balance' => $this->partners->balance($partner), 'outstanding' => $this->partners->outstanding($partner)]),
        ]);
    }

    public function show(Request $request, FundingPartner $partner): View|StreamedResponse
    {
        $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $from = $request->query('from') ? CarbonImmutable::parse($request->query('from')) : CarbonImmutable::today()->startOfMonth();
        $to = $request->query('to') ? CarbonImmutable::parse($request->query('to')) : CarbonImmutable::today();
        $all = $this->partners->movements($partner, $to);
        $opening = round((float) $all->where('date', '<', $from->toDateString())->sum('amount'), 2);
        $rows = $all->where('date', '>=', $from->toDateString())->values();

        if ($request->boolean('csv')) {
            return Csv::download('partner-statement-'.$to->toDateString().'.csv', collect([['Date', 'What', 'Loan', 'Principal', 'Interest', 'Fees', 'Amount'], [$from->toDateString(), 'Opening balance', '', '', '', '', $opening]])
                ->concat($rows->map(fn (array $row) => [$row['date'], $row['what'], $row['loan']?->loan_no, $row['principal'], $row['interest'], $row['fees'], $row['amount']]))
                ->push([$to->toDateString(), 'Closing balance', '', '', '', '', round($opening + $rows->sum('amount'), 2)]));
        }

        return view('accounting.partner', [
            'partner' => $partner, 'from' => $from, 'to' => $to, 'opening' => $opening, 'rows' => $rows, 'balance' => $this->partners->balance($partner), 'outstanding' => $this->partners->outstanding($partner),
            'coverLeft' => $this->cover->left($partner), 'claimable' => $this->cover->claimable($partner)->map(fn (Loan $loan): array => ['loan' => $loan, 'days' => $loan->daysOverdue(), 'ours' => $this->cover->ours($loan)]), 'claims' => $partner->claims()->with('loan')->latest('id')->get(),
            'payments' => $partner->payments()->latest('id')->limit(20)->get(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Tenant::require();
        $partner = FundingPartner::create($this->validated($request) + ['created_by' => $request->user()->id]);
        AuditLog::record('CREATE', $partner, $partner->name, "Added the lending partner {$partner->name}");

        return redirect()->route('accounting.partners.show', $partner)->with('success', $partner->name.' added.');
    }

    /** New terms are for new loans. A loan keeps the terms it was paid out with. */
    public function update(Request $request, FundingPartner $partner): RedirectResponse
    {
        $partner->update($this->validated($request) + ['is_active' => $request->boolean('is_active')]);
        AuditLog::record('UPDATE', $partner, $partner->name, "Changed the lending partner {$partner->name}");

        return back()->with('success', $partner->name.' saved.');
    }

    public function pay(Request $request, FundingPartner $partner): RedirectResponse
    {
        $data = $request->validate([
            'direction' => ['required', 'in:in,out'], 'amount' => ['required', 'numeric', 'min:1'], 'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'payment_method' => ['required', 'in:Cash,Bank,Mobile_Money'], 'reference' => ['nullable', 'string', 'max:100'],
        ]);
        try {
            $this->partners->pay($partner, $data, $request->user()->id);
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', 'TZS '.number_format((float) $data['amount']).($data['direction'] === 'in' ? ' received from ' : ' paid to ').$partner->name.'.');
    }

    /** Ask the partner to carry the loss on a loan that is very late. */
    public function claim(Request $request, FundingPartner $partner, Loan $loan): RedirectResponse
    {
        try {
            $claim = $this->cover->claim($partner, $loan, $request->user()->id);
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', 'TZS '.number_format($claim->amount).' is claimed from '.$partner->name.'.');
    }

    public function reverse(Request $request, PartnerPayment $payment): RedirectResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];
        try {
            $this->partners->reverse($payment, $reason, $request->user()->id);
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', 'Reversed.');
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'], 'contact_person' => ['nullable', 'string', 'max:255'], 'phone' => ['nullable', 'string', 'max:40'], 'email' => ['nullable', 'email', 'max:255'],
            'cover_pct' => ['sometimes', 'required', 'numeric', 'between:0,100'], 'cover_days' => ['sometimes', 'required', 'integer', 'between:1,3650'],
            'share_percent' => ['required', 'numeric', 'min:0', 'max:100'], 'interest_percent' => ['required', 'numeric', 'min:0', 'max:100'], 'fee_percent' => ['sometimes', 'required', 'numeric', 'between:0,100'], 'notes' => ['nullable', 'string', 'max:1000'],
        ]);
    }
}

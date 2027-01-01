<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ClientRefund;
use App\Models\InsuranceClaim;
use App\Models\Insurer;
use App\Models\InsurerPayment;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Services\JournalPoster;
use App\Services\ListCards;
use App\Services\PdfPaper;
use App\Services\RepaymentService;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** Insurance taken on loans when they are paid out: the fee, and what it covers. */
class InsuranceController extends Controller
{
    private const OPEN = ['Disbursed', 'Active'];

    public function index(): View
    {
        $since = now()->startOfMonth()->subMonths(5);
        $recent = $this->insured()->whereDate('disbursement_date', '>=', $since)->get(['id', 'disbursement_date', 'insurance_fee', 'disbursed_amount']);
        $open = Loan::whereIn('status', self::OPEN);
        $openLoans = (clone $open)->count();
        $covered = (clone $open)->where('insurance_fee', '>', 0);
        $coveredLoans = (clone $covered)->count();

        $fees = (float) $this->insured()->sum('insurance_fee');
        $value = (float) $this->insured()->sum('disbursed_amount');

        return view('insurance.index', [
            'fees' => $fees,
            'averageRate' => $value > 0 ? round($fees / $value * 100, 2) : null,
            'openLoans' => $openLoans,
            'coveredLoans' => $coveredLoans,
            'coveredValue' => (float) $covered->sum('disbursed_amount'),
            'coverage' => $openLoans > 0 ? round($coveredLoans / $openLoans * 100, 1) : null,
            'monthlyFees' => $this->monthly($recent, 'insurance_fee'),
            'monthlyValue' => $this->monthly($recent, 'disbursed_amount'),
            'recentLoans' => $this->insured()->with('client', 'product')->latest('disbursement_date')->latest('id')->limit(6)->get(),
            'byProduct' => $this->insured()->with('product')->selectRaw('product_id, SUM(insurance_fee) as fees')->groupBy('product_id')->orderByDesc('fees')->limit(5)->get(),
            'openClaims' => InsuranceClaim::whereIn('status', ['Submitted', 'Approved'])->count(),
            'premiumsOwed' => round((float) Loan::sum('insurance_premium') - (float) ClientRefund::where('from_insurance', true)->whereNull('reversed_at')->sum('premium_part') - (float) InsurerPayment::sum('amount'), 2),
            'productsWithout' => LoanProduct::where('is_active', true)->where(fn (Builder $query) => $query->whereNull('insurance_pct')->orWhere('insurance_pct', '<=', 0))->count(),
        ]);
    }

    public function loans(Request $request): View
    {
        $cover = $request->query('cover') === 'none' ? 'none' : 'insured';
        $loans = $cover === 'none'
            ? Loan::whereIn('status', self::OPEN)->where(fn (Builder $query) => $query->whereNull('insurance_fee')->orWhere('insurance_fee', '<=', 0))
            : $this->insured();

        return view('insurance.loans', ['cards' => app(ListCards::class)->coveredLoans(),
            'cover' => $cover,
            'loans' => $loans->with('client', 'product')->latest('disbursement_date')->latest('id')->listing(),
        ]);
    }

    public function insurers(): View
    {
        return view('insurance.insurers', [
            'insurers' => Insurer::withCount(['loans', 'claims'])->withSum('loans', 'insurance_premium')->withSum('payments', 'amount')->withSum('returned as returned_sum_premium_part', 'client_refunds.premium_part')->orderBy('name')->get(),
            'payments' => InsurerPayment::with('insurer')->latest('paid_on')->latest('id')->limit(20)->get(),
        ]);
    }

    public function saveInsurer(Request $request, ?Insurer $insurer = null): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('insurers')->where('institution_id', Tenant::currentId())->ignore($insurer)],
            'policy_no' => ['nullable', 'string', 'max:100'],
            'covers' => ['nullable', 'string', 'max:255'],
            'commission_pct' => ['required', 'numeric', 'between:0,100'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:255'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        $isNew = $insurer === null;
        $insurer ??= new Insurer;
        $insurer->fill([...$data, 'is_active' => $request->boolean('is_active', true)])->save();
        AuditLog::record($isNew ? 'CREATE' : 'UPDATE', $insurer, $insurer->policy_no, ($isNew ? 'Added' : 'Changed').' insurer '.$insurer->name);

        return back()->with('success', $insurer->name.' saved.');
    }

    /** Hand over premiums collected on loans. */
    public function payInsurer(Request $request, Insurer $insurer, JournalPoster $journals): RedirectResponse
    {
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'paid_on' => ['required', 'date', 'before_or_equal:today'],
            'payment_method' => ['required', 'in:Cash,Bank,Mobile_Money'],
            'reference' => ['nullable', 'string', 'max:100'],
        ]);

        DB::transaction(function () use ($insurer, $data, $request, $journals): void {
            $insurer = Insurer::whereKey($insurer->id)->lockForUpdate()->firstOrFail();
            if ($data['amount'] > $insurer->premiumsOwed()) {
                throw ValidationException::withMessages(['amount' => 'Only TZS '.number_format($insurer->premiumsOwed()).' is owed to '.$insurer->name.'.']);
            }

            $payment = $insurer->payments()->create([...$data, 'created_by' => $request->user()->id]);
            $journals->post($journals->insurerPayment($payment));
            AuditLog::record('PAY', $payment, $data['reference'] ?? null, 'Paid '.$insurer->name.' premiums of TZS '.number_format((float) $data['amount']));
        });

        return back()->with('success', 'Premiums paid to '.$insurer->name.'.');
    }

    public function claims(Request $request): View
    {
        $status = in_array($request->query('status'), ['Submitted', 'Approved', 'Rejected', 'Paid'], true) ? $request->query('status') : null;

        return view('insurance.claims', [
            'status' => $status,
            'counts' => InsuranceClaim::selectRaw('status, COUNT(*) as claims')->groupBy('status')->pluck('claims', 'status'),
            'claims' => InsuranceClaim::with('loan.client', 'insurer', 'documents')->when($status, fn ($query) => $query->where('status', $status))->latest('id')->listing(),
            'paid' => (float) InsuranceClaim::where('status', 'Paid')->sum('amount_paid'),
            'loans' => $this->insured()->whereIn('status', self::OPEN)->with('client')->orderBy('loan_no')->get(['id', 'loan_no', 'client_id']),
        ]);
    }

    public function storeClaim(Request $request, RepaymentService $repayments): RedirectResponse
    {
        $data = $request->validate([
            'loan_id' => ['required', Tenant::exists('loans')],
            'event' => ['required', Rule::in(InsuranceClaim::EVENTS)],
            'event_date' => ['required', 'date', 'before_or_equal:today'],
            'details' => ['nullable', 'string', 'max:1000'],
        ]);

        $loan = Loan::findOrFail($data['loan_id']);
        $problem = match (true) {
            ! in_array($loan->status, self::OPEN, true) || $loan->insurance_fee <= 0 => 'Only an open loan with an insurance fee can be claimed for.',
            $loan->disbursement_date->gt($data['event_date']) => 'The event happened before the loan was paid out.',
            $loan->claims()->whereIn('status', ['Submitted', 'Approved'])->exists() => 'This loan already has an open claim.',
            default => null,
        };
        if ($problem) {
            throw ValidationException::withMessages(['loan_id' => $problem]);
        }

        $claim = InsuranceClaim::create([
            ...$data,
            'claim_no' => 'CLM-'.str_pad((string) ((InsuranceClaim::withoutGlobalScopes()->max('id') ?? 0) + 1), 5, '0', STR_PAD_LEFT),
            'insurer_id' => $loan->insurer_id,
            'amount_claimed' => $repayments->payoffAmount($loan, now()),
            'institution_id' => $loan->institution_id,
            'created_by' => $request->user()->id,
        ]);
        AuditLog::record('CREATE', $claim, $claim->claim_no, "Claim on {$loan->loan_no}: {$claim->event}");

        return redirect()->route('insurance.claims.show', $claim)->with('success', $claim->claim_no.' is open for TZS '.number_format((float) $claim->amount_claimed).'. Now add its papers.');
    }

    public function claim(Request $request, InsuranceClaim $claim): View
    {
        return view('insurance.claim', ['claim' => $claim->load(['loan.client', 'loan.product', 'insurer', 'documents.author']), 'canManage' => $request->user()->can('insurance.manage')]);
    }

    /** It leaves with all its papers, or comes back. */
    public function sendClaim(Request $request, InsuranceClaim $claim): RedirectResponse
    {
        $data = $request->validate(['sent_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$claim->event_date->toDateString()], 'insurer_reference' => ['nullable', 'string', 'max:80']]);
        if ($claim->status !== 'Submitted' || ! $claim->insurer_id) {
            throw new \DomainException('There is nothing to send for this claim.');
        }
        if ($missing = $claim->missing()) {
            throw new \DomainException('Add first: '.implode(', ', $missing).'.');
        }
        $claim->update($data);
        AuditLog::record('SEND', $claim, $claim->claim_no, "Claim {$claim->claim_no} sent to {$claim->insurer->name}");

        return back()->with('success', 'Sent to '.$claim->insurer->name.'. We remind you if no answer comes in '.InsuranceClaim::FOLLOW_DAYS.' days.');
    }

    public function followClaim(Request $request, InsuranceClaim $claim): RedirectResponse
    {
        $data = $request->validate(['on' => ['required', 'date', 'before_or_equal:today'], 'note' => ['required', 'string', 'max:500']], [], ['note' => 'answer']);
        if ($claim->status !== 'Submitted' || ! $claim->sent_on) {
            throw new \DomainException('Only a claim that waits for the insurer is followed up.');
        }
        $claim->update(['follow_ups' => [...$claim->follow_ups ?? [], $data + ['by' => $request->user()->name]]]);

        return back()->with('success', 'Written down.');
    }

    /** What goes to the insurer with the papers. */
    public function claimLetter(InsuranceClaim $claim): Response
    {
        return PdfPaper::show('insurance.claim_pdf', ['claim' => $claim->load(['loan.client', 'loan.product', 'insurer', 'documents']), 'institution' => Tenant::institution()], $claim->claim_no.'.pdf');
    }

    public function decideClaim(Request $request, InsuranceClaim $claim): RedirectResponse
    {
        abort_unless($claim->status === 'Submitted', 409, 'This claim has already been decided.');
        if ($claim->insurer_id && ! $claim->sent_on) {
            throw new \DomainException('Send the claim to '.$claim->insurer->name.' first. Their answer comes after that.');
        }
        $data = $request->validate([
            'status' => ['required', 'in:Approved,Rejected'],
            'decision_note' => ['nullable', 'required_if:status,Rejected', 'string', 'max:500'],
        ]);

        $claim->update([...$data, 'decided_on' => today()]);
        AuditLog::record(strtoupper($data['status']), $claim, $claim->claim_no, "Claim {$claim->claim_no} ".strtolower($data['status']));

        return back()->with('success', $claim->claim_no.' '.strtolower($data['status']).'.');
    }

    /** The claim money settles the loan. Anything above what is owed is held for the family. */
    public function settleClaim(Request $request, InsuranceClaim $claim, RepaymentService $repayments): RedirectResponse
    {
        $insurer = $claim->insurer;
        $data = $request->validate($insurer ? [
            'amount_paid' => ['required', 'numeric', 'min:1'],
            'payment_method' => ['required', 'in:Cash,Bank,Mobile_Money'],
        ] : []);

        DB::transaction(function () use ($claim, $data, $insurer, $repayments, $request): void {
            $claim = InsuranceClaim::whereKey($claim->id)->lockForUpdate()->firstOrFail();
            $loan = $claim->loan;
            abort_unless($claim->status === 'Approved', 409, 'Only an approved claim can be paid.');
            abort_unless(in_array($loan->status, self::OPEN, true), 409, 'The loan is no longer open.');

            $amount = $insurer ? round((float) $data['amount_paid']) : $repayments->payoffAmount($loan, now());
            $repayment = $repayments->record($loan, $amount, today(), $insurer ? $data['payment_method'] : JournalPoster::OWN_COVER,
                'Insurance claim '.$claim->claim_no, $request->user()->id, allowExcess: true);
            $claim->update(['status' => 'Paid', 'amount_paid' => $amount, 'paid_on' => today(), 'repayment_id' => $repayment->id]);
            AuditLog::record('PAY', $claim, $claim->claim_no, "Claim {$claim->claim_no} paid TZS ".number_format($amount).' to '.$loan->loan_no);
        });

        return back()->with('success', $claim->claim_no.' has been paid to the loan.');
    }

    /** Loans that were paid out with an insurance fee, whatever became of them. */
    private function insured(): Builder
    {
        return Loan::query()->whereNotNull('disbursement_date')->where('insurance_fee', '>', 0)
            ->whereNotIn('status', ['Pending', 'Approved_Level1', 'Approved', 'Rejected']);
    }

    /** @return Collection<string, float> The last six months; one without loans shows as zero. */
    private function monthly(Collection $loans, string $amount): Collection
    {
        $totals = $loans->groupBy(fn (Loan $loan) => $loan->disbursement_date->format('Y-m'))->map(fn ($month) => (float) $month->sum($amount));

        return collect(range(5, 0))->mapWithKeys(function (int $ago) use ($totals): array {
            $month = now()->startOfMonth()->subMonths($ago);

            return [$month->format('M') => $totals->get($month->format('Y-m'), 0.0)];
        });
    }
}

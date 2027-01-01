<?php

namespace App\Http\Controllers\Insurance;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Insurance\Claim;
use App\Models\Insurance\ClaimMovement;
use App\Models\Insurance\ClaimRule;
use App\Models\Insurance\LossReport;
use App\Models\Insurance\Policy;
use App\Services\Alerts;
use App\Services\Insurance\Claims;
use App\Services\Insurance\ClaimScreening;
use App\Services\PdfPaper;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class ClaimController extends Controller
{
    public function __construct(private Claims $claims) {}

    public function index(Request $request): View
    {
        $status = $request->query('status', 'open');
        $search = trim((string) $request->query('search'));
        $open = Claim::open()->with('movements')->get();

        return view('insurer.claims.index', [
            'claims' => Claim::with('policy.customer', 'policy.product', 'movements')
                ->when($status === 'open', fn ($query) => $query->open())
                ->when($status === 'flagged', fn ($query) => $query->whereKey($open->filter(fn (Claim $claim) => (bool) $claim->screening)->modelKeys()))
                ->when($status === 'late', fn ($query) => $query->whereKey($open->filter->isLate()->modelKeys()))
                ->when(in_array($status, ['Registered', 'Assessment', 'Approved', 'Settled', 'Rejected'], true), fn ($query) => $query->where('status', $status))
                ->when($search !== '', fn ($query) => $query->where(fn ($any) => $any->whereLike('claim_no', "%{$search}%")->orWhereLike('claimant_name', "%{$search}%")->orWhereHas('policy', fn ($policy) => $policy->whereLike('policy_no', "%{$search}%"))))
                ->latest('id')->listing(search: false),
            'status' => $status, 'open' => $open->count(), 'late' => $open->filter->isLate()->count(), 'flagged' => $open->filter(fn (Claim $claim) => (bool) $claim->screening)->count(), 'reserve' => $open->sum(fn (Claim $claim) => $claim->reserve()),
            'counts' => Claim::toBase()->when(Tenant::currentId(), fn ($query, $id) => $query->where('institution_id', $id))->selectRaw('status, COUNT(*) as number')->groupBy('status')->pluck('number', 'status'),
            'paidThisYear' => (float) ClaimMovement::where('type', 'Payment')->whereDate('moved_on', '>=', today()->startOfYear())->sum('amount'),
        ]);
    }

    /** First find the policy, then write down the loss. */
    public function create(Request $request): View
    {
        $search = trim((string) $request->query('search'));
        $report = $request->filled('report') ? LossReport::where('status', LossReport::NEW)->findOrFail($request->integer('report')) : null;
        $request->mergeIfMissing(array_filter(['policy' => $report?->policy_id]));
        $policy = $request->filled('policy') ? Policy::whereNotNull('policy_no')->with('customer', 'product', 'items', 'instalmentPlan', 'receipts', 'transactions')->findOrFail($request->integer('policy')) : null;

        return view('insurer.claims.create', [
            'policy' => $policy, 'search' => $search, 'report' => $report?->policy_id === $policy?->id ? $report : null,
            'found' => $policy || $search === '' ? collect() : Policy::whereNotNull('policy_no')->with('customer', 'product')
                ->where(fn ($any) => $any->whereLike('policy_no', "%{$search}%")->orWhereHas('customer', fn ($customer) => $customer->whereLike('name', "%{$search}%")->orWhereLike('phone', "%{$search}%"))->orWhereHas('items', fn ($item) => $item->whereLike('identifier', "%{$search}%")))
                ->latest('id')->limit(15)->get(),
        ]);
    }

    public function store(Request $request, Policy $policy): RedirectResponse
    {
        $data = $request->validate([
            'item_id' => ['nullable', 'integer', Rule::exists('ins_policy_items', 'id')->where('policy_id', $policy->id)],
            'loss_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:notified_on'], 'notified_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'cause' => ['required', 'string', 'max:255'], 'place' => ['nullable', 'string', 'max:255'], 'description' => ['nullable', 'string', 'max:3000'],
            'claimant_name' => ['required', 'string', 'max:255'], 'claimant_phone' => ['nullable', 'string', 'max:40'], 'estimate' => ['required', 'numeric', 'gt:0'],
            'report_id' => ['nullable', 'integer', Rule::exists('ins_loss_reports', 'id')->where('policy_id', $policy->id)->where('status', LossReport::NEW)],
        ], ['report_id.exists' => 'This report was already answered.'], ['loss_on' => 'date of loss', 'notified_on' => 'date reported']);
        $claim = DB::transaction(function () use ($policy, $data, $request): Claim {
            $claim = $this->claims->register($policy, collect($data)->except('report_id')->all());
            if ($data['report_id'] ?? null) {
                LossReport::whereKey($data['report_id'])->update(['status' => LossReport::REGISTERED, 'claim_id' => $claim->id, 'answered_by' => $request->user()->id, 'answered_at' => now()]);
            }

            return $claim;
        });
        AuditLog::record('CREATE', $claim, $claim->claim_no, "Claim on {$policy->policy_no}, TZS ".number_format((float) $claim->estimate));
        app(Alerts::class)->claimRegistered($claim);

        return redirect()->route('ins.claims.show', $claim)->with('success', "Claim {$claim->claim_no} is registered.");
    }

    public function show(Claim $claim): View
    {
        $claim->load('policy.customer', 'policy.product', 'policy.items', 'policy.instalmentPlan', 'policy.receipts', 'item', 'movements.author', 'shares.reinsurer', 'shares.treaty', 'cessions', 'decider', 'documents');

        return view('insurer.claims.show', ['claim' => $claim, 'payable' => $this->claims->payable($claim), 'overdueAtLoss' => $claim->policy->overdueOn($claim->loss_on->toDateString()), 'hasChecks' => ClaimRule::where('is_active', true)->exists(), 'fastLimit' => Claims::fastLimit($claim->institution_id)]);
    }

    /** Ask the company's questions again, for instance after a document came in. */
    public function screen(Claim $claim, ClaimScreening $screening): RedirectResponse
    {
        abort_unless($claim->isOpen(), 409, 'This claim is closed.');
        $found = count($screening->run($claim));

        return back()->with('success', $found === 0 ? 'Checked. Nothing to look at.' : "Checked. {$found} to look at.");
    }

    public function step(Request $request, Claim $claim): RedirectResponse
    {
        $data = $request->validate([
            'step' => ['required', Rule::in(Claims::DATED_STEPS)], 'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'],
            'assessor_name' => ['nullable', 'required_if:step,assessor_on', 'string', 'max:255'], 'assessor_phone' => ['nullable', 'string', 'max:40'],
            'assessed_amount' => ['nullable', 'required_if:step,report_on', 'numeric', 'min:0'], 'report_note' => ['nullable', 'string', 'max:1000'],
        ]);
        $extra = match ($data['step']) {
            'assessor_on' => ['assessor_name', 'assessor_phone'],
            'report_on' => ['assessed_amount', 'report_note'],
            default => [],
        };
        $this->claims->step($claim, $data['step'], $data['date'], $request->only($extra));
        AuditLog::record('UPDATE', $claim, $claim->claim_no, collect($claim->fresh()->steps())->firstWhere('key', $data['step'])['label']);
        if ($data['step'] === 'report_on') {
            app(Alerts::class)->claimWaits($claim);
        }

        return back()->with('success', 'Step saved.');
    }

    /** A small loss, worked out from the papers alone. */
    public function settleFast(Request $request, Claim $claim): RedirectResponse
    {
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'assessed_amount' => ['required', 'numeric', 'gt:0'], 'report_note' => ['required', 'string', 'max:1000'],
        ], [], ['assessed_amount' => 'loss', 'report_note' => 'explanation']);
        $this->claims->settleFast($claim, $data['date'], (float) $data['assessed_amount'], $data['report_note']);
        AuditLog::record('UPDATE', $claim, $claim->claim_no, 'Loss worked out without an assessor: TZS '.number_format((float) $data['assessed_amount']));
        app(Alerts::class)->claimWaits($claim);

        return back()->with('success', 'Saved. The claim now waits for a decision.');
    }

    /** The letter that tells the claimant why, in Swahili unless English is asked for. */
    public function refusalLetter(Request $request, Claim $claim): Response
    {
        abort_unless($claim->status === 'Rejected', 404);

        return PdfPaper::show('insurer.claims.refusal_pdf', [
            'claim' => $claim->load('policy.customer', 'policy.product', 'item'), 'institution' => Tenant::institution(), 'sw' => $request->query('lang') !== 'en',
        ], 'Refusal_'.$claim->claim_no.'.pdf');
    }

    public function refusalTold(Request $request, Claim $claim): RedirectResponse
    {
        abort_unless($claim->isUntold(), 409, 'The claimant was already told.');
        $data = $request->validate([
            'told_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.$claim->refused_on->toDateString()], 'told_how' => ['required', Rule::in(Claim::TOLD_HOW)],
        ]);
        $claim->update(['refusal_told_on' => $data['told_on'], 'refusal_told_how' => $data['told_how']]);
        AuditLog::record('UPDATE', $claim, $claim->claim_no, 'The claimant was told why the claim was refused: '.$data['told_how']);

        return back()->with('success', 'Written down. The claimant knows why.');
    }

    public function reserve(Request $request, Claim $claim): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:0'], 'note' => ['required', 'string', 'max:500']]);
        $this->claims->reserve($claim, (float) $data['amount'], $data['note']);
        AuditLog::record('UPDATE', $claim, $claim->claim_no, 'Reserve changed to TZS '.number_format((float) $data['amount']));

        return back()->with('success', 'The amount set aside is changed.');
    }

    public function decide(Request $request, Claim $claim): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])], 'amount' => ['nullable', 'required_if:decision,approve', 'numeric', 'gt:0'],
            'reason' => ['nullable', Rule::in(array_keys(Claim::REFUSALS))], 'note' => ['nullable', 'required_if:decision,reject', 'string', 'max:1000'],
        ]);
        if ($data['decision'] === 'approve') {
            $this->claims->approve($claim, (float) $data['amount'], $data['note'] ?? null);
        } else {
            $this->claims->reject($claim, $data['note'], $data['reason'] ?? null);
        }
        AuditLog::record(strtoupper($data['decision']), $claim, $claim->claim_no, $data['decision'] === 'approve' ? 'Claim approved for TZS '.number_format((float) $data['amount']) : "Claim rejected: {$data['note']}");
        app(Alerts::class)->claimDecided($claim->fresh());

        return back()->with('success', $data['decision'] === 'approve' ? 'Claim approved. Send the discharge voucher next.' : 'Claim rejected. Give the claimant the letter within '.Claim::TELL_DAYS.' days.');
    }

    public function reopen(Request $request, Claim $claim): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:0'], 'reason' => ['required', 'string', 'max:500']]);
        $this->claims->reopen($claim, (float) $data['amount'], $data['reason']);
        AuditLog::record('REOPEN', $claim, $claim->claim_no, "Opened again: {$data['reason']}");

        return back()->with('success', 'The claim is open again.');
    }

    public function pay(Request $request, Claim $claim): RedirectResponse
    {
        $movement = $this->claims->pay($claim, $this->money($request));
        AuditLog::record('PAY', $claim, $claim->claim_no, 'TZS '.number_format((float) $movement->amount)." paid to {$movement->payee}");

        return back()->with('success', 'Payment recorded.');
    }

    public function record(Request $request, Claim $claim): RedirectResponse
    {
        $type = $request->validate(['type' => ['required', Rule::in(['Fee', 'Recovery'])]])['type'];
        $movement = $this->claims->record($claim, $type, $this->money($request));
        AuditLog::record('PAYMENT', $claim, $claim->claim_no, "{$type} of TZS ".number_format((float) $movement->amount));

        return back()->with('success', $type === 'Fee' ? 'Fee recorded.' : 'Recovery recorded.');
    }

    /** The paper the claimant signs before being paid. */
    public function voucher(Claim $claim): View
    {
        abort_unless($claim->approved_amount !== null, 404);

        return view('insurer.claims.voucher', ['claim' => $claim->load('policy.customer', 'policy.product', 'item')]);
    }

    /** @return array{moved_on: string, amount: string, method: string, payee: string, reference: string|null, note: string|null} */
    private function money(Request $request): array
    {
        return $request->validate([
            'moved_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'amount' => ['required', 'numeric', 'gt:0'], 'method' => ['required', Rule::in(['Cash', 'Bank', 'Mobile_Money'])],
            'payee' => ['required', 'string', 'max:255'], 'reference' => ['nullable', 'string', 'max:120'], 'note' => ['nullable', 'string', 'max:500'],
        ]);
    }
}

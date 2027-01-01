<?php

namespace App\Http\Controllers\Insurance;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Insurance\Customer;
use App\Models\Insurance\Intermediary;
use App\Models\Insurance\Policy;
use App\Models\Insurance\PolicyItem;
use App\Models\Insurance\Product;
use App\Models\Insurance\Reinsurer;
use App\Services\Alerts;
use App\Services\Insurance\Rating;
use App\Services\Insurance\Reinsurance;
use App\Services\Insurance\Underwriting;
use App\Services\PdfPaper;
use App\Services\Stamp;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PolicyController extends Controller
{
    public function __construct(private Underwriting $underwriting) {}

    public function quotes(Request $request): View
    {
        $status = $request->query('status', 'open');
        $counts = Policy::whereIn('status', Policy::QUOTES)->toBase()->selectRaw('status, COUNT(*) as number')->groupBy('status')->pluck('number', 'status');

        return view('insurer.policies.quotes', [
            'quotes' => $this->search($request, Policy::whereIn('status', in_array($status, Policy::QUOTES, true) ? [$status] : ['Quotation', 'Referred', 'Approved']))->latest('id')->listing(search: false),
            'status' => $status, 'counts' => $counts,
        ]);
    }

    public function index(Request $request): View
    {
        $status = $request->query('status', 'In force');
        $today = today()->toDateString();
        $query = Policy::whereNotNull('policy_no')->when($status === 'In force', fn (Builder $any) => $any->inForce())
            ->when($status === 'Expired', fn (Builder $any) => $any->where('status', 'Active')->whereDate('ends_on', '<', $today))
            ->when($status === 'Not started', fn (Builder $any) => $any->where('status', 'Active')->whereDate('starts_on', '>', $today))
            ->when($status === 'Cancelled', fn (Builder $any) => $any->where('status', 'Cancelled'))
            ->when($request->filled('product'), fn (Builder $any) => $any->where('product_id', $request->integer('product')));

        return view('insurer.policies.index', [
            'policies' => $this->search($request, $query)->with('transactions', 'receipts')->latest('id')->listing(search: false),
            'status' => $status, 'products' => Product::orderBy('name')->get(['id', 'name']),
            'inForce' => Policy::inForce()->count(), 'sumInsured' => (float) Policy::inForce()->sum('sum_insured'), 'premium' => (float) Policy::inForce()->sum('premium'),
            'expiring' => Policy::inForce()->whereDate('ends_on', '<=', today()->addDays(60))->count(),
        ]);
    }

    /** Policies that end soon, or ended a month ago at most, and have no renewal yet. */
    public function renewals(Request $request): View
    {
        $days = in_array($request->integer('days'), [30, 60, 90], true) ? $request->integer('days') : 60;
        $policies = Policy::where('status', 'Active')->whereDate('ends_on', '>=', today()->subDays(30))->whereDate('ends_on', '<=', today()->addDays($days))
            ->with('customer', 'product', 'intermediary', 'renewal')->withCount(['claims' => fn ($query) => $query->whereNot('status', 'Rejected')])->orderBy('ends_on')->get();

        return view('insurer.policies.renewals', ['days' => $days, 'policies' => $policies->whereNull('renewal'), 'started' => $policies->whereNotNull('renewal')]);
    }

    public function create(Request $request): View
    {
        return $this->form(new Policy(['customer_id' => $request->integer('customer') ?: null, 'starts_on' => today(), 'months' => 12, 'instalments' => 1]));
    }

    public function store(Request $request): RedirectResponse
    {
        $policy = $this->underwriting->quote($this->validated($request));
        AuditLog::record('CREATE', $policy, $policy->quote_no, "Quotation for {$policy->customer->name}");

        return $this->afterQuote($policy);
    }

    public function edit(Policy $policy): View
    {
        abort_unless($policy->isQuote() && $policy->status !== 'Declined', 404);

        return $this->form($policy->load('items', 'beneficiaries'));
    }

    public function update(Request $request, Policy $policy): RedirectResponse
    {
        abort_unless($policy->isQuote() && $policy->status !== 'Declined', 404);
        $policy = $this->underwriting->quote($this->validated($request), $policy);
        AuditLog::record('UPDATE', $policy, $policy->quote_no, 'Quotation changed');

        return $this->afterQuote($policy);
    }

    public function show(Policy $policy, Reinsurance $reinsurance, Rating $rating): View
    {
        $policy->load(['product', 'customer.region', 'customer.district', 'intermediary', 'branch', 'facReinsurer', 'decider', 'author', 'renewedFrom', 'renewal', 'items', 'beneficiaries',
            'transactions.cessions.reinsurer', 'transactions.cessions.treaty', 'instalmentPlan', 'receipts.author', 'claims.movements', 'documents']);
        $plan = $policy->isQuote() ? $reinsurance->plan($policy) : null;

        return view('insurer.policies.show', [
            'policy' => $policy,
            'charges' => $rating->charges($policy, (float) $policy->premium, true),
            'plan' => $plan,
            'reinsurers' => Reinsurer::whereIn('id', collect($plan['parts'] ?? [])->pluck('reinsurer_id'))->pluck('name', 'id'),
            'unearned' => $policy->isQuote() || $policy->cancelled_on ? 0.0 : $rating->unearned($policy, today()),
        ]);
    }

    /** The quotation, or the policy as the contract it is. */
    public function document(Policy $policy, Rating $rating): Response
    {
        $policy->load('product', 'customer.region', 'customer.district', 'customer.ward', 'customer.street', 'intermediary', 'items', 'beneficiaries', 'transactions', 'instalmentPlan', 'receipts');
        $institution = Tenant::institution();
        $paper = ['policy' => $policy, 'institution' => $institution];

        if ($policy->isQuote()) {
            // One that still waits for approval, or was declined, carries no stamp.
            $stamp = in_array($policy->status, ['Quotation', 'Approved'], true) ? Stamp::onPaper($institution) : null;

            return PdfPaper::show('insurer.policies.quotation_pdf', $paper + ['money' => $rating->charges($policy, (float) $policy->premium, true), 'stamp' => $stamp], 'Quotation_'.$policy->quote_no.'.pdf');
        }

        // A policy shows what was charged so far.
        $charged = fn (string $what): float => (float) $policy->transactions->sum($what);

        return PdfPaper::contract('insurer.policies.policy_pdf', $paper + [
            'money' => ['premium' => $charged('premium'), 'vat' => $charged('vat'), 'levy' => $charged('levy'), 'stamp_duty' => $charged('stamp_duty'), 'total' => $policy->billed()],
            'stamp' => $policy->status === 'Cancelled' ? null : Stamp::onPaper($institution),
        ], 'Policy_'.$policy->policy_no.'.pdf');
    }

    /** What identifies a vehicle, and the sticker and cover note once the authority's system gave them. */
    public function vehicle(Request $request, Policy $policy, PolicyItem $item): RedirectResponse
    {
        abort_unless($item->policy_id === $policy->id, 404);
        $data = $request->validate(self::vehicleRules() + ['sticker_no' => ['nullable', 'string', 'max:60'], 'cover_note_no' => ['nullable', 'string', 'max:60']], [], ['made_in' => 'year', 'chassis' => 'chassis number']);
        $this->underwriting->vehiclePapers($policy, $item, $data);
        AuditLog::record('UPDATE', $policy, $policy->number(), 'Vehicle papers of '.($item->identifier ?? $item->description).' written');

        return back()->with('success', 'Saved.');
    }

    public function certificate(Policy $policy, PolicyItem $item): Response
    {
        return self::certificatePaper($policy, $item);
    }

    /** One vehicle that is covered, on one page. The customer can take it from their own page too. */
    public static function certificatePaper(Policy $policy, PolicyItem $item): Response
    {
        abort_unless($item->policy_id === $policy->id && $policy->status === 'Active' && $policy->product->isMotor() && $item->removed_on === null, 404);

        return PdfPaper::show('insurer.policies.certificate_pdf', ['policy' => $policy->load('customer', 'product'), 'item' => $item, 'institution' => Tenant::institution()], 'Certificate_'.$policy->policy_no.'_'.PolicyItem::plain($item->identifier).'.pdf');
    }

    /** @return array<string, list<mixed>> */
    private static function vehicleRules(string $at = ''): array
    {
        return [$at.'chassis' => ['nullable', 'string', 'max:40', 'regex:/^[A-Za-z0-9 -]+$/'], $at.'make' => ['nullable', 'string', 'max:60'], $at.'model' => ['nullable', 'string', 'max:60'], $at.'made_in' => ['nullable', 'integer', 'min:1950', 'max:'.(today()->year + 1)]];
    }

    public function decide(Request $request, Policy $policy): RedirectResponse
    {
        $data = $request->validate(['decision' => ['required', Rule::in(['approve', 'decline'])], 'note' => ['nullable', 'required_if:decision,decline', 'string', 'max:500']]);
        $accept = $data['decision'] === 'approve';
        // An underwriter may turn a risk down, but only a director accepts one that was referred.
        Gate::authorize($accept ? 'ins.approve' : 'ins.underwrite');
        $this->underwriting->decide($policy, $accept, $data['note'] ?? null);
        AuditLog::record($accept ? 'APPROVE' : 'DECLINE', $policy, $policy->quote_no, 'Quotation '.($accept ? 'approved' : 'declined'));
        app(Alerts::class)->quoteDecided($policy, $accept);

        return back()->with('success', $accept ? 'Approved. The policy can be issued.' : 'Quotation declined.');
    }

    public function issue(Policy $policy): RedirectResponse
    {
        $policy = $this->underwriting->issue($policy);
        if ($policy->status === 'Referred') {
            return $this->afterQuote($policy);
        }
        AuditLog::record('ISSUE', $policy, $policy->policy_no, "Policy issued for {$policy->customer->name}");

        return back()->with('success', "Policy {$policy->policy_no} is issued.");
    }

    public function endorse(Request $request, Policy $policy): RedirectResponse
    {
        $data = $request->validate([
            'action' => ['required', Rule::in(['add', 'change', 'remove'])],
            'effective_on' => ['required', 'date', 'before_or_equal:today', 'after_or_equal:'.today()->subDays(30)->toDateString()],
            'item_id' => ['nullable', 'required_unless:action,add', 'integer'],
            'description' => ['nullable', 'required_if:action,add', 'string', 'max:255'], 'identifier' => ['nullable', 'string', 'max:120'],
            'sum_insured' => ['nullable', 'required_unless:action,remove', 'numeric', 'gt:0', 'max:999999999999999'],
            'rate' => ['nullable', 'required_unless:action,remove', 'numeric', 'gt:0', 'max:100'],
            'note' => ['nullable', 'string', 'max:300'], ...self::vehicleRules(),
        ]);
        $note = $this->underwriting->endorse($policy, $data);
        AuditLog::record('ENDORSE', $policy, $policy->policy_no, "{$note->description}, TZS ".number_format((float) $note->total));

        return back()->with('success', $note->total < 0 ? 'Changed. TZS '.number_format(-$note->total).' comes off the premium.' : 'Changed. TZS '.number_format((float) $note->total).' was added to the premium.');
    }

    public function cancel(Request $request, Policy $policy): RedirectResponse
    {
        $data = $request->validate([
            'cancelled_on' => ['required', 'date', 'after_or_equal:'.today()->subDays(30)->toDateString(), 'before_or_equal:today'],
            'reason' => ['required', 'string', 'max:500'], 'refund' => ['required', 'boolean'],
        ]);
        $note = $this->underwriting->cancel($policy, $data['cancelled_on'], $data['reason'], $request->boolean('refund'));
        AuditLog::record('CANCEL', $policy, $policy->policy_no, "Policy cancelled: {$data['reason']}");

        return back()->with('success', 'Policy cancelled.'.($note->total < 0 ? ' TZS '.number_format(-$note->total).' of premium was given back.' : ''));
    }

    public function renew(Policy $policy): RedirectResponse
    {
        $renewal = $this->underwriting->renew($policy);
        AuditLog::record('RENEW', $renewal, $renewal->quote_no, "Renewal of {$policy->policy_no}");

        return $this->afterQuote($renewal);
    }

    private function afterQuote(Policy $policy): RedirectResponse
    {
        $redirect = redirect()->route('ins.policies.show', $policy);
        if ($policy->status !== 'Referred') {
            return $redirect->with('success', 'Quotation saved.');
        }
        app(Alerts::class)->quoteReferred($policy);

        return $redirect->with('success', 'Quotation saved and sent to a director for approval.');
    }

    private function form(Policy $policy): View
    {
        return view('insurer.policies.form', [
            'policy' => $policy,
            'customers' => Customer::orderBy('name')->get(['id', 'name', 'customer_no']),
            'products' => Product::where(fn ($query) => $query->where('is_active', true)->orWhere('id', $policy->product_id))->orderBy('name')->get(),
            'intermediaries' => Intermediary::where(fn ($query) => $query->where('is_active', true)->orWhere('id', $policy->intermediary_id))->orderBy('name')->get(),
            'reinsurers' => Reinsurer::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'branches' => Branch::orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** @param  Builder<Policy>  $query */
    private function search(Request $request, Builder $query): Builder
    {
        $search = trim((string) $request->query('search'));

        return $query->with('customer', 'product', 'intermediary')->when($search !== '', fn ($query) => $query->where(fn ($any) => $any
            ->whereLike('policy_no', "%{$search}%")->orWhereLike('quote_no', "%{$search}%")
            ->orWhereHas('customer', fn ($customer) => $customer->whereLike('name', "%{$search}%")->orWhereLike('phone', "%{$search}%"))
            ->orWhereHas('items', fn ($item) => $item->whereLike('identifier', "%{$search}%"))));
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $life = Product::find($request->integer('product_id'))?->isLife() ?? false;
        $data = $request->validate([
            'product_id' => ['required', 'integer', Tenant::exists('ins_products')],
            'customer_id' => ['required', 'integer', Tenant::exists('ins_customers')],
            'intermediary_id' => ['nullable', 'integer', Tenant::exists('ins_intermediaries')],
            'branch_id' => ['nullable', 'integer', Tenant::exists('branches')],
            'starts_on' => ['required', 'date', 'after_or_equal:'.today()->subDays(30)->toDateString(), 'before_or_equal:'.today()->addYear()->toDateString()],
            'months' => ['required', 'integer', 'min:1', 'max:120'],
            'instalments' => ['required', 'integer', 'min:1', 'max:12', 'lte:months'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.description' => ['required', 'string', 'max:255'], 'items.*.identifier' => ['nullable', 'string', 'max:120'],
            'items.*.sum_insured' => ['required', 'numeric', 'gt:0', 'max:999999999999999'], 'items.*.rate' => ['required', 'numeric', 'gt:0', 'max:100'], ...self::vehicleRules('items.*.'),
            'beneficiaries' => [Rule::requiredIf($life), 'nullable', 'array', 'max:20'],
            'beneficiaries.*.name' => [Rule::requiredIf($life), 'nullable', 'string', 'max:255'], 'beneficiaries.*.relationship' => [Rule::requiredIf($life), 'nullable', 'string', 'max:60'],
            'beneficiaries.*.phone' => ['nullable', 'string', 'max:40'], 'beneficiaries.*.share' => [Rule::requiredIf($life), 'nullable', 'numeric', 'gt:0', 'max:100'],
            'fac_reinsurer_id' => ['nullable', 'integer', Tenant::exists('ins_reinsurers')],
            'fac_rate' => ['nullable', 'required_with:fac_reinsurer_id', 'numeric', 'min:0', 'max:100'], 'fac_commission_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], [], ['items.*.chassis' => 'chassis number', 'items.*.made_in' => 'year', 'items.*.description' => 'item name', 'items.*.sum_insured' => 'sum insured', 'items.*.rate' => 'rate', 'beneficiaries.*.name' => 'beneficiary name', 'beneficiaries.*.relationship' => 'relationship', 'beneficiaries.*.share' => 'share']);

        if ($life && abs(collect($data['beneficiaries'])->sum('share') - 100) > 0.01) {
            throw ValidationException::withMessages(['beneficiaries' => 'The shares of the beneficiaries must add up to 100%.']);
        }

        return $data;
    }
}

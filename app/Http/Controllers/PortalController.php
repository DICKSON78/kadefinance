<?php

namespace App\Http\Controllers;

use App\Http\Middleware\ClientPages;
use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Complaint;
use App\Models\Institution;
use App\Models\Insurance\Customer;
use App\Models\Lead;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\OnlineMeetingPerson;
use App\Models\ShareAccount;
use App\Models\VicobaMember;
use App\Services\Alerts;
use App\Services\ClickpesaService;
use App\Services\ClientSignIn;
use App\Services\ClientStatement;
use App\Services\ComplaintDesk;
use App\Services\GatewayPayments;
use App\Services\LoanOffers;
use App\Services\RepaymentService;
use App\Services\SkipRequests;
use App\Services\VicobaPassbook;
use App\Support\Person;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/** The page where a client sees their own loans and savings, asks for a loan and pays. */
class PortalController extends Controller
{
    /** Loans a client is shown. A refused one was explained to them already. */
    private const SHOWN = ['Pending', 'Approved', 'Disbursed', 'Active', 'Paid', 'Written_Off'];

    public function __construct(private readonly ClientSignIn $signIn) {}

    public function form(Request $request): View|RedirectResponse
    {
        $institution = $this->institution($request);
        if (($request->session()->get($this->kept($institution))['institution'] ?? null) === $institution->id) {
            return redirect()->route($this->pages($institution).'.home', $institution->code);
        }

        return view('portal.sign_in', ['waiting' => $this->signIn->isWaiting($institution) && ! $request->boolean('again'), 'choose' => $this->choices($request)]);
    }

    public function sendCode(Request $request): RedirectResponse
    {
        $phone = $request->validate(['phone' => ['required', 'string', 'max:20', 'regex:/^\+?[0-9 ()-]{9,20}$/']], ['phone.*' => __('Write a phone number, such as 0712 345 678.')])['phone'];
        if (! $this->signIn->send($this->institution($request), $phone)) {
            throw ValidationException::withMessages(['phone' => __('Too many codes were asked for. Try again later.')]);
        }

        return redirect()->route($this->pages($this->institution($request)).'.sign_in', $this->institution($request)->code)->with('success', __('If this phone is on file with us, a code is on its way.'));
    }

    public function enter(Request $request): RedirectResponse
    {
        $institution = $this->institution($request);
        if ($request->filled('client')) {
            $client = $this->choices($request)->firstWhere('id', $request->integer('client'));
            abort_unless($client !== null, 403);

            return $this->open($request, $client);
        }
        $code = (string) preg_replace('/\D/', '', (string) $request->validate(['code' => ['required', 'string', 'max:20']])['code']);
        $people = $this->signIn->check($institution, $code);
        if (! $people || $people->isEmpty()) {
            throw ValidationException::withMessages(['code' => __('The code is wrong or too old.')]);
        }
        if ($people->count() === 1) {
            return $this->open($request, $people->first());
        }
        // One phone for a whole family: ask who it is.
        $request->session()->put('client_page_choice', ['institution' => $institution->id, 'clients' => $people->modelKeys(), 'until' => now()->addMinutes(5)->timestamp]);

        return redirect()->route($this->pages($institution).'.sign_in', $institution->code);
    }

    public function leave(Request $request): RedirectResponse
    {
        $institution = $this->institution($request);
        $request->session()->forget([$this->kept($institution), 'client_page_choice']);
        $request->session()->regenerate();

        return redirect()->route($this->pages($institution).'.sign_in', $institution->code);
    }

    public function language(Request $request, string $code, string $language): RedirectResponse
    {
        $request->session()->put('client_page_language', $language);

        return back();
    }

    public function home(Request $request): View
    {
        $client = $this->client($request);

        return view('portal.home', [
            'loans' => $client->loans()->with(['product', 'schedules', 'nextInstallment'])->whereIn('status', self::SHOWN)->orderByRaw("status in ('Disbursed', 'Active') desc")->latest('id')->get(),
            'savings' => $client->savingsAccounts()->with('product')->whereIn('status', ['Active', 'Dormant'])->get(),
            'shares' => ShareAccount::with('product.prices')->where('client_id', $client->id)->where('shares', '>', 0)->get(),
            'places' => $client->vicobaPlaces()->with('group')->whereHas('group', fn ($query) => $query->where('is_vicoba', true)->where('is_active', true))->where('is_active', true)->withSum(['loans as owed' => fn ($query) => $query->where('status', 'Open')], 'balance')->get(),
            'meetings' => $this->institution($request)->appInstalled('meetings') ? OnlineMeetingPerson::forClient($client)->whereHas('meeting', fn ($query) => $query->where('status', 'Live')->orWhere(fn ($query) => $query->where('status', 'Planned')->where('starts_at', '>=', today())))->with('meeting.group')->get()->sortBy('meeting.starts_at') : collect(),
            'asked' => Lead::open()->with('product')->where('client_id', $client->id)->get(),
        ]);
    }

    public function loan(Request $request, string $code, int $loan): View
    {
        $loan = $this->client($request)->loans()->with(['product', 'schedules' => fn ($rows) => $rows->orderBy('installment_no'), 'repayments' => fn ($rows) => $rows->latest('payment_date')->latest('id')])->whereIn('status', self::SHOWN)->findOrFail($loan);
        $isRunning = in_array($loan->status, ['Disbursed', 'Active'], true);

        $offers = app(LoanOffers::class);
        $terms = $loan->status === 'Approved' ? $offers->terms($loan) : null;

        return view('portal.loan', ['terms' => $terms, 'mark' => $terms ? $offers->mark($terms) : null, 'answer' => $terms ? $offers->answer($loan) : null, 'loan' => $loan, 'isRunning' => $isRunning, 'payoff' => $isRunning ? app(RepaymentService::class)->payoffAmount($loan, today()) : 0.0,
            'dueNow' => $isRunning ? (float) $loan->schedules->filter(fn ($row) => $row->due_date?->lte(today()))->sum('balance') : 0.0, 'maySkip' => $isRunning && app(SkipRequests::class)->whyNot($loan) === null, 'skips' => $loan->skipRequests, 'canPay' => $isRunning && app(ClickpesaService::class)->isConfigured($loan->institution_id)]);
    }

    /** What the member holds and owes in a savings group, and everything that was written for them. */
    public function group(Request $request, string $code, int $place, VicobaPassbook $passbook): View
    {
        $member = $this->place($request, $place);
        $group = $member->group;

        return view('portal.group', ['member' => $member, 'group' => $group, 'book' => $passbook->of($member, $request->integer('cycle') ?: null), 'next' => $group->cycle_status === 'Active' ? $group->nextMeeting() : null,
            'canPay' => app(ClickpesaService::class)->isConfigured($group->institution_id)]);
    }

    public function payGroupLoan(Request $request, string $code, int $place, int $loan, GatewayPayments $payments): RedirectResponse
    {
        $loan = $this->place($request, $place)->loans()->where('status', 'Open')->findOrFail($loan);
        $amount = round((float) $request->validate(['amount' => ['required', 'numeric', 'min:500']])['amount']);
        if ($amount > (float) $loan->balance) {
            throw ValidationException::withMessages(['amount' => __('This is more than what is owed.')]);
        }
        try {
            $sent = $payments->requestVicobaLoan($loan, $amount, null);
        } catch (\DomainException $problem) {
            throw ValidationException::withMessages(['amount' => __('The request could not be sent. Try again, or pay at the meeting.')]);
        }

        return back()->with('success', $sent['processed'] ? __('Your payment has arrived. Thank you.') : __('Look at your phone and confirm the payment.'));
    }

    private function place(Request $request, int $id): VicobaMember
    {
        return $this->client($request)->vicobaPlaces()->with(['group', 'client'])->whereHas('group', fn ($query) => $query->where('is_vicoba', true))->findOrFail($id);
    }

    /** Sends a request to the client's own phone. The payment counts when the gateway says it was made. */
    public function pay(Request $request, string $code, int $loan, GatewayPayments $payments): RedirectResponse
    {
        $loan = $this->client($request)->loans()->whereIn('status', ['Disbursed', 'Active'])->findOrFail($loan);
        $amount = round((float) $request->validate(['amount' => ['required', 'numeric', 'min:500']])['amount']);
        if ($amount > app(RepaymentService::class)->payoffAmount($loan, today())) {
            throw ValidationException::withMessages(['amount' => __('This is more than what is owed.')]);
        }
        try {
            $sent = $payments->requestLoan($loan, $amount, null);
        } catch (\DomainException $problem) {
            throw ValidationException::withMessages(['amount' => __('The request could not be sent. Try again, or pay at the office.')]);
        }

        return back()->with('success', $sent['processed'] ? __('Your payment has arrived. Thank you.') : __('Look at your phone and confirm the payment.'));
    }

    /** The borrower agrees to the terms of an approved loan, or does not want it. */
    public function offer(Request $request, string $code, int $loan, LoanOffers $offers): RedirectResponse
    {
        $client = $this->client($request);
        $loan = $client->loans()->where('status', 'Approved')->findOrFail($loan);
        $data = $request->validate(['answer' => ['required', 'in:yes,no'], 'agreed' => ['required_if:answer,yes', 'accepted_if:answer,yes'], 'seen' => ['required', 'string', 'size:64'], 'reason' => ['nullable', 'string', 'max:255']], ['agreed.*' => __('Tick that you have read the terms.')]);
        try {
            $offers->record($loan, $client, $data['answer'] === 'yes', $data['seen'], $data['reason'] ?? null, $request->ip(), $request->userAgent());
        } catch (\DomainException $problem) {
            throw ValidationException::withMessages(['answer' => __($problem->getMessage())]);
        }

        return back()->with('success', $data['answer'] === 'yes' ? __('Thank you. We will pay the loan out soon.') : __('We have received your answer.'));
    }

    /** Asks the office to move the next installment on by one period. */
    public function skip(Request $request, string $code, int $loan, SkipRequests $requests): RedirectResponse
    {
        $loan = $this->client($request)->loans()->whereIn('status', ['Disbursed', 'Active'])->findOrFail($loan);
        $reason = $request->validate(['reason' => ['required', 'string', 'max:255']])['reason'];
        try {
            $requests->ask($loan, $reason, true, null);
        } catch (\DomainException) {
            throw ValidationException::withMessages(['reason' => __('This cannot be asked for now. Talk to our office.')]);
        }

        return back()->with('success', __('We have received it. We will answer soon.'));
    }

    public function statement(Request $request, string $code, ClientStatement $statements): Response
    {
        $client = $this->client($request);
        $months = min(24, max(1, $request->integer('months', 6)));

        return response($statements->pdf($client, CarbonImmutable::today()->subMonthsNoOverflow($months), CarbonImmutable::today()), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="statement-'.$client->client_no.'.pdf"']);
    }

    public function askForm(): View
    {
        return view('portal.ask', ['products' => LoanProduct::where('is_active', true)->where('gives', '!=', 'Goods')->where('currency', 'TZS')->orderBy('name')->get()]);
    }

    public function ask(Request $request): RedirectResponse
    {
        $client = $this->client($request);
        $data = $request->validate(['product_id' => ['required', Tenant::exists('loan_products')->where('is_active', true)->whereNot('gives', 'Goods')->where('currency', 'TZS')], 'amount' => ['required', 'numeric', 'min:1000', 'max:100000000000'], 'tenor' => ['required', 'integer', 'min:1', 'max:600'], 'purpose' => ['required', 'string', 'max:255']]);
        if (Lead::open()->where('client_id', $client->id)->where('source', 'Portal')->exists()) {
            throw ValidationException::withMessages(['amount' => __('You have already asked for a loan. We will call you.')]);
        }
        $officer = $client->loans()->whereIn('status', ['Disbursed', 'Active'])->latest('id')->value('loan_officer_id');
        $lead = Lead::create($data + ['institution_id' => $client->institution_id, 'branch_id' => $client->branch_id, 'client_id' => $client->id, 'first_name' => $client->first_name, 'last_name' => $client->last_name, 'phone' => $client->phone, 'email' => $client->email, 'source' => 'Portal', 'status' => 'New', 'assigned_to' => $officer]);
        app(Alerts::class)->leadCame($lead);

        return redirect()->route('portal.home', $request->route('code'))->with('success', __('We have received it. We will call you.'));
    }

    /** The client says yes or no to offers themselves. */
    public function offers(Request $request): RedirectResponse
    {
        $client = $this->client($request);
        $wants = (bool) $request->validate(['wants_offers' => ['required', 'boolean']])['wants_offers'];
        $client->update(['wants_offers' => $wants, 'offers_agreed_at' => $wants ? now() : null, 'offers_agreed_how' => $wants ? 'On their own page' : null] + ($wants ? ['no_campaigns' => false] : []));

        return back()->with('success', __($wants ? 'You will hear of our offers.' : 'You get no offers any more.'));
    }

    public function complaints(Request $request): View
    {
        return view('portal.complain', ['complaints' => Complaint::where('client_id', $this->client($request)->id)->latest('received_at')->latest('id')->limit(20)->get()]);
    }

    public function complain(Request $request, ComplaintDesk $desk): RedirectResponse
    {
        $client = $this->client($request);
        $data = $request->validate(['category' => ['required', Rule::in(array_keys(Complaint::LENDER_TIMES))], 'amount' => ['nullable', 'numeric', 'min:0', 'max:1000000000000'], 'description' => ['required', 'string', 'max:3000']]);
        $complaint = $desk->receive($data + ['institution_id' => $client->institution_id, 'client_id' => $client->id, 'complainant_name' => $client->full_name, 'contact' => $client->phone, 'channel' => 'Client page', 'priority' => 'Normal', 'received_at' => now()]);

        return back()->with('success', __('We have received it. Your number is :number.', ['number' => $complaint->number]));
    }

    private function open(Request $request, Client|Customer $client): RedirectResponse
    {
        $request->session()->forget('client_page_choice');
        $request->session()->regenerate();
        $request->session()->put($this->kept($this->institution($request)), ['institution' => $client->institution_id, 'client' => $client->id, 'at' => now()->timestamp]);
        AuditLog::record('SIGN_IN', $client, $client->client_no ?? $client->customer_no, Person::name($client).' opened the client page');

        return redirect()->route($this->pages($this->institution($request)).'.home', $request->route('code'));
    }

    /** @return Collection<int, Client|Customer> Those who share the phone that was just proved. */
    private function choices(Request $request): Collection
    {
        $choice = $request->session()->get('client_page_choice');

        return $choice && $choice['institution'] === $this->institution($request)->id && $choice['until'] > now()->timestamp ? ClientSignIn::people($this->institution($request), $choice['clients']) : collect();
    }

    /** The customers of an insurance company have pages of their own behind the same door. */
    private function pages(Institution $institution): string
    {
        return $institution->isInsurer() ? 'insured' : 'portal';
    }

    private function kept(Institution $institution): string
    {
        return $institution->isInsurer() ? ClientPages::INSURED_SESSION : ClientPages::SESSION;
    }

    private function institution(Request $request): Institution
    {
        return $request->attributes->get('institution');
    }

    private function client(Request $request): Client
    {
        return $request->attributes->get('client');
    }
}

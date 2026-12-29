<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Charge;
use App\Models\Client;
use App\Models\Collateral;
use App\Models\CollateralShortfall;
use App\Models\CollateralType;
use App\Models\CreditScore;
use App\Models\Document;
use App\Models\FundingPartner;
use App\Models\Group;
use App\Models\Guarantor;
use App\Models\Lead;
use App\Models\LetterTemplate;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\LoanRestructure;
use App\Models\Originator;
use App\Models\SavingsAccount;
use App\Models\Sector;
use App\Models\Security;
use App\Models\User;
use App\Services\Alerts;
use App\Services\BaseRates;
use App\Services\ClientRefunds;
use App\Services\CollateralCover;
use App\Services\DecisionRules;
use App\Services\ExtraForms;
use App\Services\GatewayPayments;
use App\Services\JournalPoster;
use App\Services\LendingLimits;
use App\Services\LoanApplications;
use App\Services\LoanCare;
use App\Services\LoanPayouts;
use App\Services\LoanScheduleCalculator;
use App\Services\LoanSchedules;
use App\Services\RecordKeeper;
use App\Services\Recoveries;
use App\Services\RepaymentService;
use App\Services\SalesLoans;
use App\Services\SkipRequests;
use App\Services\Webhooks;
use App\Support\Pictures;
use App\Support\Tenant;
use Dompdf\Dompdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoanController extends Controller
{
    public function __construct(private readonly LoanApplications $applications) {}

    public function index(Request $request)
    {
        $query = Loan::with(['client', 'product']);

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('loan_no', 'like', "%{$request->search}%")
                    ->orWhereHas('client', fn ($c) => $c->where('first_name', 'like', "%{$request->search}%")
                        ->orWhere('last_name', 'like', "%{$request->search}%"));
            });
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $stats = [
            'total' => Loan::count(),
            'active' => Loan::whereIn('status', ['Disbursed', 'Active'])->count(),
            'pending' => Loan::where('status', 'Pending')->count(),
            'disbursed_total' => Loan::whereNotNull('disbursement_date')->sum('disbursed_amount'),
            'outstanding' => Loan::whereIn('status', ['Disbursed', 'Active'])
                ->get()->sum(fn ($l) => $l->outstandingBalance),
        ];

        $loans = $query->orderByDesc('id')->paginate(15)->withQueryString();

        return view('loans.index', compact('loans', 'stats'));
    }

    public function applications(Request $request)
    {
        $query = Loan::with(['client', 'product'])
            ->where('status', 'Pending');

        if ($request->filled('search')) {
            $query->where(fn ($q) => $q->where('loan_no', 'like', "%{$request->search}%")
                ->orWhereHas('client', fn ($c) => $c->where('first_name', 'like', "%{$request->search}%")
                    ->orWhere('last_name', 'like', "%{$request->search}%")));
        }

        $applications = $query->orderByDesc('id')->paginate(15)->withQueryString();

        return view('loans.applications', compact('applications'));
    }

    public function active(Request $request)
    {
        $query = Loan::with(['client', 'product'])->whereIn('status', ['Disbursed', 'Active']);

        if ($request->filled('search')) {
            $query->where(fn ($q) => $q->where('loan_no', 'like', "%{$request->search}%")
                ->orWhereHas('client', fn ($c) => $c->where('first_name', 'like', "%{$request->search}%")
                    ->orWhere('last_name', 'like', "%{$request->search}%")));
        }

        $loans = $query->orderByDesc('id')->paginate(15)->withQueryString();

        return view('loans.active', compact('loans'));
    }

    public function pending(Request $request)
    {
        $query = Loan::with(['client', 'product'])->where('status', 'Pending');

        if ($request->filled('search')) {
            $query->where(fn ($q) => $q->where('loan_no', 'like', "%{$request->search}%")
                ->orWhereHas('client', fn ($c) => $c->where('first_name', 'like', "%{$request->search}%")
                    ->orWhere('last_name', 'like', "%{$request->search}%")));
        }

        $loans = $query->orderByDesc('id')->paginate(15)->withQueryString();

        return view('loans.pending', compact('loans'));
    }

    public function completed(Request $request)
    {
        $query = Loan::with(['client', 'product'])->where('status', 'Paid');

        if ($request->filled('search')) {
            $query->where(fn ($q) => $q->where('loan_no', 'like', "%{$request->search}%")
                ->orWhereHas('client', fn ($c) => $c->where('first_name', 'like', "%{$request->search}%")
                    ->orWhere('last_name', 'like', "%{$request->search}%")));
        }

        $loans = $query->orderByDesc('closed_date')->orderByDesc('id')->paginate(15)->withQueryString();

        return view('loans.completed', compact('loans'));
    }

    public function disbursements(Request $request)
    {
        $query = Loan::with(['client', 'product'])
            ->where(fn ($q) => $q->where('status', 'Disbursed')
                ->orWhere(fn ($active) => $active->where('status', 'Active')->whereNotNull('disbursement_date')));

        if ($request->filled('search')) {
            $query->where(fn ($q) => $q->where('loan_no', 'like', "%{$request->search}%")
                ->orWhereHas('client', fn ($c) => $c->where('first_name', 'like', "%{$request->search}%")
                    ->orWhere('last_name', 'like', "%{$request->search}%")));
        }

        $loans = $query->orderByDesc('disbursement_date')->paginate(15)->withQueryString();

        return view('loans.disbursements', compact('loans'));
    }

    public function calculator(Request $request)
    {
        $products = LoanProduct::where('is_active', true)->get();
        $rows = null;
        $summary = null;
        $institution = Tenant::institution();

        if ($request->filled(['product_id', 'applied_amount', 'tenor']) && $product = LoanProduct::find($request->product_id)) {
            $quote = $this->applications->quote($product, (float) $request->applied_amount, (int) $request->tenor);
            [$rows, $summary] = [$quote['rows'], $quote];
        }

        return view('loans.calculator', compact('products', 'rows', 'summary', 'institution'));
    }

    /** A top-up clears a running loan of the same client that is up to date; a late loan is restructured instead. */
    private function ensureCanTopUp(Client $client, array $data, ?Loan $loan = null): void
    {
        if (! ($data['refinances_loan_id'] ?? null)) {
            return;
        }

        $old = Loan::where('client_id', $client->id)->whereIn('status', ['Disbursed', 'Active'])->find($data['refinances_loan_id']);
        $problem = match (true) {
            ! $old => 'Choose a running loan of this client.',
            $old->daysOverdue() > 0 => 'This loan has late installments. Collect them or restructure it: a top-up would hide the arrears.',
            Loan::where('refinances_loan_id', $old->id)->whereIn('status', ['Pending', 'Approved'])->when($loan, fn ($query) => $query->whereKeyNot($loan->id))->exists() => 'Another application already clears this loan.',
            app(RepaymentService::class)->payoffAmount($old, today()) >= $data['applied_amount'] => 'The new loan must be larger than the TZS '.number_format(app(RepaymentService::class)->payoffAmount($old, today())).' still owed.',
            default => null,
        };

        if ($problem) {
            throw ValidationException::withMessages(['refinances_loan_id' => $problem]);
        }
    }

    /** @param  array<string, mixed>  $person */
    private function guarantorOnFile(array $person): ?Guarantor
    {
        return filled($person['id_number'] ?? null) ? Guarantor::where('id_number', $person['id_number'])->first() : null;
    }

    /** @param  array<string, mixed>  $data */
    private function ensureGuaranteed(?LoanProduct $product, array $data, Client $client): void
    {
        $digits = fn (?string $phone) => substr(preg_replace('/\D/', '', (string) $phone), -9);
        $given = [];

        foreach (['guarantor1', 'guarantor2'] as $slot) {
            if (isset($data[$slot])) {
                // Typed twice, or typed again though already on file, it is still one person.
                $given[] = $this->guarantorOnFile($data[$slot])?->id ?? 'new '.(($data[$slot]['id_number'] ?? null) ?: $digits($data[$slot]['phone']));
            } elseif (isset($data["{$slot}_id"])) {
                $given[] = (int) $data["{$slot}_id"];
            }

            if (isset($data[$slot]) && $digits($data[$slot]['phone']) === $digits($client->phone)) {
                throw ValidationException::withMessages(["{$slot}.phone" => 'The borrower cannot guarantee their own loan.']);
            }
        }

        if (count(array_unique($given)) < (int) $product?->requires_guarantors) {
            throw ValidationException::withMessages(['guarantor1_id' => "This product requires {$product->requires_guarantors} different guarantor(s)."]);
        }
    }

    public function create(Request $request)
    {
        $lead = Lead::open()->find($request->integer('lead'));

        return $this->applicationForm(new Loan([
            ...$lead?->only(['product_id', 'tenor', 'purpose', 'originator_id']) ?? [],
            'applied_amount' => $lead?->amount,
            'client_id' => $lead?->client_id ?? ($request->integer('client_id') ?: null),
            'client_type' => 'individual',
            'application_date' => today(),
            'loan_officer_id' => $request->user()->id,
            'branch_id' => $lead?->branch_id ?? $request->user()->branch_id,
        ]), $lead);
    }

    private function applicationForm(Loan $loan, ?Lead $lead = null): View
    {
        $institution = auth()->user()?->institution_id;

        return view('loans.form', [
            'loan' => $loan, 'lead' => $lead,
            'originators' => Originator::where('is_active', true)->when($loan->exists, fn ($query) => $query->orWhere('id', $loan->originator_id))->orderBy('name')->get(['id', 'name']),
            // A client who was closed since still belongs to a pending application.
            'clients' => Client::where('is_active', true)->when($loan->exists, fn ($query) => $query->orWhere('id', $loan->client_id))->orderBy('first_name')->get(),
            'groups' => Group::where('is_active', true)->with('members:id')->orderBy('name')->get(),
            'products' => LoanProduct::where('is_active', true)->when($loan->exists, fn ($query) => $query->orWhere('id', $loan->product_id))->get(),
            'guarantors' => Guarantor::where('is_active', true)->orderBy('first_name')->get(),
            'officers' => User::where('is_active', true)->when($institution, fn ($query) => $query->where('institution_id', $institution))->orderBy('name')->get(),
            'branches' => Branch::where('is_active', true)->get(),
            'sectors' => Sector::orderBy('name')->get(['id', 'name']),
            'running' => Loan::whereIn('status', ['Disbursed', 'Active'])->withSum('schedules as owed', 'balance')->get(['id', 'client_id', 'loan_no'])->groupBy('client_id'),
            'collateralTypes' => CollateralType::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** @return array<string, list<mixed>> What an application states, on the first form and on every correction. */
    private function applicationRules(): array
    {
        $rules = [
            'client_type' => ['nullable', 'in:individual,group'],
            'group_id' => ['nullable', 'required_if:client_type,group', Tenant::exists('groups')],
            'applied_amount' => ['required', 'numeric', 'min:1000'],
            'tenor' => ['required', 'integer', 'min:1'],
            'application_date' => ['nullable', 'date', 'before_or_equal:today'],
            'purpose' => ['nullable', 'string', 'max:255'],
            'expected_sales' => ['nullable', 'numeric', 'min:1', 'max:100000000000'],
            'sector_id' => ['nullable', 'exists:sectors,id'],
            'repayment_source' => ['nullable', 'string', 'max:255'],
            'monthly_income' => ['nullable', 'numeric', 'min:0'],
            'monthly_expenses' => ['nullable', 'numeric', 'min:0'],
            'other_installments' => ['nullable', 'numeric', 'min:0'],
            'payout_method' => ['nullable', 'in:Cash,Bank,Mobile_Money'],
            'payout_account' => ['nullable', 'string', 'max:255'],
            'loan_officer_id' => ['nullable', Tenant::exists('users')],
            'branch_id' => ['nullable', Tenant::exists('branches')],
            'notes' => ['nullable', 'string'],
            'refinances_loan_id' => ['nullable', Tenant::exists('loans')],
            'originator_id' => ['nullable', Tenant::exists('originators')],
        ];

        foreach (['guarantor1', 'guarantor2'] as $slot) {
            $rules += [
                "{$slot}_id" => ['nullable', Tenant::exists('guarantors')],
                $slot => ['nullable', 'array'],
                "{$slot}.first_name" => ["required_with:{$slot}", 'string', 'max:255'],
                "{$slot}.last_name" => ["required_with:{$slot}", 'string', 'max:255'],
                "{$slot}.phone" => ["required_with:{$slot}", 'string', 'max:20'],
                ...collect(Guarantor::optionalRules())->mapWithKeys(fn (array $rule, string $field) => ["{$slot}.{$field}" => $rule])->all(),
            ];
        }

        return $rules;
    }

    /** A loan repaid from sales runs as long as those sales need. */
    private function setTenorFromSales(Request $request, ?LoanProduct $product): void
    {
        $request->validate(['applied_amount' => ['required', 'numeric', 'min:1000'], 'expected_sales' => ['nullable', 'numeric', 'max:100000000000']]);
        if ($product?->is_from_sales) {
            $request->merge(['tenor' => app(SalesLoans::class)->tenor($product, (float) $request->input('applied_amount'), (float) $request->input('expected_sales'))]);
        }
    }

    /** @param  array<string, mixed>  $data */
    private function ensureGroupMember(Client $client, array $data): void
    {
        if (($data['client_type'] ?? null) === 'group' && ! $client->groups()->whereKey($data['group_id'])->exists()) {
            throw ValidationException::withMessages(['group_id' => "{$client->full_name} is not a member of this group."]);
        }
    }

    /**
     * Register the guarantors typed on the form and return the application's own columns.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function applicationColumns(array $data, Client $client): array
    {
        foreach (['guarantor1', 'guarantor2'] as $slot) {
            $person = $data[$slot] ?? null;
            unset($data[$slot]);

            if (! $person) {
                continue;
            }
            $data["{$slot}_id"] = ($this->guarantorOnFile($person) ?? Guarantor::create([...$person, 'institution_id' => $client->institution_id, 'is_active' => true]))->id;
        }

        $data['group_id'] = ($data['client_type'] ?? null) === 'group' ? $data['group_id'] : null;

        // The newest answers are also the client's current situation.
        $client->update(array_filter(Arr::only($data, ['monthly_income', 'monthly_expenses', 'sector_id']), fn ($value) => $value !== null));

        return $data;
    }

    public function store(Request $request)
    {
        $this->setTenorFromSales($request, LoanProduct::find($request->input('product_id')));
        $data = $request->validate([
            'product_id' => ['required', Tenant::exists('loan_products')],
            'client_id' => ['required', Tenant::exists('clients')],
            ...$this->applicationRules(),
            'collaterals' => ['nullable', 'array', 'max:10'],
            'collaterals.*.collateral_type_id' => ['required', Rule::exists('collateral_types', 'id')->where('is_active', true)],
            'collaterals.*.description' => ['required', 'string', 'max:500'],
            'collaterals.*.value' => ['required', 'numeric', 'min:1'],
            'photo' => ['nullable', ...Pictures::rules()],
            'documents' => ['nullable', 'array', 'max:10'],
            'documents.*.type' => ['required', 'string', 'max:80'],
            'documents.*.file' => ['required', ...Document::fileRules()],
        ]);

        $product = LoanProduct::findOrFail($data['product_id']);
        $client = Client::findOrFail($data['client_id']);
        $this->applications->ensureWithinProduct($product, (float) $data['applied_amount'], (int) $data['tenor']);
        if ($stop = $this->waitsForForms('loan.apply', $client, productId: $product->id)) {
            return $stop->withInput();
        }
        $this->ensureGroupMember($client, $data);
        $this->ensureGuaranteed($product, $data, $client);
        $this->ensureCanTopUp($client, $data);
        $photo = $this->photo($request);

        DB::beginTransaction();
        try {
            $loan = $this->applications->open($product, $client, (float) $data['applied_amount'], (int) $data['tenor'], [
                ...$this->applicationColumns(Arr::except($data, ['collaterals', 'documents', 'photo']), $client),
                'client_type' => $data['client_type'] ?? 'individual',
                'application_date' => $data['application_date'] ?? now()->toDateString(),
                'branch_id' => $data['branch_id'] ?? Auth::user()->branch_id,
            ], Auth::id());

            if ($photo) {
                $client->update(['profile_photo' => $photo]);
            }
            foreach ($data['collaterals'] ?? [] as $item) {
                $loan->collaterals()->create([...$item, 'status' => 'Active', 'institution_id' => $loan->institution_id, 'branch_id' => $loan->branch_id, 'created_by' => Auth::id()]);
            }

            Lead::open()->whereKey($request->integer('lead_id'))->first()?->update(['status' => 'Applied', 'client_id' => $client->id, 'loan_id' => $loan->id, 'follow_up_on' => null]);

            foreach ($data['documents'] ?? [] as $item) {
                Document::attach($loan, $item['file'], $item['type']);
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            return back()->withErrors(['general' => 'Failed: '.$e->getMessage()])->withInput();
        }

        app(Alerts::class)->applicationSubmitted($loan);

        return redirect()->route('loans.show', $loan)
            ->with('success', 'Loan application submitted: '.$loan->loan_no);
    }

    public function show(Loan $loan)
    {
        $loan->load(['client', 'product', 'schedules' => fn ($q) => $q->orderBy('installment_no'),
            'repayments' => fn ($q) => $q->withoutGlobalScope('not_reversed')->orderByDesc('id'),
            'collaterals.type', 'letters.author', 'skipRequests', 'creditLine', 'originator', 'coBorrowers', 'sales', 'salesChecks', 'loanOfficer', 'guarantor1', 'guarantor2', 'insurer', 'charges.charge', 'claims', 'followUps.officer', 'group', 'sector', 'branch', 'documents', 'refinances', 'pauses', 'adjustments', 'payouts', 'cheques', 'standingOrders.account', 'fundingPartner', 'guarantees.account.client', 'collateralSales.collateral', 'refunds', 'recoveries' => fn ($q) => $q->orderByDesc('id')]);

        $payoff = $loan->status === 'Written_Off' ? app(Recoveries::class)->left($loan) : app(RepaymentService::class)->payoffAmount($loan, now());
        $partners = $loan->status === 'Approved' ? FundingPartner::where('is_active', true)->orderBy('name')->get() : collect();

        $collateralTypes = CollateralType::where('is_active', true)->orderBy('name')->get();

        $extraCharges = Charge::usableOn('loan', Charge::ON_REQUEST, $loan->product_id)->orderBy('name')->get();

        $score = $loan->status === 'Pending' ? CreditScore::where('client_id', $loan->client_id)->latest('id')->first() : null;

        return view('loans.show', compact('loan', 'payoff', 'collateralTypes', 'extraCharges', 'score', 'partners') + $this->security($loan));
    }

    public function agreement(Loan $loan)
    {
        $loan->load(['client', 'coBorrowers', 'product', 'schedules' => fn ($q) => $q->orderBy('installment_no'),
            'collaterals.type', 'guarantor1', 'guarantor2', 'charges.charge']);

        $institution = $loan->institution ?? Tenant::institution();

        // Rates describe the loan as agreed at disbursement, whatever was paid since.
        $calculator = app(LoanScheduleCalculator::class);
        $principal = (float) ($loan->disbursed_amount ?? $loan->applied_amount);
        $nominalRate = $calculator->nominalAnnualRate($loan->terms());
        $effectiveRate = $loan->is_restructured ? null : $calculator->effectiveAnnualRate(
            $principal - $loan->deductions(),
            $calculator->lessDeposit($calculator->rows($principal, [...$loan->terms(), 'start' => $loan->disbursement_date]), (float) $loan->security_deposit),
            $loan->terms(),
        );

        $html = view('loans.agreement_pdf', compact('loan', 'institution', 'nominalRate', 'effectiveRate'))->render();
        $dompdf = new Dompdf([
            'isRemoteEnabled' => true,
            'defaultFont' => 'dejavu sans',
        ]);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        $dompdf->stream('Loan_Agreement_'.$loan->loan_no.'.pdf', ['Attachment' => true]);

        return response('');
    }

    public function approve(Request $request, Loan $loan): RedirectResponse
    {
        abort_unless(in_array($loan->status, ['Pending', 'Approved_Level1']), 403, 'Loan is not in an approvable state.');

        $data = $request->validate([
            'approved_amount' => ['nullable', 'numeric', 'min:1000', 'max:'.(float) $loan->applied_amount],
            'approval_note' => ['nullable', 'string', 'max:255'],
        ]);

        if ($loan->product?->requires_collateral && ! $loan->collaterals()->where('status', 'Active')->exists()) {
            return back()->withErrors(['general' => 'This product requires collateral. Register it on the loan before approving.']);
        }

        if ($stop = $this->waitsForForms('loan.approve', $loan->client, $loan)) {
            return $stop;
        }

        $amount = (float) ($data['approved_amount'] ?? $loan->approved_amount ?? $loan->applied_amount);
        $limit = $request->user()->approval_limit;
        if ($limit !== null && $amount > $limit) {
            return back()->withErrors(['general' => 'You may approve up to TZS '.number_format($limit).'. Ask someone with a higher limit.']);
        }

        DB::transaction(function () use ($loan, $amount, $data, $request): void {
            if ($amount !== (float) $loan->approved_amount) {
                $this->applications->ensureWithinProduct($loan->product, $amount, (int) $loan->tenor);
                $loan->update(['approved_amount' => $amount, ...$this->applications->fees($loan->product, $amount)]);
                $this->applications->noteCharges($loan, Auth::id());
                app(LoanSchedules::class)->build($loan, $amount);
                $loan->load('schedules');
            }
            $this->ensureAffordable($loan, $request->user(), $data['approval_note'] ?? null);
            $this->ensureWithinLimits($loan, $amount, $request->user(), $data['approval_note'] ?? null);

            $loan->update([
                'status' => 'Approved',
                'approval_date' => now()->toDateString(),
                'approved_by' => Auth::id(),
                'approval_note' => $data['approval_note'] ?? null,
            ]);
            AuditLog::record('APPROVE', $loan, $loan->loan_no, 'Loan approved, TZS '.number_format($amount).(filled($data['approval_note'] ?? null) ? ': '.$data['approval_note'] : ''));
            app(Webhooks::class)->loan('loan.approved', $loan);
        });

        app(Alerts::class)->loanApproved($loan);

        return back()->with('success', 'Loan '.$loan->loan_no.' approved for TZS '.number_format($amount).'.');
    }

    /** Own forms of the institution that have to be filled in before this step. */
    private function waitsForForms(string $step, Client $client, ?Loan $loan = null, ?int $productId = null): ?RedirectResponse
    {
        try {
            app(ExtraForms::class)->ensure($step, $client, $loan, $productId);

            return null;
        } catch (\DomainException $problem) {
            return back()->withErrors(['general' => $problem->getMessage()]);
        }
    }

    /** The product may cap the share of the client's spare money an installment takes. A director may go above it, in writing. */
    private function ensureAffordable(Loan $loan, User $user, ?string $note): void
    {
        $limit = (float) $loan->product?->max_installment_share;
        $share = $limit > 0 ? $loan->installmentShare() : 0.0;

        if ($limit <= 0 || ($share !== null && $share <= $limit) || ($user->isAdministrator() && filled($note))) {
            return;
        }

        $problem = $share === null
            ? "The client's monthly income is not recorded, so the installment cannot be checked."
            : 'The installment of TZS '.number_format($loan->monthlyInstallment()).' a month '.($loan->monthlyCapacity() > 0 ? 'takes '.round($share).'% of what the client keeps; the product allows '.$limit.'%.' : 'is more than the client keeps after living costs.');

        throw ValidationException::withMessages(['general' => $problem.($user->isAdministrator() ? ' Write a reason to approve it anyway.' : ' A director can approve it with a reason.')]);
    }

    /** @return array<string, mixed> What stands behind the loan, for its page. */
    private function security(Loan $loan): array
    {
        $cover = app(CollateralCover::class);
        $isRunning = $loan->isActive();
        $isWaiting = in_array($loan->status, ['Pending', 'Approved'], true);
        $amount = $isRunning ? $loan->outstanding_principal : (float) ($loan->approved_amount ?? $loan->applied_amount);

        return [
            'notes' => $isWaiting ? app(DecisionRules::class)->about($loan, $amount)['note'] : [],
            'problems' => $isWaiting ? app(LendingLimits::class)->problems($loan, $amount) : [],
            'held' => $cover->items($loan), 'cover' => $cover, 'covered' => $cover->cover($loan), 'coverNeeded' => $isRunning || $isWaiting ? $cover->required($loan, $amount) : 0.0,
            'shortfall' => CollateralShortfall::where('loan_id', $loan->id)->whereNull('cured_on')->first(),
            'otherItems' => $isRunning || $isWaiting ? Collateral::with('type', 'loan')->where('status', 'Active')->where('loan_id', '!=', $loan->id)->whereHas('loan', fn ($query) => $query->where('client_id', $loan->client_id))->get() : collect(),
            'securities' => $isRunning || $isWaiting ? Security::with('latestPrice')->where('is_active', true)->has('latestPrice')->orderBy('name')->get() : collect(),
            'savers' => $isRunning || $isWaiting ? SavingsAccount::with('client')->where('status', 'Active')->where('balance', '>', 0)->orderByRaw('client_id = ? desc', [$loan->client_id])->orderBy('account_no')->limit(500)->get() : collect(),
            'toReturn' => app(ClientRefunds::class)->owed($loan), 'depositDue' => app(ClientRefunds::class)->depositDue($loan), 'deposit' => app(LoanCare::class)->deposit($loan), 'mayUseDeposit' => app(LoanCare::class)->mayUse($loan),
            'people' => $isWaiting ? Client::where('is_active', true)->whereKeyNot($loan->client_id)->orderBy('first_name')->get(['id', 'first_name', 'middle_name', 'last_name', 'client_no']) : collect(),
            'letterTemplates' => LetterTemplate::where('is_active', true)->where('about', 'loan')->orderBy('name')->get(['id', 'name']), 'maySkip' => $isRunning && app(SkipRequests::class)->whyNot($loan) === null,
            'salesDue' => (float) $loan->sales_share > 0 ? app(SalesLoans::class)->due($loan) : 0.0,
            'ownSavings' => SavingsAccount::where('client_id', $loan->client_id)->where('status', 'Active')->get(['id', 'account_no']),
        ];
    }

    /** Too much debt, too little collateral or savings behind it: a director may go on, in writing. */
    private function ensureWithinLimits(Loan $loan, float $amount, User $user, ?string $note): void
    {
        if ($refused = app(LendingLimits::class)->refusals($loan, $amount)) {
            throw ValidationException::withMessages(['general' => 'Your rules refuse this loan. '.implode(' ', $refused)]);
        }
        $problems = app(LendingLimits::class)->problems($loan, $amount);
        if ($problems !== [] && ! ($user->isAdministrator() && filled($note))) {
            throw ValidationException::withMessages(['general' => implode(' ', $problems).($user->isAdministrator() ? ' Write a reason to approve it anyway.' : ' A director can approve it with a reason.')]);
        }
    }

    public function reject(Request $request, Loan $loan)
    {
        abort_unless(in_array($loan->status, ['Pending', 'Approved_Level1', 'Approved']), 403, 'Only loans that have not been disbursed can be rejected.');
        // The applicant must be told why within seven days (GN 679 of 2019, reg. 40).
        $request->validate(['refusal_reason' => ['nullable', Rule::in(array_keys(Loan::REFUSALS))], 'notes' => ['nullable', 'required_without:refusal_reason', 'required_if:refusal_reason,other', 'string', 'max:500']], ['notes.*' => 'Write the reason.']);
        $reason = implode('. ', array_filter([$request->refusal_reason === 'other' ? null : (Loan::REFUSALS[$request->refusal_reason] ?? null), $request->notes]));

        $loan->update([
            'status' => 'Rejected',
            'refusal_reason' => $request->refusal_reason,
            'notes' => trim($loan->notes.' | Rejected: '.$reason, ' |'),
        ]);

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'REJECT',
            'entity_type' => 'Loan',
            'entity_id' => $loan->id,
            'entity_code' => $loan->loan_no,
            'summary' => 'Loan rejected: '.$reason,
            'institution_id' => $loan->institution_id,
        ]);

        app(Webhooks::class)->loan('loan.rejected', $loan, ['reason' => $reason]);
        app(Alerts::class)->loanRejected($loan);

        return back()->with('info', 'Loan rejected.');
    }

    public function disburse(Request $request, Loan $loan)
    {
        abort_unless($loan->status === 'Approved', 403, 'Loan must be approved first.');

        $request->validate([
            'disbursement_date' => ['required', 'date', 'before_or_equal:today'],
            'payment_method' => ['nullable', 'in:Cash,Bank,Mobile_Money'],
            'funding_partner_id' => ['nullable', Tenant::exists('funding_partners')->where('is_active', true)],
            'partner_share' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'first_due_on' => ['nullable', 'date', 'after:disbursement_date'],
        ]);

        if ($stop = $this->waitsForForms('loan.disburse', $loan->client, $loan)) {
            return $stop;
        }

        if ($refused = app(LendingLimits::class)->refusals($loan, (float) $loan->approved_amount)) {
            return back()->withErrors(['general' => 'Your rules refuse this loan. '.implode(' ', $refused)]);
        }
        // Something may have changed since the approval, unless a director already agreed to it in writing.
        if (blank($loan->approval_note) && $problems = app(LendingLimits::class)->problems($loan, (float) $loan->approved_amount)) {
            return back()->withErrors(['general' => implode(' ', $problems)]);
        }

        try {
            $netAmount = app(LoanPayouts::class)->payOut(
                $loan, Carbon::parse($request->disbursement_date), $request->input('payment_method') ?? 'Cash', Auth::id(),
                FundingPartner::find($request->input('funding_partner_id')), $request->filled('partner_share') ? (float) $request->partner_share : null,
                $request->filled('first_due_on') ? Carbon::parse($request->first_due_on) : null,
            );
        } catch (\Throwable $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
        $loan->refresh();

        app(Alerts::class)->loanDisbursed($loan);

        return back()->with('success', 'Loan disbursed. Net amount: TZS '.number_format($netAmount));
    }

    public function repay(Request $request, Loan $loan)
    {
        abort_unless(in_array($loan->status, ['Disbursed', 'Active', 'Written_Off']), 403, 'Loan has not been disbursed yet.');

        $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'payment_method' => ['required', 'in:Cash,Bank,Mobile_Money,Clickpesa'],
            'payment_date' => ['required', 'date', 'before_or_equal:today', ...($loan->disbursement_date ? ['after_or_equal:'.$loan->disbursement_date->toDateString()] : [])],
            'notes' => ['nullable', 'string'],
            'excess_to' => ['nullable', 'in:'.RepaymentService::ADVANCE.','.RepaymentService::REDUCE_PRINCIPAL],
        ]);

        $amount = round($request->amount, 0);
        $paymentDate = Carbon::parse($request->payment_date);

        if ($loan->status === 'Written_Off') {
            if ($request->payment_method === 'Clickpesa') {
                return back()->withErrors(['general' => 'A written-off loan is paid in cash, by bank or by mobile money, not by a request to the phone.']);
            }
            try {
                $recovery = app(Recoveries::class)->record($loan, $amount, $paymentDate, $request->payment_method, $request->notes, Auth::id());
            } catch (\DomainException $e) {
                return back()->withErrors(['general' => $e->getMessage()]);
            }

            return back()->with('success', $recovery->receipt_no.': TZS '.number_format($amount).' recovered on this written-off loan.');
        }

        if ($request->payment_method === 'Clickpesa') {
            $payoff = app(RepaymentService::class)->payoffAmount($loan, now());
            if ($amount > $payoff) {
                return back()->withErrors(['general' => 'Payment exceeds the amount owed (TZS '.number_format($payoff).').']);
            }

            return $this->repayViaClickpesa($loan, $amount);
        }

        try {
            app(RepaymentService::class)->record(
                $loan,
                $amount,
                $paymentDate,
                $request->payment_method,
                $request->notes,
                Auth::id(),
                excessTo: $request->input('excess_to') ?? RepaymentService::ADVANCE,
            );
        } catch (\Throwable $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', 'Payment of TZS '.number_format($amount).' received successfully.');
    }

    public function reverseRepayment(Request $request, LoanRepayment $repayment)
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        try {
            app(RepaymentService::class)->reverse($repayment, $data['reason'], Auth::id());
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', 'Payment '.$repayment->payment_no.' has been reversed.');
    }

    /** Asks the borrower's phone for the money. The repayment is recorded when Clickpesa confirms it. */
    private function repayViaClickpesa(Loan $loan, float $amount): RedirectResponse
    {
        try {
            $sent = app(GatewayPayments::class)->requestLoan($loan, $amount, Auth::id());
        } catch (\DomainException $problem) {
            return back()->withErrors(['general' => $problem->getMessage()]);
        }

        return $sent['processed']
            ? back()->with('success', 'Payment of TZS '.number_format($amount).' received via mobile money.')
            : back()->with('info', 'Payment request sent to '.($loan->client?->full_name ?? 'client').' ('.$sent['transaction']->phone.'). Confirm on the phone to complete.');
    }

    public function schedulePreview(Request $request)
    {
        $request->validate(['product_id' => ['required', Tenant::exists('loan_products')], 'applied_amount' => ['required', 'numeric', 'min:1000']]);
        $product = LoanProduct::findOrFail($request->product_id);

        try {
            $this->setTenorFromSales($request, $product);
            $request->validate(['tenor' => ['required', 'integer', 'min:1']]);
            $quote = $this->applications->quote($product, (float) $request->applied_amount, (int) $request->tenor);
        } catch (ValidationException $e) {
            // Shown while the officer is still typing, so not a failed request.
            return response()->json(['ok' => false, 'message' => collect($e->errors())->flatten()->implode(' ')]);
        }

        return response()->json(['ok' => true, 'institution' => Tenant::institution()?->name, 'tenor' => (int) $request->tenor] + $quote);
    }

    public function edit(Loan $loan)
    {
        abort_unless($loan->status === 'Pending', 403, 'This loan can no longer be modified.');

        return $this->applicationForm($loan);
    }

    public function update(Request $request, Loan $loan)
    {
        // Scope: allow admin edits on application details while still pending
        abort_unless($loan->status === 'Pending', 403, 'This loan can no longer be modified.');

        $this->setTenorFromSales($request, $loan->product);
        $request->validate(['photo' => ['nullable', ...Pictures::rules()]]);
        $data = $request->validate($this->applicationRules());
        $data['client_type'] ??= $loan->client_type ?? 'individual';
        $data['group_id'] ??= $loan->group_id;
        $data['application_date'] ??= $loan->application_date?->toDateString() ?? today()->toDateString();

        $product = $loan->product;
        $this->applications->ensureWithinProduct($product, (float) $data['applied_amount'], (int) $data['tenor']);
        $this->ensureGroupMember($loan->client, $data);
        $this->ensureGuaranteed($product, $data, $loan->client);
        $this->ensureCanTopUp($loan->client, $data, $loan);

        $photo = $this->photo($request);

        DB::transaction(function () use ($loan, $data, $product, $photo) {
            if ($photo) {
                $loan->client->update(['profile_photo' => $photo]);
            }
            $loan->update([
                ...$this->applicationColumns($data, $loan->client),
                // Disbursement pays out these figures, so they must follow the edited amount.
                'approved_amount' => $data['applied_amount'],
                ...$this->applications->fees($product, (float) $data['applied_amount']),
            ]);
            $this->applications->noteCharges($loan, Auth::id());
            app(LoanSchedules::class)->build($loan, (float) $loan->applied_amount);
            AuditLog::record('UPDATE', $loan, $loan->loan_no, 'Loan application corrected');
        });

        return redirect()->route('loans.show', $loan)
            ->with('success', 'Loan details updated.');
    }

    /** A new picture of the borrower, kept with the client. */
    private function photo(Request $request): ?string
    {
        return $request->hasFile('photo') && $request->user()->can('clients.manage') ? Pictures::face($request->file('photo'), 'photos/'.(Tenant::currentId() ?? 'platform'), 'photo') : null;
    }

    public function destroy(Loan $loan, RecordKeeper $keeper): RedirectResponse
    {
        $keeper->delete('loan', $loan);

        return redirect()->route('loans.applications')->with('success', 'Loan application deleted.');
    }

    public function restructures(Loan $loan)
    {
        return view('loans.restructures', compact('loan'));
    }

    public function storeRestructure(Request $request, Loan $loan)
    {
        abort_unless($loan->status === 'Active' || $loan->status === 'Disbursed', 403, 'Only active loans can be restructured.');

        $data = $request->validate([
            'type' => ['required', 'string', 'in:tenure_extension,rate_revision,principal_reduction,repayment_holiday'],
            'reason' => ['required', 'string', 'max:500'],
            'new_tenor' => ['required', 'integer', 'min:1'],
            'new_interest_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            // Forgiving everything is a write-off, not a restructure.
            'arrears_forgiven' => ['nullable', 'numeric', 'min:0', 'lt:'.$loan->outstandingPrincipal],
            'fee' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'holiday_installments' => ['required_if:type,repayment_holiday', 'nullable', 'integer', 'min:1', 'lt:new_tenor'],
        ]);

        DB::transaction(function () use ($loan, $data) {
            $outstandingPrincipal = $loan->outstandingPrincipal;
            $newPrincipal = round($outstandingPrincipal - ($data['arrears_forgiven'] ?? 0), 2);
            $holiday = $data['type'] === 'repayment_holiday' ? (int) $data['holiday_installments'] : 0;
            $oldTenor = $loan->tenor;
            $oldRate = $loan->interest_rate;

            $restructure = LoanRestructure::create([
                'loan_id' => $loan->id,
                'type' => $data['type'],
                'reason' => $data['reason'],
                'old_tenor' => $oldTenor,
                'new_tenor' => $data['new_tenor'],
                'old_interest_rate' => $oldRate,
                'new_interest_rate' => $data['new_interest_rate'],
                'old_outstanding' => $loan->outstandingBalance,
                'new_principal' => $newPrincipal,
                'arrears_forgiven' => $data['arrears_forgiven'] ?? 0,
                'fee' => $data['fee'] ?? 0,
                'status' => 'Approved',
                'approved_by' => Auth::id(),
                'approved_at' => now(),
                'institution_id' => $loan->institution_id,
                'branch_id' => $loan->branch_id,
                'created_by' => Auth::id(),
            ]);

            $loan->update([
                'tenor' => $data['new_tenor'],
                'interest_rate' => $data['new_interest_rate'],
                'rate_margin' => app(BaseRates::class)->marginOf($loan, (float) $data['new_interest_rate']),
                // Nothing is due during a holiday; its interest falls due with the first installment after it.
                'grace_period_principal' => $holiday,
                'grace_period_interest' => $holiday,
                'is_restructured' => true,
                'restructured_at' => now()->toDateString(),
                'restructure_count' => $loan->restructure_count + 1,
                'classification' => 'Substandard',
            ]);

            app(LoanSchedules::class)->close($loan);
            app(LoanSchedules::class)->build($loan, $newPrincipal, today());
            if (($data['fee'] ?? 0) > 0) {
                // Paid with the first new installment, and income when it is paid.
                $first = $loan->schedules()->where('balance', '>', 0)->orderBy('installment_no')->first();
                $first->update(['fees' => $first->fees + $data['fee'], 'total' => $first->total + $data['fee'], 'balance' => $first->balance + $data['fee']]);
            }

            $journals = app(JournalPoster::class);
            $journals->post($journals->forgiveness($loan, $restructure));

            AuditLog::create([
                'user_id' => Auth::id(),
                'username' => auth()->user()->username ?? 'system',
                'action' => 'RESTRUCTURE',
                'entity_type' => 'Loan',
                'entity_id' => $loan->id,
                'entity_code' => $loan->loan_no,
                'summary' => 'Restructured loan (tenor '.$oldTenor.'->'.$data['new_tenor'].', rate '.$oldRate.'%->'.$data['new_interest_rate'].'%)',
                'institution_id' => $loan->institution_id,
            ]);
            app(Webhooks::class)->loan('loan.restructured', $loan);
        });

        return redirect()->route('loans.show', $loan)->with('success', 'Loan restructured successfully.');
    }

    public function writeOff(Request $request, Loan $loan)
    {
        abort_unless($loan->status === 'Active' || $loan->status === 'Disbursed', 403, 'Only active loans can be written off.');

        $data = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $amount = $loan->outstandingBalance;
        if ($amount <= 0) {
            return back()->withErrors(['general' => 'Loan has no outstanding balance to write off.']);
        }

        DB::transaction(function () use ($loan, $request, $amount) {
            $principal = $loan->outstandingPrincipal;

            $loan->update([
                'status' => 'Written_Off',
                'written_off_at' => now()->toDateString(),
                'written_off_amount' => $amount,
                'write_off_reason' => $request->reason,
                'written_off_by' => Auth::id(),
                'is_non_accrual' => true,
            ]);

            $loan->schedules()->whereIn('status', ['Pending', 'Partially_Paid'])->update(['status' => 'Written_Off']);

            // Unearned interest was never booked, so only principal leaves the portfolio.
            $journals = app(JournalPoster::class);
            $journals->post($journals->writeOff($loan, $principal, Auth::id()), again: $journals->isUndone('loan_write_off', $loan->id));

            AuditLog::create([
                'user_id' => Auth::id(),
                'username' => auth()->user()->username ?? 'system',
                'action' => 'WRITE_OFF',
                'entity_type' => 'Loan',
                'entity_id' => $loan->id,
                'entity_code' => $loan->loan_no,
                'summary' => 'Written off TZS '.number_format($amount, 2).' — '.$request->reason,
                'institution_id' => $loan->institution_id,
            ]);
            app(Webhooks::class)->loan('loan.written_off', $loan);
        });

        return redirect()->route('loans.show', $loan)->with('success', 'Loan written off (TZS '.number_format($amount, 2).').');
    }

    public function repayments(Request $request)
    {
        $query = LoanRepayment::with(['loan.client']);

        if ($request->filled('search')) {
            $query->where(fn ($w) => $w->where('payment_no', 'like', "%{$request->search}%")
                ->orWhereHas('loan', fn ($q) => $q->where('loan_no', 'like', "%{$request->search}%")));
        }
        if ($request->filled('from')) {
            $query->whereDate('payment_date', '>=', $request->from);
        }
        if ($request->filled('to')) {
            $query->whereDate('payment_date', '<=', $request->to);
        }

        $total = (clone $query)->sum('amount');

        $repayments = $query->orderByDesc('payment_date')->paginate(20)->withQueryString();

        return view('loans.repayments', compact('repayments', 'total'));
    }
}

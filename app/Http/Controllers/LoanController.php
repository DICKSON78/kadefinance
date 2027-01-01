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
use App\Models\FixedDeposit;
use App\Models\FundingPartner;
use App\Models\GatewayPayout;
use App\Models\Group;
use App\Models\Guarantor;
use App\Models\Lead;
use App\Models\LetterTemplate;
use App\Models\Loan;
use App\Models\LoanDecision;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\Originator;
use App\Models\SavingsAccount;
use App\Models\Sector;
use App\Models\Security;
use App\Models\User;
use App\Models\Vendor;
use App\Services\Alerts;
use App\Services\ClientProfile;
use App\Services\ClientRefunds;
use App\Services\CollateralCover;
use App\Services\Currencies;
use App\Services\DecisionRecords;
use App\Services\DecisionRules;
use App\Services\ExtraForms;
use App\Services\GatewayPayments;
use App\Services\GatewayPayouts;
use App\Services\GoodsLoans;
use App\Services\JournalPoster;
use App\Services\LendingLimits;
use App\Services\ListCards;
use App\Services\LoanApplications;
use App\Services\LoanCare;
use App\Services\LoanCover;
use App\Services\LoanDecisions;
use App\Services\LoanLadder;
use App\Services\LoanOffers;
use App\Services\LoanPapers;
use App\Services\LoanPayouts;
use App\Services\LoanScheduleCalculator;
use App\Services\LoanSchedules;
use App\Services\Messenger;
use App\Services\MoneySendings;
use App\Services\NewTerms;
use App\Services\PdfPaper;
use App\Services\RateSource;
use App\Services\RecordKeeper;
use App\Services\Recoveries;
use App\Services\RepaymentService;
use App\Services\SalesLoans;
use App\Services\Signings;
use App\Services\SkipRequests;
use App\Services\Stamp;
use App\Services\Webhooks;
use App\Support\Identity;
use App\Support\LoanPeriods;
use App\Support\MoneyPlaces;
use App\Support\Pictures;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoanController extends Controller
{
    public function __construct(private readonly LoanApplications $applications, private readonly Signings $signings) {}

    public function index(Request $request)
    {
        $query = Loan::with(['client', 'product']);

        $query->searched($request->query('search'));

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $stats = [
            'total' => Loan::count(),
            'active' => Loan::whereIn('status', ['Disbursed', 'Active'])->count(),
            'pending' => Loan::where('status', 'Pending')->count(),
            'disbursed_total' => Loan::whereNotNull('disbursement_date')->sum('disbursed_amount'),
            'outstanding' => Loan::whereIn('status', ['Disbursed', 'Active'])->withOwed()->get()->sum(fn (Loan $loan) => $loan->outstandingBalance),
        ];

        $loans = $query->orderByDesc('id')->listing(search: false);

        return view('loans.index', compact('loans', 'stats'));
    }

    public function applications(Request $request)
    {
        $query = Loan::with(['client', 'product'])
            ->where('status', 'Pending');

        $applications = $query->orderByDesc('id')->listing();

        return view('loans.applications', compact('applications') + ['isSigned' => $this->signings->isOn('loan'), 'cards' => app(ListCards::class)->waitingLoans()]);
    }

    public function active(Request $request)
    {
        // Those with an installment in the next days, where the bell leads.
        $until = $request->integer('due') > 0 ? today()->addDays(min(31, $request->integer('due'))) : null;
        $query = Loan::withOwed()->with(['client', 'product'])->whereIn('status', ['Disbursed', 'Active'])
            ->when($until, fn ($loans) => $loans->whereHas('schedules', fn ($part) => $part->where('balance', '>', 0)->whereDate('due_date', '>=', today())->whereDate('due_date', '<=', $until)));

        $loans = $query->orderByDesc('id')->listing();

        return view('loans.active', compact('loans', 'until') + ['cards' => app(ListCards::class)->activeLoans()]);
    }

    /** Kept for links to the page this once was. */
    public function pending(): RedirectResponse
    {
        return redirect()->route('loans.applications');
    }

    public function completed(Request $request)
    {
        $query = Loan::with(['client', 'product'])->where('status', 'Paid');

        $loans = $query->orderByDesc('closed_date')->orderByDesc('id')->listing();

        return view('loans.completed', compact('loans') + ['cards' => app(ListCards::class)->completedLoans()]);
    }

    public function disbursements(Request $request)
    {
        $query = Loan::withOwed()->with(['client', 'product'])
            ->where(fn ($q) => $q->where('status', 'Disbursed')
                ->orWhere(fn ($active) => $active->where('status', 'Active')->whereNotNull('disbursement_date')));

        $loans = $query->orderByDesc('disbursement_date')->listing();

        return view('loans.disbursements', compact('loans') + ['cards' => app(ListCards::class)->disbursements()]);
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
        $given = [];

        foreach (['guarantor1', 'guarantor2'] as $slot) {
            if (isset($data[$slot])) {
                // Typed twice, or typed again though already on file, it is still one person.
                $given[] = $this->guarantorOnFile($data[$slot])?->id ?? 'new '.(($data[$slot]['id_number'] ?? null) ?: Identity::phone($data[$slot]['phone']));
            } elseif (isset($data["{$slot}_id"])) {
                $given[] = (int) $data["{$slot}_id"];
            }

            $person = $data[$slot] ?? Guarantor::find($data["{$slot}_id"] ?? null);
            if ($person && Identity::isSame($client, $person)) {
                throw ValidationException::withMessages([isset($data[$slot]) ? "{$slot}.phone" : "{$slot}_id" => 'The borrower cannot guarantee their own loan.']);
            }
        }
        if (count($given) > 1 && count(array_unique($given)) < 2) {
            throw ValidationException::withMessages(['guarantor2_id' => 'The second guarantor must be another person.']);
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

    /** Clients who may borrow, by name, number, phone or ID number, for the application form. */
    public function borrowers(Request $request): JsonResponse
    {
        $text = trim((string) $request->query('q'));
        $clients = Client::where('is_active', true)
            ->when($request->filled('id'), fn (Builder $query) => $query->whereKey($request->integer('id')))
            ->when($text !== '', fn (Builder $query) => $query->where(function (Builder $any) use ($text): void {
                foreach (['client_no', 'phone', 'id_number'] as $column) {
                    $any->orWhere($column, 'like', "%{$text}%");
                }
                // Each word may be any part of the name.
                $any->orWhere(function (Builder $name) use ($text): void {
                    foreach (preg_split('/\s+/', $text) as $word) {
                        $name->whereAny(['first_name', 'middle_name', 'last_name'], 'like', "%{$word}%");
                    }
                });
            }))->latest('id')->limit(12)->get();

        return response()->json($this->borrowerFacts($clients)->values());
    }

    /**
     * What the application form shows and fills in for a client.
     *
     * @param  Collection<int, Client>  $clients
     * @return Collection<int, array<string, mixed>>
     */
    private function borrowerFacts(Collection $clients): Collection
    {
        $ids = $clients->pluck('id');
        $running = Loan::whereIn('client_id', $ids)->whereIn('status', ['Disbursed', 'Active'])->withSum('schedules as owed', 'balance')->get(['id', 'client_id', 'loan_no'])->groupBy('client_id');
        $papers = Document::where('documentable_type', (new Client)->getMorphClass())->whereIn('documentable_id', $ids)->get()
            ->filter(fn (Document $document) => $document->counts())->groupBy('documentable_id');
        $clients->loadMissing(['groups:id', 'loans.schedules', 'savingsAccounts']);

        return $clients->mapWithKeys(fn (Client $client) => [$client->id => [
            'id' => (string) $client->id, 'name' => $client->full_name, 'no' => $client->client_no,
            'income' => (float) $client->monthly_income ?: '', 'expenses' => (float) $client->monthly_expenses ?: '', 'sector' => (string) $client->sector_id,
            'phone' => $client->phone, 'photo' => $client->photoUrl(), 'bank' => trim($client->bank_name.' '.$client->bank_account_no), 'network' => MoneyPlaces::networkOf($client->phone), 'bankCode' => MoneyPlaces::bankCalled($client->bank_name), 'bankAccount' => $client->bank_account_no, 'name' => $client->full_name, 'work' => implode(', ', array_filter([$client->occupation, $client->employer])),
            'papers' => $papers->get($client->id, collect())->pluck('type')->intersect(Document::AT_REGISTRATION)->unique()->values(),
            'profile' => app(ClientProfile::class)->parts($client, $papers->get($client->id, collect())), 'editUrl' => route('clients.edit', $client), 'step' => app(LoanLadder::class)->of($client),
            'open' => app(LoanLadder::class)->open($client)->map(fn (Loan $open) => ['id' => (string) $open->id, 'no' => $open->loan_no, 'product' => (string) $open->product_id])->values(),
            'loans' => $running->get($client->id, collect())->map(fn (Loan $open) => ['id' => (string) $open->id, 'label' => $open->loan_no.', TZS '.number_format((float) $open->owed).' left'])->values(),
            'groups' => $client->groups->pluck('id')->map(fn ($id) => (string) $id)->values(),
        ]]);
    }

    private function applicationForm(Loan $loan, ?Lead $lead = null): View
    {
        $institution = auth()->user()?->institution_id;
        $institution && app(RateSource::class)->ready($institution);

        return view('loans.form', [
            'loan' => $loan, 'lead' => $lead, 'profileNeeded' => $institution ? ClientProfile::needed((int) $institution) : 0, 'ladder' => LoanLadder::settings((int) $institution), 'rates' => $institution ? Currencies::rates($institution) : [],
            'vendors' => Vendor::where('for_loans', true)->where('is_active', true)->when($loan->exists, fn ($query) => $query->orWhere('id', $loan->vendor_id))->orderBy('name')->get(),
            'originators' => Originator::where('is_active', true)->when($loan->exists, fn ($query) => $query->orWhere('id', $loan->originator_id))->orderBy('name')->get(['id', 'name']),
            'borrowers' => $this->borrowerFacts(Client::whereKey(old('client_id', $loan->client_id))->get()),
            'groups' => Group::where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'products' => LoanProduct::where('is_active', true)->when($loan->exists, fn ($query) => $query->orWhere('id', $loan->product_id))->get(),
            'guarantors' => Guarantor::where('is_active', true)->orderBy('first_name')->get(),
            'officers' => User::where('is_active', true)->when($institution, fn ($query) => $query->where('institution_id', $institution))->orderBy('name')->get()
                ->filter(fn (User $user) => $user->id === $loan->loan_officer_id || $user->can('loans.apply'))->values(),
            'branches' => Branch::where('is_active', true)->get(),
            'sectors' => Sector::orderBy('name')->get(['id', 'name']),
            'collateralTypes' => CollateralType::where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    /** @return array<string, list<mixed>> What an application states, on the first form and on every correction. */
    private function applicationRules(?Loan $loan = null): array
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
            // The seller of goods is paid at the account we know of them.
            ...(request()->input('gives') === GoodsLoans::GOODS ? [] : ['payout_method' => ['required', Rule::in(array_keys(MoneyPlaces::METHODS))], ...MoneyPlaces::rules('payout_method', request()->input('payout_method'))]),
            'loan_officer_id' => ['nullable', Tenant::exists('users'), function (string $attribute, mixed $value, \Closure $fail) use ($loan): void {
                // Whoever followed it until now may keep it.
                if ((int) $value !== (int) $loan?->loan_officer_id && ! User::find($value)?->can('loans.apply')) {
                    $fail('Choose somebody who works with loans.');
                }
            }],
            'branch_id' => ['nullable', Tenant::exists('branches')],
            'notes' => ['nullable', 'string'],
            'refinances_loan_id' => ['nullable', Tenant::exists('loans')],
            'originator_id' => ['nullable', Tenant::exists('originators')],
            ...GoodsLoans::rules(),
        ];

        foreach (['guarantor1', 'guarantor2'] as $slot) {
            $rules += [
                "{$slot}_id" => ['nullable', Tenant::exists('guarantors')],
                $slot => ['nullable', 'array'],
                "{$slot}.first_name" => ["required_with:{$slot}", 'string', 'max:255'],
                "{$slot}.last_name" => ["required_with:{$slot}", 'string', 'max:255'],
                "{$slot}.phone" => ["required_with:{$slot}", ...Identity::phoneRules()],
                "{$slot}.photo" => ['nullable', ...Pictures::rules()],
                ...Document::registrationRules("{$slot}.papers"),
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
            $guarantor = $this->guarantorOnFile($person) ?? Guarantor::create([...Arr::except($person, ['photo', 'papers']), 'institution_id' => $client->institution_id, 'is_active' => true]);
            if ($person['photo'] ?? null) {
                $guarantor->update(['photo' => GuarantorController::face($person['photo'])]);
            }
            Document::attachAll($guarantor, $person['papers'] ?? []);
            $data["{$slot}_id"] = $guarantor->id;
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
            'collaterals.*.files' => ['nullable', 'array', 'max:5'],
            'collaterals.*.files.*' => Document::fileRules(),
            'agrees_to_cover' => ['nullable', 'boolean'],
            'photo' => ['nullable', ...Pictures::rules()],
            'documents' => ['nullable', 'array', 'max:10'],
            'documents.*.type' => ['required', 'string', 'max:80'],
            'documents.*.file' => ['required', ...Document::fileRules()],
            ...Document::registrationRules('client_papers'),
        ], [], GoodsLoans::labels());

        $product = LoanProduct::findOrFail($data['product_id']);
        $client = Client::findOrFail($data['client_id']);
        $this->applications->ensureWithinProduct($product, (float) $data['applied_amount'], (int) $data['tenor']);
        $this->applications->ensureMayBorrow($client);
        // What comes with this form is part of the profile too.
        $given = [
            'photo' => $request->hasFile('photo'), 'id_picture' => $request->hasFile('client_papers.id_front') && $request->user()->can('clients.manage'),
            'income' => (float) ($data['monthly_income'] ?? 0) > 0, 'work' => filled($data['sector_id'] ?? null),
        ];
        app(ClientProfile::class)->ensureEnough($client, $given);
        $asked = (new Loan)->forceFill(['product_id' => $product->id, 'refinances_loan_id' => $data['refinances_loan_id'] ?? null])->setRelation('client', $client);
        if ($problem = app(LoanLadder::class)->whyNot($asked, (float) $data['applied_amount'], app(ClientProfile::class)->of($client, $given)['percent'])) {
            throw ValidationException::withMessages(['client_id' => $problem]);
        }
        if ($stop = $this->waitsForForms('loan.apply', $client, productId: $product->id)) {
            return $stop->withInput();
        }
        $this->ensureGroupMember($client, $data);
        $this->ensureGuaranteed($product, $data, $client);
        $this->ensureCanTopUp($client, $data);
        $goods = $data['goods'] ?? [];
        $data = [...Arr::except($data, 'goods'), ...app(GoodsLoans::class)->columns($data, $product)];
        $photo = $this->photo($request);

        DB::beginTransaction();
        try {
            $loan = $this->applications->open($product, $client, (float) $data['applied_amount'], (int) $data['tenor'], [
                ...$this->applicationColumns(Arr::except($data, ['collaterals', 'documents', 'photo', 'client_papers', 'agrees_to_cover']), $client),
                'client_type' => $data['client_type'] ?? 'individual',
                'application_date' => $data['application_date'] ?? now()->toDateString(),
                'branch_id' => $data['branch_id'] ?? Auth::user()->branch_id,
                // Ticked when the borrower said so while applying; otherwise it is asked before the payout.
                ...($request->boolean('agrees_to_cover') && $product->insurance_pct > 0 ? ['insurance_choice' => LoanCover::OURS, 'insurance_chosen_at' => now(), 'insurance_chosen_by' => Auth::id()] : []),
            ], Auth::id());

            app(GoodsLoans::class)->write($loan, $goods);
            if ($photo) {
                $client->update(['profile_photo' => $photo]);
            }
            foreach ($data['collaterals'] ?? [] as $item) {
                $kept = $loan->collaterals()->create([...Arr::except($item, 'files'), 'status' => 'Active', 'institution_id' => $loan->institution_id, 'branch_id' => $loan->branch_id, 'created_by' => Auth::id()]);
                foreach ($item['files'] ?? [] as $file) {
                    Document::attach($kept, $file, 'Photo of the item');
                }
            }

            Lead::open()->whereKey($request->integer('lead_id'))->first()?->update(['status' => 'Applied', 'client_id' => $client->id, 'loan_id' => $loan->id, 'follow_up_on' => null]);

            if ($request->user()->can('clients.manage')) {
                Document::attachAll($client, $data['client_papers'] ?? []);
            }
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
            'collaterals.type', 'vendor', 'goods.deliverer', 'goods.collateral', 'transfers', 'sendings.settler', 'sendings.coa', 'sendings.gateway', 'decisions', 'letters.author', 'skipRequests', 'creditLine', 'originator', 'coBorrowers', 'sales', 'salesChecks', 'loanOfficer', 'guarantor1.documents', 'guarantor2.documents', 'client.documents.checker', 'collaterals.documents', 'documents.checker', 'insurer', 'charges.charge', 'claims', 'followUps.officer', 'classChanges', 'group', 'sector', 'branch', 'documents', 'refinances', 'pauses', 'adjustments', 'payouts', 'cheques', 'standingOrders.account', 'fundingPartner', 'guarantees.account.client', 'guarantees.deposit.client', 'collateralSales.collateral', 'refunds', 'recoveries' => fn ($q) => $q->orderByDesc('id')]);

        $payoff = $loan->status === 'Written_Off' ? app(Recoveries::class)->left($loan) : app(RepaymentService::class)->payoffAmount($loan, now());
        $partners = $loan->status === 'Approved' ? FundingPartner::where('is_active', true)->orderBy('name')->get() : collect();

        $collateralTypes = CollateralType::where('is_active', true)->orderBy('name')->get();

        $extraCharges = Charge::usableOn('loan', Charge::ON_REQUEST, $loan->product_id)->orderBy('name')->get();

        $score = $loan->status === 'Pending' ? CreditScore::where('client_id', $loan->client_id)->latest('id')->first() : null;

        return view('loans.show', compact('loan', 'payoff', 'collateralTypes', 'extraCharges', 'score', 'partners') + [
            'gatewayOn' => app(GatewayPayouts::class)->isOn((int) $loan->institution_id),
            'papers' => in_array($loan->status, ['Rejected', 'Written_Off', 'Paid'], true) ? [] : app(LoanPapers::class)->of($loan), 'papersToPay' => $loan->status === 'Approved' ? app(LoanPapers::class)->missing($loan, LoanPapers::PAY) : [],
            'needsStamp' => in_array($loan->status, ['Pending', 'Approved_Level1', 'Approved'], true) && ! Stamp::isUploaded((int) $loan->institution_id),
            'offerNeeded' => $loan->status === 'Approved' && LoanOffers::isNeeded((int) $loan->institution_id),
            'offer' => $loan->status === 'Approved' ? app(LoanOffers::class)->answer($loan) : $loan->offers()->where('is_agreed', true)->first(),
        ] + $this->security($loan));
    }

    /** What a decision was based on, on the day it was made. */
    public function decision(Loan $loan, LoanDecision $decision): View
    {
        abort_unless($decision->loan_id === $loan->id, 404);

        return view('loans.decision', ['loan' => $loan->load('client', 'product'), 'decision' => $decision, 'facts' => $decision->content()]);
    }

    public function decisionPaper(Loan $loan, LoanDecision $decision): Response
    {
        abort_unless($decision->loan_id === $loan->id, 404);

        return PdfPaper::show('loans.decision_pdf', ['loan' => $loan->load('client', 'product', 'institution'), 'decision' => $decision, 'facts' => $decision->content()], "Decision_{$loan->loan_no}.pdf");
    }

    /** The repayment schedule as a paper for the borrower. */
    public function schedule(Loan $loan): Response
    {
        $loan->load(['client', 'product', 'institution', 'schedules' => fn ($query) => $query->orderBy('installment_no')]);

        return PdfPaper::show('loans.schedule_pdf', ['loan' => $loan], 'Schedule_'.$loan->loan_no.'.pdf');
    }

    /** The agreement to be signed. Before the payout it shows the dates as they would be if it were paid out today. */
    public function agreement(Loan $loan): Response
    {
        $loan->load(['client', 'coBorrowers', 'product', 'schedules' => fn ($q) => $q->orderBy('installment_no'),
            'collaterals.type', 'vendor', 'goods', 'guarantor1', 'guarantor2', 'charges.charge']);

        $institution = $loan->institution ?? Tenant::institution();

        // Rates describe the loan as agreed at disbursement, whatever was paid since.
        $calculator = app(LoanScheduleCalculator::class);
        $principal = (float) ($loan->disbursed_amount ?? $loan->approved_amount ?? $loan->applied_amount);
        $start = $loan->disbursement_date ?? today();
        if (! $loan->disbursement_date) {
            $loan->setRelation('schedules', app(LoanSchedules::class)->draft($loan, $principal, $start->copy()));
        }
        $nominalRate = $calculator->nominalAnnualRate($loan->terms());
        $effectiveRate = $loan->is_restructured ? null : $calculator->effectiveAnnualRate(
            $principal - $loan->deductions(),
            $calculator->lessDeposit($calculator->rows($principal, [...$loan->terms(), 'start' => $start]), (float) $loan->security_deposit),
            $loan->terms(),
        );

        $paper = compact('loan', 'institution', 'principal', 'nominalRate', 'effectiveRate') + ['limits' => LendingLimits::settings((int) $loan->institution_id), 'signing' => $this->signings->finished('loan', $loan), 'offer' => $loan->offers()->where('is_agreed', true)->first()];
        // Before it is approved it is a draft, and a draft carries no stamp.
        $paper += ['face' => LoanPapers::face($loan->client), 'stamp' => $loan->isGranted() && ! $paper['signing'] ? Stamp::onPaper($institution) : null];
        $name = 'Loan_Agreement_'.$loan->loan_no.'.pdf';

        return PdfPaper::contract('loans.agreement_pdf', $paper, $name);
    }

    public function approve(Request $request, Loan $loan): RedirectResponse
    {
        abort_unless(in_array($loan->status, ['Pending', 'Approved_Level1']), 403, 'Loan is not in an approvable state.');

        $data = $request->validate([
            'approved_amount' => ['nullable', 'numeric', 'min:1000', 'max:'.(float) $loan->applied_amount],
            'approval_note' => ['nullable', 'string', 'max:255'],
        ]);

        if ($this->signings->isOn('loan')) {
            return back()->withErrors(['general' => 'Loans are signed step by step here. Sign it on the page of the loan.']);
        }

        try {
            $amount = app(LoanDecisions::class)->approve($loan, $request->user(), isset($data['approved_amount']) ? (float) $data['approved_amount'] : null, $data['approval_note'] ?? null);
        } catch (\DomainException $problem) {
            return back()->withErrors(['general' => $problem->getMessage()]);
        }

        app(Alerts::class)->loanApproved($loan);
        app(LoanOffers::class)->invite($loan);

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
            'profile' => $loan->client && ! $loan->client->died_on ? app(ClientProfile::class)->of($loan->client) : null,
            'stops' => $loan->status === 'Pending' && $loan->client ? array_filter([app(ClientProfile::class)->whyNot($loan->client), app(LoanLadder::class)->whyNot($loan, $amount)]) : [],
            'held' => $cover->items($loan), 'cover' => $cover, 'covered' => $cover->cover($loan), 'coverNeeded' => $isRunning || $isWaiting ? $cover->required($loan, $amount) : 0.0,
            'shortfall' => CollateralShortfall::where('loan_id', $loan->id)->whereNull('cured_on')->first(),
            'otherItems' => $isRunning || $isWaiting ? Collateral::with('type', 'loan')->where('status', 'Active')->where('loan_id', '!=', $loan->id)->whereHas('loan', fn ($query) => $query->where('client_id', $loan->client_id))->get() : collect(),
            'securities' => $isRunning || $isWaiting ? Security::with('latestPrice')->where('is_active', true)->has('latestPrice')->orderBy('name')->get() : collect(),
            'heldDeposits' => $isRunning || $isWaiting ? FixedDeposit::with('client')->whereIn('status', ['Active', 'Matured'])->orderByRaw('client_id = ? desc', [$loan->client_id])->orderBy('deposit_no')->limit(500)->get() : collect(),
            'savers' => $isRunning || $isWaiting ? SavingsAccount::with('client')->where('status', 'Active')->where('balance', '>', 0)->orderByRaw('client_id = ? desc', [$loan->client_id])->orderBy('account_no')->limit(500)->get() : collect(),
            'toReturn' => app(ClientRefunds::class)->owed($loan), 'depositDue' => app(ClientRefunds::class)->depositDue($loan), 'unusedCover' => app(LoanCover::class)->unused($loan), 'choosesCover' => app(LoanCover::class)->mayChoose($loan) && Auth::user()->can('loans.apply'), 'deposit' => app(LoanCare::class)->deposit($loan), 'mayUseDeposit' => app(LoanCare::class)->mayUse($loan),
            'people' => $isWaiting ? Client::where('is_active', true)->whereKeyNot($loan->client_id)->orderBy('first_name')->get(['id', 'first_name', 'middle_name', 'last_name', 'client_no']) : collect(),
            'signing' => $this->signings->state('loan', $loan, Auth::user()),
            'letterTemplates' => LetterTemplate::where('is_active', true)->where('about', 'loan')->orderBy('name')->get(['id', 'name']), 'maySkip' => $isRunning && app(SkipRequests::class)->whyNot($loan) === null,
            'salesDue' => (float) $loan->sales_share > 0 ? app(SalesLoans::class)->due($loan) : 0.0,
            'ownSavings' => SavingsAccount::where('client_id', $loan->client_id)->where('status', 'Active')->get(['id', 'account_no']),
        ];
    }

    public function reject(Request $request, Loan $loan)
    {
        abort_unless(in_array($loan->status, ['Pending', 'Approved_Level1', 'Approved']), 403, 'Only loans that have not been disbursed can be rejected.');
        // The applicant must be told why within seven days (GN 679 of 2019, reg. 40).
        $request->validate(['refusal_reason' => ['nullable', Rule::in(array_keys(Loan::REFUSALS))], 'notes' => ['nullable', 'required_without:refusal_reason', 'required_if:refusal_reason,other', 'string', 'max:500']], ['notes.*' => 'Write the reason.']);
        $reason = implode('. ', array_filter([$request->refusal_reason === 'other' ? null : (Loan::REFUSALS[$request->refusal_reason] ?? null), $request->notes]));

        DB::transaction(function () use ($loan, $request, $reason): void {
            // First, while the loan is still what was looked at.
            app(DecisionRecords::class)->keep($loan, LoanDecision::REFUSED, $request->user(), $reason);
            $loan->update([
                'status' => 'Rejected',
                'refusal_reason' => $request->refusal_reason,
                // Somebody who took the application back knows why.
                'refused_on' => $request->refusal_reason === 'withdrawn' ? null : today(),
                'notes' => trim($loan->notes.' | Rejected: '.$reason, ' |'),
            ]);
        });
        $this->signings->void('loan', $loan, 'Refused', $request->user());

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

    /** The letter that tells an applicant why, in Swahili unless English is asked for. */
    public function refusalLetter(Request $request, Loan $loan): Response
    {
        abort_unless($loan->status === 'Rejected', 404);
        $decision = LoanDecision::where('loan_id', $loan->id)->where('outcome', LoanDecision::REFUSED)->latest('id')->first();

        return PdfPaper::show('loans.refusal_pdf', [
            'loan' => $loan->load(['client', 'product']), 'decision' => $decision, 'institution' => $loan->institution, 'sw' => $request->query('lang') !== 'en',
            // What a bureau said has to be told as coming from it, so that a mistake can be put right there.
            'bureau' => in_array($loan->refusal_reason, ['debts', 'late'], true) ? $loan->client?->bureauReports()->first() : null,
        ], 'Refusal_'.$loan->loan_no.'.pdf');
    }

    public function refusalTold(Request $request, Loan $loan): RedirectResponse
    {
        abort_unless($loan->status === 'Rejected' && ! $loan->refusal_told_on, 409, 'The applicant was already told.');
        $data = $request->validate([
            'told_on' => ['required', 'date', 'before_or_equal:today', ...($loan->refused_on ? ['after_or_equal:'.$loan->refused_on->toDateString()] : [])],
            'told_how' => ['required', Rule::in(Loan::TOLD_HOW)],
        ]);
        if ($data['told_how'] === 'SMS') {
            $reason = $loan->refusal_reason === 'other' || ! $loan->refusal_reason ? 'Fika ofisini tukueleze sababu' : 'Sababu: '.mb_strtolower(Loan::REFUSALS_SW[$loan->refusal_reason]);
            $text = "Habari {$loan->client?->first_name}. Ombi lako la mkopo {$loan->loan_no} halikukubaliwa. {$reason}. Una haki ya kupata barua ya maelezo. ".$loan->institution?->name;
            if (! $loan->client || app(Messenger::class)->toClient($loan->client, 'sms', 'Maombi ya mkopo', $text, $loan) === 0) {
                throw new \DomainException('The SMS did not leave. Tell the applicant another way, then write it here.');
            }
            $data['told_on'] = today()->toDateString();
        }
        $loan->update(['refusal_told_on' => $data['told_on'], 'refusal_told_how' => $data['told_how']]);
        AuditLog::record('UPDATE', $loan, $loan->loan_no, 'The applicant was told why the loan was refused: '.$data['told_how']);

        return back()->with('success', 'Written down. '.$loan->client?->full_name.' knows why.');
    }

    public function disburse(Request $request, Loan $loan)
    {
        abort_unless($loan->status === 'Approved', 403, 'Loan must be approved first.');

        $request->validate([
            'disbursement_date' => ['required', 'date', 'before_or_equal:today'],
            'payment_method' => ['nullable', 'in:Cash,Bank,Mobile_Money'.($loan->givesGoods() ? ','.GoodsLoans::LATER : '')],
            'funding_partner_id' => ['nullable', Tenant::exists('funding_partners')->where('is_active', true)],
            'partner_share' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'first_due_on' => ['nullable', 'date', 'after:disbursement_date'],
            'papers_note' => ['nullable', 'string', 'max:255'],
        ]);
        $method = $request->input('payment_method') ?? 'Cash';
        $place = app(MoneySendings::class)->placeFrom($request, $loan, $method);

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
            app(LoanPapers::class)->ensureMayPay($loan, $request->user(), $request->input('papers_note'));
            $date = Carbon::parse($request->disbursement_date);
            $book = fn (string $method, array $place): float => app(LoanPayouts::class)->payOut(
                $loan, $date, $method, Auth::id(),
                FundingPartner::find($request->input('funding_partner_id')), $request->filled('partner_share') ? (float) $request->partner_share : null,
                $request->filled('first_due_on') ? Carbon::parse($request->first_due_on) : null, $place,
            );
            if ($request->boolean('through_gateway')) {
                return $this->sendThroughGateway($loan, $date, $method, $place, $book);
            }
            $netAmount = $book($method, $place);
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Throwable $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }
        $loan->refresh();

        app(Alerts::class)->loanDisbursed($loan);

        return back()->with('success', $loan->givesGoods() ? 'Loan disbursed. '.$loan->vendor?->name.($method === GoodsLoans::LATER ? ' is owed TZS '.number_format($netAmount).', under Supplier Bills.' : ' is paid TZS '.number_format($netAmount).'.') : 'Loan disbursed. Net amount: TZS '.number_format($netAmount));
    }

    /**
     * @param  array<string, ?string>  $place
     * @param  \Closure(string, array<string, ?string>): float  $book
     */
    private function sendThroughGateway(Loan $loan, Carbon $date, string $method, array $place, \Closure $book): RedirectResponse
    {
        if (! $date->isToday()) {
            throw new \DomainException('Money sent through ClickPesa leaves today. Write the date of today.');
        }
        $sent = app(GatewayPayouts::class)->send($loan, app(LoanPayouts::class)->net($loan, $date), $method, $place, (int) Auth::id(), function (array $place) use ($book) {
            // The money leaves the gateway account, whatever kind of account it goes to.
            $book('Clickpesa', $place);

            return null;
        });
        if ($sent->status === GatewayPayout::FAILED) {
            return back()->withErrors(['general' => 'The money was not sent, and the loan is as it was. '.$sent->message]);
        }
        app(Alerts::class)->loanDisbursed($loan->refresh());

        return back()->with('success', 'TZS '.number_format($sent->amount).($sent->status === GatewayPayout::ARRIVED ? ' arrived.' : ' is on the way. This page says when it arrives.'));
    }

    /** Whose account it is and what sending costs, before anything is sent. */
    public function lookAtAccount(Request $request, Loan $loan): JsonResponse
    {
        $method = (string) $request->input('payment_method');
        $place = $request->validate(['payment_method' => ['required', 'in:Bank,Mobile_Money'], 'part' => ['nullable', 'integer'], ...MoneyPlaces::rules('payment_method', $method)], [], MoneyPlaces::labels());
        $part = isset($place['part']) ? $loan->payouts()->findOrFail($place['part']) : null;
        try {
            $amount = $part ? (float) $part->amount : app(LoanPayouts::class)->net($loan, today());

            return response()->json(['ok' => true, 'amount' => $amount] + app(GatewayPayouts::class)->look($loan, $amount, $method, $place));
        } catch (\DomainException $problem) {
            return response()->json(['ok' => false, 'message' => $problem->getMessage()]);
        }
    }

    public function askGateway(Loan $loan, GatewayPayout $payout): RedirectResponse
    {
        abort_unless($payout->loan_id === $loan->id, 404);
        $payout = $payout->isOver() ? $payout : app(GatewayPayouts::class)->ask($payout);

        return match ($payout->status) {
            GatewayPayout::ARRIVED => back()->with('success', 'ClickPesa says the money arrived.'),
            GatewayPayout::FAILED => back()->withErrors(['general' => 'The money was not sent. '.$payout->message]),
            default => back()->with('info', 'ClickPesa has no final answer yet.'),
        };
    }

    public function repay(Request $request, Loan $loan)
    {
        abort_unless(in_array($loan->status, ['Disbursed', 'Active', 'Written_Off']), 403, 'Loan has not been disbursed yet.');

        $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'payment_method' => ['required', 'in:Cash,Bank,Mobile_Money,Clickpesa'],
            'payment_date' => ['required', 'date', 'before_or_equal:today', ...($loan->disbursement_date ? ['after_or_equal:'.$loan->disbursement_date->toDateString()] : [])],
            'reference' => ['nullable', 'required_if:payment_method,Bank,Mobile_Money', 'string', 'max:100'],
            'notes' => ['nullable', 'string'],
            'excess_to' => ['nullable', 'in:'.RepaymentService::ADVANCE.','.RepaymentService::REDUCE_PRINCIPAL],
        ], ['reference.required_if' => 'Write the number on the bank slip or in the phone message, so the same money is not recorded twice.']);

        $amount = round($request->amount, 0);
        $paymentDate = Carbon::parse($request->payment_date);

        if ($loan->status === 'Written_Off') {
            if ($request->payment_method === 'Clickpesa') {
                return back()->withErrors(['general' => 'A written-off loan is paid in cash, by bank or by mobile money, not by a request to the phone.']);
            }
            try {
                $recovery = app(Recoveries::class)->record($loan, $amount, $paymentDate, $request->payment_method, $request->notes, Auth::id(), ['reference' => $request->input('reference')]);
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
                links: ['reference' => $request->input('reference')],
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
            if ($repayment->payment_method === JournalPoster::FROM_SALARY) {
                throw new \DomainException('This was kept back from a salary. Take the approval of that salary back instead, under Payroll.');
            }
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
        $data = $request->validate($this->applicationRules($loan), [], GoodsLoans::labels());
        $data['client_type'] ??= $loan->client_type ?? 'individual';
        $data['group_id'] ??= $loan->group_id;
        $data['application_date'] ??= $loan->application_date?->toDateString() ?? today()->toDateString();

        $product = $loan->product;
        $this->applications->ensureWithinProduct($product, (float) $data['applied_amount'], (int) $data['tenor']);
        $this->ensureGroupMember($loan->client, $data);
        $this->ensureGuaranteed($product, $data, $loan->client);
        $this->ensureCanTopUp($loan->client, $data, $loan);
        $goods = $data['goods'] ?? [];
        $data = [...Arr::except($data, 'goods'), ...app(GoodsLoans::class)->columns($data, $product)];

        $photo = $this->photo($request);

        DB::transaction(function () use ($loan, $data, $goods, $product, $photo) {
            if ($photo) {
                $loan->client->update(['profile_photo' => $photo]);
            }
            $loan->update([
                ...$this->applicationColumns($data, $loan->client),
                // Disbursement pays out these figures, so they must follow the edited amount.
                'approved_amount' => $data['applied_amount'],
                ...$this->applications->fees($product, (float) $data['applied_amount'], $loan->insurance_choice),
            ]);
            app(GoodsLoans::class)->write($loan, $goods);
            $this->applications->noteCharges($loan, Auth::id());
            app(LoanSchedules::class)->build($loan, (float) $loan->applied_amount);
            AuditLog::record('UPDATE', $loan, $loan->loan_no, 'Loan application corrected');
            $this->signings->refresh('loan', $loan);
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

    public function restructures(Loan $loan, NewTerms $terms, RepaymentService $repayments): View
    {
        $problem = $terms->whyNot($loan);

        return view('loans.restructures', [
            'loan' => $loan->load(['restructures' => fn ($query) => $query->latest('id'), 'schedules']), 'problem' => $problem,
            'owed' => $problem ? null : $repayments->owedBesidesPrincipal($loan, today()), 'highestRate' => $terms->highestRate($loan), 'longest' => LoanPeriods::longest($loan->tenor_unit),
        ]);
    }

    public function storeRestructure(Request $request, Loan $loan, NewTerms $terms): RedirectResponse
    {
        abort_if(($problem = $terms->whyNot($loan)) !== null, 403, (string) $problem);

        $data = $request->validate([
            'type' => ['required', 'string', 'in:tenure_extension,rate_revision,principal_reduction,repayment_holiday'],
            'reason' => ['required', 'string', 'max:500'],
            'new_tenor' => ['required', 'integer', 'min:1', 'max:'.LoanPeriods::longest($loan->tenor_unit)],
            'new_interest_rate' => ['required', 'numeric', 'min:0', 'max:'.$terms->highestRate($loan)],
            // Forgiving everything is a write-off, not a restructure.
            'arrears_forgiven' => ['nullable', 'numeric', 'min:0', 'lt:'.$loan->outstandingPrincipal],
            'interest_forgiven' => ['nullable', 'numeric', 'min:0'],
            'charges_forgiven' => ['nullable', 'numeric', 'min:0'],
            'fee' => ['nullable', 'numeric', 'min:0', 'max:100000000'],
            'holiday_installments' => ['required_if:type,repayment_holiday', 'nullable', 'integer', 'min:1', 'lt:new_tenor'],
        ], ['new_interest_rate.max' => 'New terms may not cost more than :max%, the rate of this loan or of its product.']);

        try {
            $terms->give($loan, $data, $request->user());
        } catch (\DomainException $e) {
            return back()->withInput()->withErrors(['general' => $e->getMessage()]);
        }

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

        DB::transaction(function () use ($loan, $request, &$amount) {
            // A payment, or a second write-off, may have come in since the page was opened.
            $loan = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();
            abort_unless($loan->isRunning(), 403, 'Only active loans can be written off.');
            $amount = $loan->outstandingBalance;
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

    /** The paper a client takes home after paying. A reversed payment still opens, and says so. */
    public function receipt(int $repayment): Response
    {
        $payment = LoanRepayment::withoutGlobalScope('not_reversed')->with(['loan.client', 'loan.institution', 'createdBy'])->findOrFail($repayment);
        $data = ['payment' => $payment, 'left' => $payment->loan->isRunning() ? $payment->loan->outstandingBalance : 0, 'next' => $payment->loan->isRunning() ? $payment->loan->nextInstallment : null];
        $name = "Receipt_{$payment->payment_no}.pdf";

        return PdfPaper::show('loans.receipt_pdf', $data, $name);
    }

    public function repayments(Request $request)
    {
        $query = LoanRepayment::with(['loan.client']);

        $query->searched($request->query('search'));
        if ($request->filled('from')) {
            $query->whereDate('payment_date', '>=', $request->from);
        }
        if ($request->filled('to')) {
            $query->whereDate('payment_date', '<=', $request->to);
        }

        $sums = (clone $query)->toBase()->selectRaw('COUNT(*) as number, COALESCE(SUM(amount), 0) as amount, COALESCE(SUM(principal), 0) as principal, COALESCE(SUM(interest), 0) as interest, COALESCE(SUM(fees), 0) as fees, COALESCE(SUM(penalty), 0) as penalty')->first();

        $repayments = $query->orderByDesc('payment_date')->listing(search: false);

        return view('loans.repayments', compact('repayments', 'sums'));
    }
}

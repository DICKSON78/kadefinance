<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Charge;
use App\Models\ClickpesaTransaction;
use App\Models\Client;
use App\Models\CollateralType;
use App\Models\CreditScore;
use App\Models\Document;
use App\Models\Group;
use App\Models\Guarantor;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\LoanRestructure;
use App\Models\RepaymentSchedule;
use App\Models\Sector;
use App\Models\User;
use App\Services\Alerts;
use App\Services\ClickpesaService;
use App\Services\GatewayPayments;
use App\Services\JournalPoster;
use App\Services\LoanScheduleCalculator;
use App\Services\RecordKeeper;
use App\Services\RepaymentService;
use App\Support\Tenant;
use Dompdf\Dompdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class LoanController extends Controller
{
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
            $quote = $this->quote($product, (float) $request->applied_amount, (int) $request->tenor);
            [$rows, $summary] = [$quote['rows'], $quote];
        }

        return view('loans.calculator', compact('products', 'rows', 'summary', 'institution'));
    }

    /**
     * What a loan on this product would cost.
     *
     * @return array<string, mixed>
     *
     * @throws ValidationException when the product does not allow the amount or tenure
     */
    private function quote(LoanProduct $product, float $amount, int $tenor): array
    {
        $this->ensureWithinProduct($product, $amount, $tenor);

        $calculator = app(LoanScheduleCalculator::class);
        $terms = ['tenor' => $tenor] + $product->loanTerms();
        $rows = $calculator->rows($amount, $terms);
        $fees = $this->fees($product, $amount);
        $net = $amount - array_sum($fees);

        return [
            'interest_method' => $product->interest_method === 'flat' ? 'Flat' : 'Declining balance',
            'tenor_unit' => $terms['tenor_unit'],
            'total_interest' => array_sum(array_column($rows, 'interest')),
            'total_repayable' => array_sum(array_column($rows, 'total')),
            ...$fees,
            'net_disbursement' => $net,
            'nominal_rate' => round($calculator->nominalAnnualRate($terms), 2),
            'effective_rate' => $calculator->effectiveAnnualRate($net, $rows, $terms),
            'rows' => $rows,
        ];
    }

    /** @return array{processing_fee: float, insurance_fee: float, other_fees: float} */
    private function fees(?LoanProduct $product, float $amount): array
    {
        return [
            'processing_fee' => round($amount * ($product?->processing_fee_pct ?? 0) / 100),
            'insurance_fee' => round($amount * ($product?->insurance_pct ?? 0) / 100),
            'other_fees' => (float) $this->payoutCharges($product)->sum(fn (Charge $charge) => $charge->amountOn($amount)),
        ];
    }

    /** @return Collection<int, Charge> */
    private function payoutCharges(?LoanProduct $product): Collection
    {
        return Charge::usableOn('loan', Charge::AT_PAYOUT, $product?->id)->get();
    }

    /** Keep a note of each charge behind `other_fees`, so the ledger credits its own account at payout. */
    private function noteCharges(Loan $loan): void
    {
        $loan->charges()->delete();

        foreach ($this->payoutCharges($loan->product) as $charge) {
            $loan->charges()->create([
                'reference_type' => 'loan', 'charge_id' => $charge->id, 'amount' => $charge->amountOn((float) $loan->approved_amount),
                'status' => 'Pending', 'institution_id' => $loan->institution_id, 'created_by' => Auth::id(),
            ]);
        }
    }

    /** A limit of zero means the product does not set one. */
    private function ensureWithinProduct(?LoanProduct $product, float $amount, int $tenor): void
    {
        if (! $product) {
            return;
        }

        $unit = $product->duration_unit ?? 'months';
        $errors = array_filter([
            'applied_amount' => match (true) {
                $product->min_amount > 0 && $amount < $product->min_amount => 'The minimum for this product is TZS '.number_format((float) $product->min_amount).'.',
                $product->max_amount > 0 && $amount > $product->max_amount => 'The maximum for this product is TZS '.number_format((float) $product->max_amount).'.',
                default => null,
            },
            'tenor' => match (true) {
                $tenor < max(1, (int) $product->min_duration) => 'The shortest tenure for this product is '.max(1, (int) $product->min_duration)." {$unit}.",
                $product->max_duration > 0 && $tenor > $product->max_duration => "The longest tenure for this product is {$product->max_duration} {$unit}.",
                $tenor <= max((int) $product->grace_period_principal, (int) $product->grace_period_interest) => 'The tenure must be longer than the grace period.',
                default => null,
            },
        ]);

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }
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
        return $this->applicationForm(new Loan([
            'client_id' => $request->integer('client_id') ?: null,
            'client_type' => 'individual',
            'application_date' => today(),
            'loan_officer_id' => $request->user()->id,
            'branch_id' => $request->user()->branch_id,
        ]));
    }

    private function applicationForm(Loan $loan): View
    {
        $institution = auth()->user()?->institution_id;

        return view('loans.form', [
            'loan' => $loan,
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
        $data = $request->validate([
            'product_id' => ['required', Tenant::exists('loan_products')],
            'client_id' => ['required', Tenant::exists('clients')],
            ...$this->applicationRules(),
            'collaterals' => ['nullable', 'array', 'max:10'],
            'collaterals.*.collateral_type_id' => ['required', Rule::exists('collateral_types', 'id')->where('is_active', true)],
            'collaterals.*.description' => ['required', 'string', 'max:500'],
            'collaterals.*.value' => ['required', 'numeric', 'min:1'],
            'documents' => ['nullable', 'array', 'max:10'],
            'documents.*.type' => ['required', 'string', 'max:80'],
            'documents.*.file' => ['required', ...Document::fileRules()],
        ]);

        $product = LoanProduct::findOrFail($data['product_id']);
        $client = Client::findOrFail($data['client_id']);
        $institution = Tenant::institution();
        $this->ensureWithinProduct($product, (float) $data['applied_amount'], (int) $data['tenor']);
        $this->ensureGroupMember($client, $data);
        $this->ensureGuaranteed($product, $data, $client);
        $this->ensureCanTopUp($client, $data);

        DB::beginTransaction();
        try {
            $loan = Loan::create([
                ...$product->loanTerms(),
                ...$this->fees($product, (float) $data['applied_amount']),
                ...$this->applicationColumns(Arr::except($data, ['collaterals', 'documents']), $client),
                'loan_no' => 'LN-'.$institution?->code.'-'.str_pad((Loan::withoutGlobalScopes()->max('id') ?? 0) + 1, 6, '0', STR_PAD_LEFT),
                'client_type' => $data['client_type'] ?? 'individual',
                'approved_amount' => $data['applied_amount'],
                'status' => 'Pending',
                'application_date' => $data['application_date'] ?? now()->toDateString(),
                'branch_id' => $data['branch_id'] ?? Auth::user()->branch_id,
                'institution_id' => $institution?->id,
                'created_by' => Auth::id(),
            ]);

            foreach ($data['collaterals'] ?? [] as $item) {
                $loan->collaterals()->create([...$item, 'status' => 'Active', 'institution_id' => $loan->institution_id, 'branch_id' => $loan->branch_id, 'created_by' => Auth::id()]);
            }

            $this->noteCharges($loan);
            $this->generateSchedule($loan, (float) $loan->applied_amount);
            AuditLog::record('CREATE', $loan, $loan->loan_no, 'Loan application submitted');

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
            'collaterals.type', 'loanOfficer', 'guarantor1', 'guarantor2', 'insurer', 'charges.charge', 'claims', 'followUps.officer', 'group', 'sector', 'branch', 'documents', 'refinances']);

        $payoff = app(RepaymentService::class)->payoffAmount($loan, now());

        $collateralTypes = CollateralType::where('is_active', true)->orderBy('name')->get();

        $extraCharges = Charge::usableOn('loan', Charge::ON_REQUEST, $loan->product_id)->orderBy('name')->get();

        $score = $loan->status === 'Pending' ? CreditScore::where('client_id', $loan->client_id)->latest('id')->first() : null;

        return view('loans.show', compact('loan', 'payoff', 'collateralTypes', 'extraCharges', 'score'));
    }

    public function agreement(Loan $loan)
    {
        $loan->load(['client', 'product', 'schedules' => fn ($q) => $q->orderBy('installment_no'),
            'collaterals.type', 'guarantor1.client', 'guarantor2.client', 'charges.charge']);

        $institution = $loan->institution ?? Tenant::institution();

        // Rates describe the loan as agreed at disbursement, whatever was paid since.
        $calculator = app(LoanScheduleCalculator::class);
        $principal = (float) ($loan->disbursed_amount ?? $loan->applied_amount);
        $nominalRate = $calculator->nominalAnnualRate($loan->terms());
        $effectiveRate = $loan->is_restructured ? null : $calculator->effectiveAnnualRate(
            $principal - $loan->deductions(),
            $calculator->rows($principal, $loan->terms()),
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

        $amount = (float) ($data['approved_amount'] ?? $loan->approved_amount ?? $loan->applied_amount);
        $limit = $request->user()->approval_limit;
        if ($limit !== null && $amount > $limit) {
            return back()->withErrors(['general' => 'You may approve up to TZS '.number_format($limit).'. Ask someone with a higher limit.']);
        }

        DB::transaction(function () use ($loan, $amount, $data, $request): void {
            if ($amount !== (float) $loan->approved_amount) {
                $this->ensureWithinProduct($loan->product, $amount, (int) $loan->tenor);
                $loan->update(['approved_amount' => $amount, ...$this->fees($loan->product, $amount)]);
                $this->noteCharges($loan);
                $this->generateSchedule($loan, $amount);
                $loan->load('schedules');
            }
            $this->ensureAffordable($loan, $request->user(), $data['approval_note'] ?? null);

            $loan->update([
                'status' => 'Approved',
                'approval_date' => now()->toDateString(),
                'approved_by' => Auth::id(),
                'approval_note' => $data['approval_note'] ?? null,
            ]);
            AuditLog::record('APPROVE', $loan, $loan->loan_no, 'Loan approved, TZS '.number_format($amount).(filled($data['approval_note'] ?? null) ? ': '.$data['approval_note'] : ''));
        });

        app(Alerts::class)->loanApproved($loan);

        return back()->with('success', 'Loan '.$loan->loan_no.' approved for TZS '.number_format($amount).'.');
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

    public function reject(Request $request, Loan $loan)
    {
        abort_unless(in_array($loan->status, ['Pending', 'Approved_Level1', 'Approved']), 403, 'Only loans that have not been disbursed can be rejected.');
        // The applicant must be told why within seven days (GN 679 of 2019, reg. 40).
        $request->validate(['notes' => ['required', 'string', 'max:500']]);

        $loan->update([
            'status' => 'Rejected',
            'notes' => trim($loan->notes.' | Rejected: '.$request->notes, ' |'),
        ]);

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'REJECT',
            'entity_type' => 'Loan',
            'entity_id' => $loan->id,
            'entity_code' => $loan->loan_no,
            'summary' => 'Loan rejected: '.$request->notes,
            'institution_id' => $loan->institution_id,
        ]);

        app(Alerts::class)->loanRejected($loan);

        return back()->with('info', 'Loan rejected.');
    }

    public function disburse(Request $request, Loan $loan)
    {
        abort_unless($loan->status === 'Approved', 403, 'Loan must be approved first.');

        $request->validate([
            'disbursement_date' => ['required', 'date', 'before_or_equal:today'],
            'payment_method' => ['nullable', 'in:Cash,Bank,Mobile_Money'],
        ]);

        $disbursementDate = Carbon::parse($request->disbursement_date);
        $insurer = $loan->insurance_fee > 0 ? $loan->product?->insurer : null;

        DB::beginTransaction();
        try {
            $old = $loan->refinances;
            $payoff = 0.0;
            if ($old && in_array($old->status, ['Disbursed', 'Active'], true)) {
                $payoff = app(RepaymentService::class)->payoffAmount($old, $disbursementDate);
            }
            $netAmount = $loan->approved_amount - $loan->deductions() - $payoff;
            if ($netAmount < 0) {
                throw new \DomainException('After fees, the new loan does not cover the TZS '.number_format($payoff).' owed on '.$old->loan_no.'.');
            }

            $loan->update([
                'status' => 'Disbursed',
                'refinanced_amount' => $payoff,
                'disbursed_amount' => $loan->approved_amount,
                'disbursement_date' => $disbursementDate->toDateString(),
                'disbursed_by' => Auth::id(),
                'insurer_id' => $insurer?->id,
                'insurance_premium' => $insurer ? round($loan->insurance_fee * (100 - $insurer->commission_pct) / 100) : 0,
            ]);
            $loan->charges()->update(['status' => 'Collected', 'collected_at' => $disbursementDate]);

            // Replace the undated application schedule with the dated one.
            $loan->schedules()->delete();
            $this->generateSchedule($loan, (float) $loan->disbursed_amount, $disbursementDate);

            $journals = app(JournalPoster::class);
            $journals->post($journals->disbursement($loan, $request->input('payment_method') ?? 'Cash'));
            if ($payoff > 0) {
                app(RepaymentService::class)->record($old, $payoff, $disbursementDate, JournalPoster::TOP_UP, 'Cleared by '.$loan->loan_no, Auth::id());
            }

            AuditLog::create([
                'user_id' => Auth::id(),
                'username' => auth()->user()->username,
                'action' => 'DISBURSE',
                'entity_type' => 'Loan',
                'entity_id' => $loan->id,
                'entity_code' => $loan->loan_no,
                'summary' => 'Loan disbursed, net TZS '.number_format($netAmount, 2),
                'institution_id' => $loan->institution_id,
            ]);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            return back()->withErrors(['general' => $e->getMessage()]);
        }

        app(Alerts::class)->loanDisbursed($loan);

        return back()->with('success', 'Loan disbursed. Net amount: TZS '.number_format($netAmount));
    }

    public function repay(Request $request, Loan $loan)
    {
        abort_unless(in_array($loan->status, ['Disbursed', 'Active']), 403, 'Loan has not been disbursed yet.');

        $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'payment_method' => ['required', 'in:Cash,Bank,Mobile_Money,Clickpesa'],
            'payment_date' => ['required', 'date', 'before_or_equal:today', ...($loan->disbursement_date ? ['after_or_equal:'.$loan->disbursement_date->toDateString()] : [])],
            'notes' => ['nullable', 'string'],
            'excess_to' => ['nullable', 'in:'.RepaymentService::ADVANCE.','.RepaymentService::REDUCE_PRINCIPAL],
        ]);

        $amount = round($request->amount, 0);
        $paymentDate = Carbon::parse($request->payment_date);

        if ($request->payment_method === 'Clickpesa') {
            $payoff = app(RepaymentService::class)->payoffAmount($loan, now());
            if ($amount > $payoff) {
                return back()->withErrors(['general' => 'Payment exceeds the amount owed (TZS '.number_format($payoff).').']);
            }

            return $this->repayViaClickpesa($loan, $request, $amount);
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

    /**
     * Mobile money (Clickpesa) repayment: create a pending gateway transaction
     * and send a USSD-PUSH request to the client's phone. The repayment is
     * recorded when Clickpesa confirms the payment via webhook.
     */
    protected function repayViaClickpesa(Loan $loan, Request $request, float $amount)
    {
        $service = app(ClickpesaService::class);
        $institutionId = $loan->institution_id;

        if (! $service->isConfigured($institutionId)) {
            return back()->withErrors(['general' => 'Clickpesa mobile payment gateway is not configured for this institution.']);
        }

        $phone = $service->normalizePhone($loan->client?->phone);

        if (! $phone) {
            return back()->withErrors(['general' => 'This client has no valid phone number for a mobile money request.']);
        }

        $orderReference = $this->nextClickpesaReference($loan);

        try {
            $transaction = ClickpesaTransaction::create([
                'institution_id' => $institutionId,
                'loan_id' => $loan->id,
                'client_id' => $loan->client_id,
                'order_reference' => $orderReference,
                'amount' => $amount,
                'currency' => 'TZS',
                'phone' => $phone,
                'status' => 'Pending',
                'initiated_by' => Auth::id(),
            ]);

            $result = $service->initiateUssdPush($institutionId, [
                'amount' => (string) $amount,
                'currency' => 'TZS',
                'orderReference' => $orderReference,
                'phoneNumber' => $phone,
            ]);

            $recorded = app(GatewayPayments::class)->apply($transaction, $result);

            if ($transaction->refresh()->status === 'Failed') {
                return back()->withErrors(['general' => 'Mobile payment request failed: '.($result['message'] ?? 'Unknown error')]);
            }

            if ($recorded['processed']) {
                return back()->with('success', 'Payment of TZS '.number_format($amount).' received via mobile money.');
            }

            return back()->with('info', 'Payment request sent to '.($loan->client?->full_name ?? 'client').' ('.$phone.'). Confirm on the phone to complete.');
        } catch (\Throwable $e) {
            Log::error('Clickpesa USSD push failed', ['loan' => $loan->loan_no, 'error' => $e->getMessage()]);

            return back()->withErrors(['general' => 'Mobile payment request failed: '.$e->getMessage()]);
        }
    }

    /** Unique alphanumeric (<=20 chars) Clickpesa order reference for a loan repayment. */
    protected function nextClickpesaReference(Loan $loan): string
    {
        do {
            $base = preg_replace('/[^A-Za-z0-9]/', '', $loan->loan_no);
            $reference = 'C'.substr($base, 0, 10).random_int(1000, 9999);
        } while (ClickpesaTransaction::withoutGlobalScopes()->where('order_reference', $reference)->exists());

        return $reference;
    }

    public function schedulePreview(Request $request)
    {
        $request->validate([
            'product_id' => ['required', Tenant::exists('loan_products')],
            'applied_amount' => ['required', 'numeric', 'min:1000'],
            'tenor' => ['required', 'integer', 'min:1'],
        ]);

        try {
            $quote = $this->quote(LoanProduct::findOrFail($request->product_id), (float) $request->applied_amount, (int) $request->tenor);
        } catch (ValidationException $e) {
            // Shown while the officer is still typing, so not a failed request.
            return response()->json(['ok' => false, 'message' => collect($e->errors())->flatten()->implode(' ')]);
        }

        return response()->json(['ok' => true, 'institution' => Tenant::institution()?->name] + $quote);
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

        $data = $request->validate($this->applicationRules());
        $data['client_type'] ??= $loan->client_type ?? 'individual';
        $data['group_id'] ??= $loan->group_id;
        $data['application_date'] ??= $loan->application_date?->toDateString() ?? today()->toDateString();

        $product = $loan->product;
        $this->ensureWithinProduct($product, (float) $data['applied_amount'], (int) $data['tenor']);
        $this->ensureGroupMember($loan->client, $data);
        $this->ensureGuaranteed($product, $data, $loan->client);
        $this->ensureCanTopUp($loan->client, $data, $loan);

        DB::transaction(function () use ($loan, $data, $product) {
            $loan->update([
                ...$this->applicationColumns($data, $loan->client),
                // Disbursement pays out these figures, so they must follow the edited amount.
                'approved_amount' => $data['applied_amount'],
                ...$this->fees($product, (float) $data['applied_amount']),
            ]);
            $this->noteCharges($loan);
            $this->generateSchedule($loan, (float) $loan->applied_amount);
            AuditLog::record('UPDATE', $loan, $loan->loan_no, 'Loan application corrected');
        });

        return redirect()->route('loans.show', $loan)
            ->with('success', 'Loan details updated.');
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
                // Nothing is due during a holiday; its interest falls due with the first installment after it.
                'grace_period_principal' => $holiday,
                'grace_period_interest' => $holiday,
                'is_restructured' => true,
                'restructured_at' => now()->toDateString(),
                'restructure_count' => $loan->restructure_count + 1,
                'classification' => 'Substandard',
            ]);

            $this->closeCurrentSchedule($loan);
            $this->generateSchedule($loan, $newPrincipal, today());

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
            $journals->post($journals->writeOff($loan, $principal, Auth::id()));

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

    /**
     * Keep what the client already paid on the current schedule and drop the rest,
     * so a new schedule can take over the outstanding principal.
     */
    private function closeCurrentSchedule(Loan $loan): void
    {
        foreach ($loan->schedules()->get() as $schedule) {
            // Unpaid interest and penalties of the old schedule are dropped.
            if ($schedule->isFullyPaid()) {
                $schedule->update(['penalty' => $schedule->paid_penalty]);

                continue;
            }

            if ($schedule->paid_total <= 0) {
                $schedule->delete();

                continue;
            }

            $schedule->update([
                'principal' => $schedule->paid_principal,
                'interest' => $schedule->paid_interest,
                'fees' => $schedule->paid_fees,
                'penalty' => $schedule->paid_penalty,
                'due_date' => $schedule->due_date?->min(today())->toDateString(),
                'total' => $schedule->paid_principal + $schedule->paid_interest + $schedule->paid_fees,
                'balance' => 0,
                'status' => 'Paid',
                'paid_at' => $schedule->paid_at ?? now(),
            ]);
        }
    }

    /**
     * Build the installments for a principal. Without a start date (an application
     * not yet disbursed) the whole schedule is replaced and due dates are left for
     * disbursement; with one, installments are appended after the existing ones.
     */
    private function generateSchedule(Loan $loan, float $amount, ?Carbon $startDate = null): void
    {
        if (! $startDate) {
            $loan->schedules()->delete();
        }

        $calculator = app(LoanScheduleCalculator::class);
        $offset = (int) $loan->schedules()->max('installment_no');
        $maturity = null;

        foreach ($calculator->rows($amount, $loan->terms()) as $row) {
            $maturity = $startDate ? $calculator->date($startDate, $row['period'], $loan->tenor_unit) : null;

            RepaymentSchedule::create([
                'loan_id' => $loan->id,
                'installment_no' => $offset + $row['no'],
                // Interest of this installment accrues from here to the due date.
                'start_date' => $startDate ? $calculator->date($startDate, $row['from_period'], $loan->tenor_unit)->toDateString() : null,
                'due_date' => $maturity?->toDateString(),
                'principal' => $row['principal'],
                'interest' => $row['interest'],
                'fees' => 0,
                'penalty' => 0,
                'total' => $row['total'],
                'balance' => $row['total'],
                'paid_total' => 0,
                'status' => 'Pending',
            ]);
        }

        if ($maturity) {
            $loan->update(['maturity_date' => $maturity->toDateString()]);
        }
    }
}

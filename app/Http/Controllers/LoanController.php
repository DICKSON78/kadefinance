<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Charge;
use App\Models\ClickpesaTransaction;
use App\Models\Client;
use App\Models\CollateralType;
use App\Models\Group;
use App\Models\Guarantor;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\LoanRestructure;
use App\Models\RepaymentSchedule;
use App\Models\User;
use App\Services\Alerts;
use App\Services\ClickpesaService;
use App\Services\JournalPoster;
use App\Services\LoanScheduleCalculator;
use App\Services\RepaymentService;
use App\Support\Tenant;
use Dompdf\Dompdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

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
                'reference_type' => 'loan', 'charge_id' => $charge->id, 'amount' => $charge->amountOn((float) $loan->applied_amount),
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

    /** @param  array<string, mixed>  $data */
    private function ensureGuaranteed(?LoanProduct $product, array $data): void
    {
        $given = count(array_unique(array_filter([$data['guarantor1_id'] ?? null, $data['guarantor2_id'] ?? null])));

        if ($given < (int) $product?->requires_guarantors) {
            throw ValidationException::withMessages(['guarantor1_id' => "This product requires {$product->requires_guarantors} different guarantor(s)."]);
        }
    }

    public function create(Request $request)
    {
        $clients = Client::where('is_active', true)->orderBy('first_name')->get();
        $groups = Group::where('is_active', true)->with('members')->get();
        $products = LoanProduct::where('is_active', true)->get();
        $guarantors = Guarantor::where('is_active', true)->orderBy('first_name')->get();
        $officers = User::where('is_active', true)
            ->when(auth()->user()?->institution_id, fn ($q) => $q->where('institution_id', auth()->user()->institution_id))
            ->get();
        $branches = Branch::where('is_active', true)->get();

        return view('loans.create', compact(
            'clients', 'groups', 'products', 'guarantors', 'officers', 'branches'
        ))->with('loan', new Loan);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'product_id' => ['required', Tenant::exists('loan_products')],
            'client_id' => ['required', Tenant::exists('clients')],
            'client_type' => ['nullable', 'in:individual,group'],
            'group_id' => ['nullable', Tenant::exists('groups')],
            'applied_amount' => ['required', 'numeric', 'min:1000'],
            'tenor' => ['required', 'integer', 'min:1'],
            'purpose' => ['nullable', 'string', 'max:255'],
            'guarantor1_id' => ['nullable', Tenant::exists('guarantors')],
            'guarantor2_id' => ['nullable', Tenant::exists('guarantors')],
            'loan_officer_id' => ['nullable', Tenant::exists('users')],
            'branch_id' => ['nullable', Tenant::exists('branches')],
            'disbursement_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
        ]);

        $product = LoanProduct::findOrFail($data['product_id']);
        $client = Client::findOrFail($data['client_id']);
        $institution = Tenant::institution();
        $this->ensureWithinProduct($product, (float) $data['applied_amount'], (int) $data['tenor']);
        $this->ensureGuaranteed($product, $data);

        DB::beginTransaction();
        try {
            $loan = Loan::create([
                ...$product->loanTerms(),
                ...$this->fees($product, (float) $data['applied_amount']),
                'loan_no' => 'LN-'.$institution?->code.'-'.str_pad((Loan::withoutGlobalScopes()->max('id') ?? 0) + 1, 6, '0', STR_PAD_LEFT),
                'product_id' => $product->id,
                'client_id' => $client->id,
                'client_type' => $data['client_type'] ?? 'individual',
                'applied_amount' => $data['applied_amount'],
                'approved_amount' => $data['applied_amount'],
                'tenor' => $data['tenor'],
                'purpose' => $data['purpose'] ?? null,
                'status' => 'Pending',
                'application_date' => now()->toDateString(),
                'guarantor1_id' => $data['guarantor1_id'] ?? null,
                'guarantor2_id' => $data['guarantor2_id'] ?? null,
                'loan_officer_id' => $data['loan_officer_id'] ?? null,
                'branch_id' => $data['branch_id'] ?? Auth::user()->branch_id,
                'institution_id' => $institution?->id,
                'notes' => $data['notes'] ?? null,
                'created_by' => Auth::id(),
            ]);

            $this->noteCharges($loan);
            $this->generateSchedule($loan, (float) $loan->applied_amount);

            AuditLog::create([
                'user_id' => Auth::id(),
                'username' => auth()->user()->username,
                'action' => 'CREATE',
                'entity_type' => 'Loan',
                'entity_id' => $loan->id,
                'entity_code' => $loan->loan_no,
                'summary' => 'Loan application submitted',
                'institution_id' => $institution?->id,
            ]);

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
            'collaterals.type', 'loanOfficer', 'guarantor1', 'guarantor2', 'insurer', 'charges.charge', 'claims', 'followUps.officer']);

        $payoff = app(RepaymentService::class)->payoffAmount($loan, now());

        $collateralTypes = CollateralType::where('is_active', true)->orderBy('name')->get();

        $extraCharges = Charge::usableOn('loan', Charge::ON_REQUEST, $loan->product_id)->orderBy('name')->get();

        return view('loans.show', compact('loan', 'payoff', 'collateralTypes', 'extraCharges'));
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

    public function approve(Loan $loan)
    {
        abort_unless(in_array($loan->status, ['Pending', 'Approved_Level1']), 403, 'Loan is not in an approvable state.');

        if ($loan->product?->requires_collateral && ! $loan->collaterals()->where('status', 'Active')->exists()) {
            return back()->withErrors(['general' => 'This product requires collateral. Register it on the loan before approving.']);
        }

        $loan->update([
            'status' => 'Approved',
            'approval_date' => now()->toDateString(),
            'approved_by' => Auth::id(),
        ]);

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'APPROVE',
            'entity_type' => 'Loan',
            'entity_id' => $loan->id,
            'entity_code' => $loan->loan_no,
            'summary' => 'Loan approved',
            'institution_id' => $loan->institution_id,
        ]);

        app(Alerts::class)->loanApproved($loan);

        return back()->with('success', 'Loan '.$loan->loan_no.' approved.');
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
        $netAmount = $loan->approved_amount - $loan->deductions();

        DB::beginTransaction();
        try {
            $loan->update([
                'status' => 'Disbursed',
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

            $resultStatus = strtoupper((string) ($result['status'] ?? 'PROCESSING'));
            $normalized = in_array($resultStatus, ['SUCCESS', 'SETTLED'], true)
                ? 'Success'
                : (in_array($resultStatus, ['FAILED', 'EXPIRED'], true) ? 'Failed' : 'Processing');

            $transaction->update([
                'clickpesa_id' => $result['id'] ?? null,
                'channel' => $result['channel'] ?? null,
                // Marked Success only once the repayment is recorded below.
                'status' => $normalized === 'Success' ? 'Processing' : $normalized,
                'payload' => $result,
            ]);

            if ($normalized === 'Failed') {
                return back()->withErrors(['general' => 'Mobile payment request failed: '.($result['message'] ?? 'Unknown error')]);
            }

            if ($normalized === 'Success') {
                // Collected immediately.
                app(RepaymentService::class)->record(
                    $loan,
                    $amount,
                    now(),
                    'Clickpesa',
                    'Clickpesa '.$orderReference,
                    Auth::id(),
                    allowExcess: true,
                );
                $transaction->update(['status' => 'Success', 'paid_at' => now()]);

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
        $guarantors = Guarantor::where('is_active', true)->orderBy('first_name')->get();

        return view('loans.edit', compact('loan', 'guarantors'));
    }

    public function update(Request $request, Loan $loan)
    {
        // Scope: allow admin edits on application details while still pending
        abort_unless($loan->status === 'Pending', 403, 'This loan can no longer be modified.');

        $data = $request->validate([
            'applied_amount' => ['required', 'numeric', 'min:1000'],
            'tenor' => ['required', 'integer', 'min:1'],
            'purpose' => ['nullable', 'string', 'max:255'],
            'guarantor1_id' => ['nullable', Tenant::exists('guarantors')],
            'guarantor2_id' => ['nullable', Tenant::exists('guarantors')],
        ]);

        $product = $loan->product;
        $this->ensureWithinProduct($product, (float) $data['applied_amount'], (int) $data['tenor']);
        $this->ensureGuaranteed($product, $data);

        DB::transaction(function () use ($loan, $data, $product) {
            $loan->update(array_merge($data, [
                // Disbursement pays out these figures, so they must follow the edited amount.
                'approved_amount' => $data['applied_amount'],
                ...$this->fees($product, (float) $data['applied_amount']),
            ]));
            $this->noteCharges($loan);
            $this->generateSchedule($loan, (float) $loan->applied_amount);
        });

        return redirect()->route('loans.show', $loan)
            ->with('success', 'Loan details updated.');
    }

    public function destroy(Loan $loan)
    {
        abort_unless($loan->status === 'Pending', 403, 'This loan cannot be deleted.');
        $loan->schedules()->delete();
        $loan->charges()->delete();
        $loan->delete();

        return redirect()->route('loans.index')->with('success', 'Loan deleted.');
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

<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Group;
use App\Models\Guarantor;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\LoanRestructure;
use App\Models\RepaymentSchedule;
use App\Models\Coa;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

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
            ->where('status', 'Disbursed')
            ->orWhere(function ($q) {
                $q->where('status', 'Active')->whereNotNull('disbursement_date');
            });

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
        $institution = \App\Support\Tenant::institution();

        if ($request->filled(['product_id', 'applied_amount', 'tenor'])) {
            $product = LoanProduct::find($request->product_id);
            $amount = (float) $request->applied_amount;
            $tenor = (int) $request->tenor;

            if ($product && $amount > 0 && $tenor > 0) {
                $monthlyInterest = $product->interest_method === 'flat'
                    ? $amount * $product->interest_rate / 100
                    : null;
                $principal = $amount / $tenor;
                $balance = $amount;
                $totalInterest = 0;

                for ($i = 1; $i <= $tenor; $i++) {
                    $interest = $monthlyInterest ?? $balance * $product->interest_rate / 100;
                    $due = $principal + $interest;
                    if ($i === $tenor) {
                        $principal = $balance;
                        $due = $principal + $interest;
                    }
                    $balance -= $principal;
                    $totalInterest += $interest;
                    $rows[] = [
                        'no' => $i,
                        'principal' => round($principal, 0),
                        'interest' => round($interest, 0),
                        'total' => round($due, 0),
                        'balance' => max(0, round($balance, 0)),
                    ];
                }

                $summary = [
                    'interest_method' => $product->interest_method,
                    'total_interest' => round($totalInterest, 0),
                    'total_repayable' => round($amount + $totalInterest, 0),
                    'processing_fee' => round($amount * ($product->processing_fee_pct ?? 0) / 100, 0),
                    'insurance_fee' => round($amount * ($product->insurance_pct ?? 0) / 100, 0),
                    'net_disbursement' => round($amount - round($amount * ($product->processing_fee_pct ?? 0) / 100, 0) - round($amount * ($product->insurance_pct ?? 0) / 100, 0), 0),
                ];
            }
        }

        return view('loans.calculator', compact('products', 'rows', 'summary', 'institution'));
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
            'product_id' => ['required', 'exists:loan_products,id'],
            'client_id' => ['required', 'exists:clients,id'],
            'client_type' => ['nullable', 'in:individual,group'],
            'group_id' => ['nullable', 'exists:groups,id'],
            'applied_amount' => ['required', 'numeric', 'min:1000'],
            'tenor' => ['required', 'integer', 'min:1'],
            'purpose' => ['nullable', 'string', 'max:255'],
            'guarantor1_id' => ['nullable', 'exists:guarantors,id'],
            'guarantor2_id' => ['nullable', 'exists:guarantors,id'],
            'loan_officer_id' => ['nullable', 'exists:users,id'],
            'branch_id' => ['nullable', 'exists:branches,id'],
            'disbursement_date' => ['nullable', 'date'],
            'notes' => ['nullable', 'string'],
        ]);

        $product = LoanProduct::findOrFail($data['product_id']);
        $client = Client::findOrFail($data['client_id']);
        $institution = \App\Support\Tenant::institution();

        DB::beginTransaction();
        try {
            $loan = Loan::create([
                'loan_no' => 'LN-' . $institution?->code . '-' . str_pad((Loan::max('id') ?? 0) + 1, 6, '0', STR_PAD_LEFT),
                'product_id' => $product->id,
                'client_id' => $client->id,
                'client_type' => $data['client_type'] ?? 'individual',
                'applied_amount' => $data['applied_amount'],
                'approved_amount' => $data['applied_amount'],
                'tenor' => $data['tenor'],
                'tenor_unit' => 'months',
                'interest_rate' => $product->interest_rate,
                'purpose' => $data['purpose'] ?? null,
                'status' => 'Pending',
                'application_date' => now()->toDateString(),
                'processing_fee' => round($data['applied_amount'] * ($product->processing_fee_pct ?? 0) / 100, 0),
                'insurance_fee' => round($data['applied_amount'] * ($product->insurance_pct ?? 0) / 100, 0),
                'guarantor1_id' => $data['guarantor1_id'] ?? null,
                'guarantor2_id' => $data['guarantor2_id'] ?? null,
                'loan_officer_id' => $data['loan_officer_id'] ?? null,
                'branch_id' => $data['branch_id'] ?? Auth::user()->branch_id,
                'institution_id' => $institution?->id,
                'notes' => $data['notes'] ?? null,
                'created_by' => Auth::id(),
            ]);

            $this->generateSchedule($loan);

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
            return back()->withErrors(['general' => 'Failed: ' . $e->getMessage()])->withInput();
        }

        return redirect()->route('loans.show', $loan)
            ->with('success', 'Loan application submitted: ' . $loan->loan_no);
    }

    public function show(Loan $loan)
    {
        $loan->load(['client', 'product', 'schedules' => fn ($q) => $q->orderBy('installment_no'),
            'repayments' => fn ($q) => $q->orderByDesc('payment_date'), 'loanOfficer', 'guarantor1', 'guarantor2']);

        return view('loans.show', compact('loan'));
    }

    public function agreement(Loan $loan)
    {
        $loan->load(['client', 'product', 'schedules' => fn ($q) => $q->orderBy('installment_no'),
            'guarantor1.client', 'guarantor2.client']);

        $institution = $loan->institution ?? \App\Support\Tenant::institution();

        $html = view('loans.agreement_pdf', compact('loan', 'institution'))->render();
        $dompdf = new \Dompdf\Dompdf([
            'isRemoteEnabled' => true,
            'defaultFont' => 'dejavu sans',
        ]);
        $dompdf->loadHtml($html);
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();
        $dompdf->stream('Loan_Agreement_' . $loan->loan_no . '.pdf', ['Attachment' => true]);

        return response('');
    }

    public function approve(Loan $loan)
    {
        abort_unless(in_array($loan->status, ['Pending', 'Approved_Level1']), 403, 'Loan is not in an approvable state.');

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

        return back()->with('success', 'Loan ' . $loan->loan_no . ' approved.');
    }

    public function reject(Request $request, Loan $loan)
    {
        $request->validate(['notes' => ['nullable', 'string']]);
        $loan->update([
            'status' => 'Rejected',
            'notes' => $request->notes ? trim($loan->notes . ' | Rejected: ' . $request->notes) : $loan->notes,
        ]);

        return back()->with('info', 'Loan rejected.');
    }

    public function disburse(Request $request, Loan $loan)
    {
        abort_unless($loan->status === 'Approved', 403, 'Loan must be approved first.');

        $request->validate([
            'disbursement_date' => ['required', 'date'],
        ]);

        $disbursementDate = Carbon::parse($request->disbursement_date);
        $netAmount = $loan->approved_amount - $loan->processing_fee - $loan->insurance_fee;

        DB::beginTransaction();
        try {
            $loan->update([
                'status' => 'Disbursed',
                'disbursed_amount' => $loan->approved_amount,
                'disbursement_date' => $disbursementDate->toDateString(),
                'disbursed_by' => Auth::id(),
                'maturity_date' => $disbursementDate->copy()->addMonths(intval($loan->tenor))->toDateString(),
            ]);

            $monthlyPrincipal = $loan->approved_amount / $loan->tenor;
            $firstDue = $disbursementDate->copy()->addMonth();

            foreach ($loan->schedules()->orderBy('installment_no')->get() as $i => $schedule) {
                $schedule->update([
                    'start_date' => $disbursementDate->toDateString(),
                    'due_date' => $firstDue->copy()->addMonths($i)->toDateString(),
                ]);
            }

            AuditLog::create([
                'user_id' => Auth::id(),
                'username' => auth()->user()->username,
                'action' => 'DISBURSE',
                'entity_type' => 'Loan',
                'entity_id' => $loan->id,
                'entity_code' => $loan->loan_no,
                'summary' => 'Loan disbursed, net TZS ' . number_format($netAmount, 2),
                'institution_id' => $loan->institution_id,
            ]);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', 'Loan disbursed. Net amount: TZS ' . number_format($netAmount));
    }

    public function repay(Request $request, Loan $loan)
    {
        abort_unless(in_array($loan->status, ['Disbursed', 'Active']), 403, 'Loan has not been disbursed yet.');

        $request->validate([
            'amount' => ['required', 'numeric', 'min:1'],
            'payment_method' => ['required', 'in:Cash,Bank,Mobile_Money,Clickpesa'],
            'payment_date' => ['required', 'date'],
            'notes' => ['nullable', 'string'],
        ]);

        $amount = round($request->amount, 0);
        $paymentDate = Carbon::parse($request->payment_date);

        if ($request->payment_method === 'Clickpesa') {
            return $this->repayViaClickpesa($loan, $request, $amount);
        }

        try {
            app(\App\Services\RepaymentService::class)->record(
                $loan,
                $amount,
                $paymentDate,
                $request->payment_method,
                $request->notes,
                Auth::id()
            );
        } catch (\Throwable $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', 'Payment of TZS ' . number_format($amount) . ' received successfully.');
    }

    /**
     * Mobile money (Clickpesa) repayment: create a pending gateway transaction
     * and send a USSD-PUSH request to the client's phone. The repayment is
     * recorded when Clickpesa confirms the payment via webhook.
     */
    protected function repayViaClickpesa(Loan $loan, Request $request, float $amount)
    {
        $service = app(\App\Services\ClickpesaService::class);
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
            $transaction = \App\Models\ClickpesaTransaction::create([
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
                'status' => $normalized,
                'payload' => $result,
            ]);

            if ($normalized === 'Failed') {
                return back()->withErrors(['general' => 'Mobile payment request failed: ' . ($result['message'] ?? 'Unknown error')]);
            }

            if ($normalized === 'Success') {
                // Collected immediately.
                app(\App\Services\RepaymentService::class)->record(
                    $loan,
                    $amount,
                    now(),
                    'Clickpesa',
                    'Clickpesa ' . $orderReference,
                    Auth::id()
                );
                $transaction->update(['status' => 'Success', 'paid_at' => now()]);

                return back()->with('success', 'Payment of TZS ' . number_format($amount) . ' received via mobile money.');
            }

            return back()->with('info', 'Payment request sent to ' . ($loan->client?->full_name ?? 'client') . ' (' . $phone . '). Confirm on the phone to complete.');
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Clickpesa USSD push failed', ['loan' => $loan->loan_no, 'error' => $e->getMessage()]);

            return back()->withErrors(['general' => 'Mobile payment request failed: ' . $e->getMessage()]);
        }
    }

    /** Unique alphanumeric (<=20 chars) Clickpesa order reference for a loan repayment. */
    protected function nextClickpesaReference(Loan $loan): string
    {
        do {
            $base = preg_replace('/[^A-Za-z0-9]/', '', $loan->loan_no);
            $reference = 'C' . substr($base, 0, 10) . random_int(1000, 9999);
        } while (\App\Models\ClickpesaTransaction::withoutGlobalScopes()->where('order_reference', $reference)->exists());

        return $reference;
    }

    public function schedulePreview(Request $request)
    {
        $request->validate([
            'product_id' => ['required', 'exists:loan_products,id'],
            'applied_amount' => ['required', 'numeric', 'min:1000'],
            'tenor' => ['required', 'integer', 'min:1'],
        ]);

        $product = LoanProduct::findOrFail($request->product_id);
        $amount = $request->applied_amount;
        $tenor = $request->tenor;

        $monthlyInterest = $product->interest_method === 'flat'
            ? $amount * $product->interest_rate / 100
            : null;

        $rows = [];
        $principal = $amount / $tenor;
        $balance = $amount;
        $totalInterest = 0;

        for ($i = 1; $i <= $tenor; $i++) {
            $interest = $monthlyInterest ?? $balance * $product->interest_rate / 100;
            $due = $principal + $interest;
            if ($i === $tenor) {
                $principal = $balance;
                $due = $principal + $interest;
            }
            $balance -= $principal;
            $totalInterest += $interest;
            $rows[] = [
                'no' => $i,
                'principal' => round($principal, 0),
                'interest' => round($interest, 0),
                'total' => round($due, 0),
                'balance' => max(0, round($balance, 0)),
            ];
        }

        $institution = \App\Support\Tenant::institution();

        return response()->json([
            'ok' => true,
            'interest_method' => $product->interest_method,
            'total_interest' => round($totalInterest, 0),
            'total_repayable' => round($amount + $totalInterest, 0),
            'net_disbursement' => round($amount - (($product->processing_fee_pct ?? 0) + ($product->insurance_pct ?? 0)) / 100 * $amount, 0),
            'rows' => $rows,
            'institution' => $institution?->name,
        ]);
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
            'guarantor1_id' => ['nullable', 'exists:guarantors,id'],
            'guarantor2_id' => ['nullable', 'exists:guarantors,id'],
        ]);

        DB::transaction(function () use ($loan, $data) {
            $loan->update($data);
            $this->generateSchedule($loan);
        });

        return redirect()->route('loans.show', $loan)
            ->with('success', 'Loan details updated.');
    }

    public function destroy(Loan $loan)
    {
        abort_unless($loan->status === 'Pending', 403, 'This loan cannot be deleted.');
        $loan->schedules()->delete();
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
            'arrears_forgiven' => ['nullable', 'numeric', 'min:0'],
        ]);

        DB::transaction(function () use ($loan, $request, $data) {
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
                'new_principal' => $loan->outstandingBalance,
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
                'is_restructured' => true,
                'restructured_at' => now()->toDateString(),
                'restructure_count' => $loan->restructure_count + 1,
                'classification' => 'Substandard',
            ]);

            $this->generateSchedule($loan);

            AuditLog::create([
                'user_id' => Auth::id(),
                'username' => auth()->user()->username ?? 'system',
                'action' => 'RESTRUCTURE',
                'entity_type' => 'Loan',
                'entity_id' => $loan->id,
                'entity_code' => $loan->loan_no,
                'summary' => 'Restructured loan (tenor ' . $oldTenor . '->' . $data['new_tenor'] . ', rate ' . $oldRate . '%->' . $data['new_interest_rate'] . '%)',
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
            $loan->update([
                'status' => 'Written_Off',
                'written_off_at' => now()->toDateString(),
                'written_off_amount' => $amount,
                'write_off_reason' => $request->reason,
                'written_off_by' => Auth::id(),
                'is_non_accrual' => true,
            ]);

            $loan->schedules()->whereIn('status', ['Pending', 'Partially_Paid'])->update(['status' => 'Written_Off']);

            $this->postWriteOffJournal($loan, $amount, $request->reason);

            AuditLog::create([
                'user_id' => Auth::id(),
                'username' => auth()->user()->username ?? 'system',
                'action' => 'WRITE_OFF',
                'entity_type' => 'Loan',
                'entity_id' => $loan->id,
                'entity_code' => $loan->loan_no,
                'summary' => 'Written off TZS ' . number_format($amount, 2) . ' — ' . $request->reason,
                'institution_id' => $loan->institution_id,
            ]);
        });

        return redirect()->route('loans.show', $loan)->with('success', 'Loan written off (TZS ' . number_format($amount, 2) . ').');
    }

    public function repayments(Request $request)
    {
        $query = LoanRepayment::with(['loan.client']);

        if ($request->filled('search')) {
            $query->where('payment_no', 'like', "%{$request->search}%")
                ->orWhereHas('loan', fn ($q) => $q->where('loan_no', 'like', "%{$request->search}%"));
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

    private function generateSchedule(Loan $loan)
    {
        $loan->schedules()->delete();

        $product = $loan->product;
        $tenor = intval($loan->tenor);
        $amount = floatval($loan->applied_amount);

        $monthlyInterest = $product?->interest_method === 'flat'
            ? $amount * $product->interest_rate / 100
            : null;

        $principal = round($amount / $tenor, 0);
        $balance = $amount;

        for ($i = 1; $i <= $tenor; $i++) {
            $interest = round($monthlyInterest ?? $balance * $product->interest_rate / 100, 0);
            $p = $principal;
            if ($i === $tenor) {
                $p = $balance;
            }
            $total = $p + $interest;
            $balance = max(0, $balance - $p);

            RepaymentSchedule::create([
                'loan_id' => $loan->id,
                'installment_no' => $i,
                'principal' => $p,
                'interest' => $interest,
                'fees' => 0,
                'penalty' => 0,
                'total' => $total,
                'balance' => $total,
                'paid_total' => 0,
                'status' => 'Pending',
            ]);
        }
    }

    private function postWriteOffJournal(Loan $loan, float $amount, string $reason)
    {
        $provisionCoa = Coa::where('code', '1510')->first();
        $portfolioCoa = Coa::where('code', '1500')->first();

        if (! $provisionCoa || ! $portfolioCoa || $amount <= 0) {
            return;
        }

        $je = JournalEntry::create([
            'journal_no' => 'JE-' . date('Y') . '-' . str_pad((JournalEntry::max('id') ?? 0) + 1, 5, '0', STR_PAD_LEFT),
            'entry_date' => now()->toDateString(),
            'description' => 'Write-off ' . $loan->loan_no . ' — ' . $reason,
            'reference_type' => 'loan_write_off',
            'reference_id' => $loan->id,
            'status' => 'Posted',
            'created_by' => Auth::id(),
            'institution_id' => $loan->institution_id,
            'branch_id' => $loan->branch_id,
        ]);

        JournalEntryLine::create([
            'journal_id' => $je->id,
            'coa_id' => $provisionCoa->id,
            'debit' => $amount,
            'credit' => 0,
            'memo' => 'Write-off charged to loan loss provision',
        ]);

        JournalEntryLine::create([
            'journal_id' => $je->id,
            'coa_id' => $portfolioCoa->id,
            'debit' => 0,
            'credit' => $amount,
            'memo' => 'Loans portfolio reduced by write-off',
        ]);
    }
}
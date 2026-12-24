<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\RecurringDeposit;
use App\Services\JournalPoster;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecurringDepositController extends Controller
{
    public function index(Request $request)
    {
        $query = RecurringDeposit::with(['client']);

        if ($request->filled('search')) {
            $query->where(fn ($w) => $w->where('deposit_no', 'like', "%{$request->search}%")
                ->orWhereHas('client', fn ($q) => $q->where('first_name', 'like', "%{$request->search}%")));
        }

        $stats = [
            'total' => RecurringDeposit::count(),
            'active' => RecurringDeposit::where('status', 'Active')->count(),
            'balance' => RecurringDeposit::sum('balance'),
        ];

        $deposits = $query->orderByDesc('id')->paginate(15)->withQueryString();

        return view('savings.recurring_deposits.index', compact('deposits', 'stats'));
    }

    public function create()
    {
        $clients = Client::where('is_active', true)->orderBy('first_name')->get();

        return view('savings.recurring_deposits.create', compact('clients'))->with('deposit', new RecurringDeposit);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'client_id' => ['required', Tenant::exists('clients')],
            'installment_amount' => ['required', 'numeric', 'min:1000'],
            'total_installments' => ['required', 'integer', 'min:3'],
            'interest_rate' => ['required', 'numeric', 'min:0'],
            'start_date' => ['nullable', 'date'],
        ]);

        $institution = Tenant::institution();
        $start = Carbon::parse($data['start_date'] ?? now());

        $deposit = DB::transaction(function () use ($data, $institution, $start) {
            $deposit = RecurringDeposit::create([
                'deposit_no' => 'RD-'.str_pad((RecurringDeposit::withoutGlobalScopes()->max('id') ?? 0) + 1, 5, '0', STR_PAD_LEFT),
                'client_id' => $data['client_id'],
                'installment_amount' => $data['installment_amount'],
                'interest_rate' => $data['interest_rate'],
                'installment_frequency' => 'monthly',
                'total_installments' => $data['total_installments'],
                'paid_installments' => 0,
                'balance' => 0,
                'start_date' => $start->toDateString(),
                'maturity_date' => $start->copy()->addMonthsNoOverflow((int) $data['total_installments'])->toDateString(),
                'status' => 'Active',
                'institution_id' => $institution?->id,
                'created_by' => Auth::id(),
            ]);

            // The first contribution is due on opening, the rest monthly after it.
            for ($i = 0; $i < $data['total_installments']; $i++) {
                $deposit->installments()->create([
                    'installment_no' => $i + 1,
                    'amount' => $data['installment_amount'],
                    'due_date' => $start->copy()->addMonthsNoOverflow($i)->toDateString(),
                    'status' => 'Pending',
                ]);
            }

            return $deposit;
        });

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'CREATE',
            'entity_type' => 'RecurringDeposit',
            'entity_id' => $deposit->id,
            'entity_code' => $deposit->deposit_no,
            'summary' => 'Opened recurring deposit',
            'institution_id' => $institution?->id,
        ]);

        return redirect()->route('savings.recurring_deposits.show', $deposit)
            ->with('success', 'Recurring deposit opened: '.$deposit->deposit_no);
    }

    public function show(RecurringDeposit $deposit)
    {
        $deposit->load(['client', 'installments' => fn ($q) => $q->orderBy('installment_no')]);

        return view('savings.recurring_deposits.show', compact('deposit'));
    }

    /** Receive the next unpaid contributions. */
    public function pay(Request $request, RecurringDeposit $deposit)
    {
        $data = $request->validate(['installments' => ['nullable', 'integer', 'min:1']]);
        $count = (int) ($data['installments'] ?? 1);

        $received = DB::transaction(function () use ($deposit, $count) {
            $deposit = RecurringDeposit::whereKey($deposit->id)->lockForUpdate()->firstOrFail();
            abort_unless($deposit->status === 'Active', 403, 'This deposit is not active.');

            $unpaid = $deposit->installments()->where('status', '!=', 'Paid')->orderBy('installment_no')->limit($count)->get();
            if ($unpaid->count() < $count) {
                throw ValidationException::withMessages(['installments' => 'Only '.$unpaid->count().' installment(s) remain unpaid.']);
            }

            $journals = app(JournalPoster::class);
            foreach ($unpaid as $installment) {
                $installment->update(['status' => 'Paid', 'paid_date' => today()->toDateString()]);
                $journals->post($journals->recurringDepositPayment($deposit, $installment, Auth::id()));
            }

            $amount = (float) $unpaid->sum('amount');
            $deposit->update([
                'paid_installments' => $deposit->paid_installments + $count,
                'balance' => $deposit->balance + $amount,
            ]);
            $this->audit($deposit, 'DEPOSIT', "Received {$count} installment(s), TZS ".number_format($amount, 2));

            return $amount;
        });

        return back()->with('success', 'Received TZS '.number_format($received).'.');
    }

    /** Return the contributions with the interest earned so far. */
    public function close(RecurringDeposit $deposit)
    {
        $paidOut = DB::transaction(function () use ($deposit) {
            $deposit = RecurringDeposit::whereKey($deposit->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($deposit->status, ['Active', 'Matured']), 403, 'This deposit is already closed.');

            $principal = (float) $deposit->balance;
            $deposit->update([
                'status' => 'Closed',
                'closed_date' => today()->toDateString(),
                'interest_paid' => $deposit->interestEarnedBy(today()),
                'balance' => 0,
            ]);

            $journals = app(JournalPoster::class);
            $journals->post($journals->recurringDepositClosed($deposit, $principal, Auth::id()));
            $this->audit($deposit, 'CLOSE', 'Closed recurring deposit, interest paid TZS '.number_format((float) $deposit->interest_paid, 2));

            return $principal + $deposit->interest_paid;
        });

        return back()->with('success', 'Deposit closed. Pay the client TZS '.number_format($paidOut).'.');
    }

    private function audit(RecurringDeposit $deposit, string $action, string $summary): void
    {
        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => Auth::user()->username,
            'action' => $action,
            'entity_type' => 'RecurringDeposit',
            'entity_id' => $deposit->id,
            'entity_code' => $deposit->deposit_no,
            'summary' => $summary,
            'institution_id' => $deposit->institution_id,
        ]);
    }
}

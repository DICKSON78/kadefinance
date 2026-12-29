<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Charge;
use App\Models\ChargeApplication;
use App\Models\Client;
use App\Models\FixedDeposit;
use App\Models\InterestPosting;
use App\Models\Loan;
use App\Models\RecurringDeposit;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\SavingsTransaction;
use App\Services\JournalPoster;
use App\Services\SavingsCharges;
use App\Services\SavingsService;
use App\Support\ReportPeriod;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SavingsAccountController extends Controller
{
    public function __construct(private SavingsService $savings) {}

    public function index(Request $request)
    {
        $query = SavingsAccount::with(['client', 'product']);

        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('account_no', 'like', "%{$request->search}%")
                    ->orWhereHas('client', fn ($c) => $c->where('first_name', 'like', "%{$request->search}%")
                        ->orWhere('last_name', 'like', "%{$request->search}%"));
            });
        }
        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $stats = [
            'total' => SavingsAccount::count(),
            'active' => SavingsAccount::where('status', 'Active')->count(),
            'balance' => SavingsAccount::sum('balance'),
            'interest_accrued' => SavingsAccount::sum('interest_accrued'),
        ];

        $accounts = $query->orderByDesc('id')->paginate(15)->withQueryString();

        return view('savings.index', compact('accounts', 'stats'));
    }

    public function create()
    {
        $clients = Client::where('is_active', true)->orderBy('first_name')->get();
        $products = SavingsProduct::where('is_active', true)->where('type', 'savings')->get();

        return view('savings.create', compact('clients', 'products'))->with('account', new SavingsAccount);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'client_id' => ['required', Tenant::exists('clients')],
            'product_id' => ['required', Tenant::exists('savings_products')],
            'opened_at' => ['nullable', 'date'],
        ]);

        $product = SavingsProduct::findOrFail($data['product_id']);
        $institution = Tenant::institution();

        $account = SavingsAccount::create([
            'account_no' => 'ACC-'.str_pad((SavingsAccount::withoutGlobalScopes()->max('id') ?? 0) + 1, 6, '0', STR_PAD_LEFT),
            'client_id' => $data['client_id'],
            'product_id' => $product->id,
            'balance' => 0,
            'interest_rate' => $product->interest_rate,
            'institution_id' => $institution?->id,
            'branch_id' => isset($data['branch_id']) ? $data['branch_id'] : Auth::user()->branch_id,
            'status' => 'Active',
            'opened_at' => now(),
            'created_by' => Auth::id(),
        ]);

        app(SavingsCharges::class)->opened($account, (int) Auth::id());

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'CREATE',
            'entity_type' => 'SavingsAccount',
            'entity_id' => $account->id,
            'entity_code' => $account->account_no,
            'summary' => 'Opened savings account',
            'institution_id' => $institution?->id,
        ]);

        return redirect()->route('savings.show', $account)
            ->with('success', 'Savings account opened successfully: '.$account->account_no);
    }

    public function show(SavingsAccount $account)
    {
        $account->load(['client', 'product', 'interestTo', 'transactions' => fn ($q) => $q->orderByDesc('id')]);

        $charges = Charge::usableOn('savings', Charge::ON_REQUEST, $account->product_id)->orderBy('name')->get();

        $loans = Loan::where('client_id', $account->client_id)->whereIn('status', ['Disbursed', 'Active'])->get();

        return view('savings.show', [
            'account' => $account, 'charges' => $charges, 'loans' => $loans, 'due' => $account->chargesDue()->with('charge')->get(),
            'others' => SavingsAccount::where('client_id', $account->client_id)->whereKeyNot($account->id)->where('status', 'Active')->get(['id', 'account_no']),
        ]);
    }

    /** How far below zero the account may go. */
    public function overdraft(Request $request, SavingsAccount $account): RedirectResponse
    {
        $data = $request->validate(['overdraft_limit' => ['required', 'numeric', 'min:'.max(0, -(float) $account->balance), 'max:'.(float) $account->product?->overdraft_max]], [
            'overdraft_limit.max' => 'The product allows at most TZS :max.', 'overdraft_limit.min' => 'The account is already TZS :min below zero.',
        ]);
        abort_unless($account->status === 'Active', 409, 'Account is not active.');
        $account->update($data);
        AuditLog::record('OVERDRAFT', $account, $account->account_no, 'Overdraft limit set to TZS '.number_format((float) $data['overdraft_limit']));

        return back()->with('success', $data['overdraft_limit'] > 0 ? 'The account may now go TZS '.number_format((float) $data['overdraft_limit']).' below zero.' : 'The account has no overdraft any more.');
    }

    /** Which account of the client gets the interest of this one. */
    public function interestTo(Request $request, SavingsAccount $account): RedirectResponse
    {
        $data = $request->validate(['interest_to_id' => ['nullable', Rule::exists('savings_accounts', 'id')->where('client_id', $account->client_id)->where('status', 'Active')->whereNot('id', $account->id)]]);
        $account->update(['interest_to_id' => $data['interest_to_id'] ?? null]);
        AuditLog::record('UPDATE', $account, $account->account_no, 'Interest goes to '.($account->refresh()->interestTo?->account_no ?? 'the account itself'));

        return back()->with('success', 'Saved.');
    }

    public function waiveCharge(Request $request, ChargeApplication $application, SavingsCharges $charges): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:255']]);
        abort_unless($application->reference_type === 'savings_account', 404);

        try {
            $charges->waive($application, $data['reason'], (int) Auth::id());
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', 'The charge was waived.');
    }

    /** The owner of unclaimed savings came back. */
    public function giveBack(SavingsAccount $account): RedirectResponse
    {
        try {
            $this->savings->giveBack($account, (int) Auth::id());
        } catch (\DomainException $e) {
            return back()->withErrors(['general' => $e->getMessage()]);
        }

        return back()->with('success', 'The account is open again with its money.');
    }

    public function deposit(Request $request, SavingsAccount $account): RedirectResponse
    {
        abort_unless($account->status === 'Active', 403, 'Account is not active.');

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:'.max(500, (float) $account->product?->min_deposit)],
            'description' => ['nullable', 'string'],
            'payment_method' => ['nullable', 'in:Cash,Bank,Mobile_Money'],
        ]);

        $transaction = $this->orFail(fn () => $this->savings->deposit($account, round((float) $data['amount']), $data['payment_method'] ?? 'Cash', $data['description'] ?? null, Auth::id()));

        return back()->with('success', 'Deposit of TZS '.number_format($transaction->amount).' recorded successfully. Balance: TZS '.number_format($transaction->balance_after));
    }

    public function withdraw(Request $request, SavingsAccount $account): RedirectResponse
    {
        abort_unless($account->status === 'Active', 403, 'Account is not active.');

        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:'.max(500, (float) $account->product?->min_withdrawal)],
            'description' => ['nullable', 'string'],
            'payment_method' => ['nullable', 'in:Cash,Bank,Mobile_Money'],
        ]);

        $transaction = $this->orFail(fn () => $this->savings->withdraw($account, round((float) $data['amount']), $data['payment_method'] ?? 'Cash', $data['description'] ?? null, Auth::id()));

        return back()->with('success', 'Withdrawal of TZS '.number_format($transaction->amount).' recorded successfully. Balance: TZS '.number_format($transaction->balance_after));
    }

    /** Pay a running loan of the same client out of the savings. */
    public function payLoan(Request $request, SavingsAccount $account): RedirectResponse
    {
        Gate::authorize('loans.repay');

        $data = $request->validate([
            'loan_id' => ['required', Tenant::exists('loans')],
            'amount' => ['required', 'numeric', 'min:1'],
        ]);
        $loan = Loan::findOrFail($data['loan_id']);
        $repayment = $this->orFail(fn () => $this->savings->payLoan($account, $loan, round((float) $data['amount']), Auth::id()));

        return back()->with('success', 'TZS '.number_format($repayment->amount).' from savings paid loan '.$loan->loan_no.' (receipt '.$repayment->payment_no.').');
    }

    public function reverse(Request $request, SavingsTransaction $transaction): RedirectResponse
    {
        $data = $request->validate(['reversal_reason' => ['required', 'string', 'min:5', 'max:255']]);
        $this->orFail(fn () => $this->savings->reverse($transaction, $data['reversal_reason'], Auth::id()));

        return back()->with('success', $transaction->reference.' was reversed.');
    }

    /** Keep part of the savings from being taken out, for example as security for a loan. Zero frees it. */
    public function hold(Request $request, SavingsAccount $account): RedirectResponse
    {
        $data = $request->validate([
            'held_amount' => ['required', 'numeric', 'min:0', 'max:'.max(0, (float) $account->balance - $account->guaranteed())],
            'held_reason' => ['nullable', 'required_unless:held_amount,0', 'string', 'max:255'],
        ]);
        $held = round((float) $data['held_amount'], 2);
        $account->update(['held_amount' => $held, 'held_reason' => $held > 0 ? $data['held_reason'] : null]);
        AuditLog::record('HOLD', $account, $account->account_no, $held > 0 ? 'Held TZS '.number_format($held).': '.$data['held_reason'] : 'Freed the held savings');

        return back()->with('success', $held > 0 ? 'TZS '.number_format($held).' is now held.' : 'Nothing is held on this account any more.');
    }

    /**
     * Show a broken savings rule next to the amount.
     *
     * @template T
     *
     * @param  callable(): T  $movement
     * @return T
     */
    private function orFail(callable $movement): mixed
    {
        try {
            return $movement();
        } catch (\DomainException $e) {
            throw ValidationException::withMessages(['amount' => $e->getMessage()]);
        }
    }

    /** Pay out what is left and close the account. */
    public function close(Request $request, SavingsAccount $account): RedirectResponse
    {
        $data = $request->validate(['payment_method' => ['required', 'in:Cash,Bank,Mobile_Money']]);

        $balance = DB::transaction(function () use ($account, $data): float {
            $account = SavingsAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            abort_unless($account->status === 'Active', 409, 'Only an active account can be closed.');
            if ($account->lockedUntil() && $account->balance > 0) {
                throw ValidationException::withMessages(['amount' => 'The savings are locked in until '.$account->lockedUntil()->format('d M Y').'.']);
            }

            if ($account->held_amount > 0) {
                throw ValidationException::withMessages(['amount' => 'TZS '.number_format($account->held_amount).' is held on this account. Free it first.']);
            }

            if (($behind = $account->guaranteed()) > 0) {
                throw ValidationException::withMessages(['amount' => 'TZS '.number_format($behind).' stands behind a loan. The account can be closed when that loan is paid.']);
            }

            app(SavingsCharges::class)->collect($account, (int) Auth::id());
            $account->refresh();
            if ($account->chargesDue()->exists() || $account->balance < 0) {
                throw ValidationException::withMessages(['amount' => $account->balance < 0 ? 'The account is TZS '.number_format(-$account->balance).' below zero. That must be paid first.' : 'Charges are due on this account. Pay or waive them first.']);
            }

            $balance = (float) $account->balance;
            if ($balance > 0) {
                $transaction = $account->transactions()->create([
                    'type' => 'Withdrawal', 'amount' => $balance, 'balance_before' => $balance, 'balance_after' => 0,
                    'reference' => 'WDR-'.str_pad((string) ((SavingsTransaction::withoutGlobalScopes()->max('id') ?? 0) + 1), 6, '0', STR_PAD_LEFT),
                    'description' => 'Account closed', 'payment_method' => $data['payment_method'], 'created_by' => Auth::id(),
                ]);
                $this->postJournal($transaction);
            }
            $account->update(['balance' => 0, 'status' => 'Closed', 'closed_at' => now()]);
            AuditLog::record('CLOSE', $account, $account->account_no, 'Account closed, paid out TZS '.number_format($balance));

            return $balance;
        });

        return back()->with('success', 'Account closed. TZS '.number_format($balance).' was paid out.');
    }

    /** The account's statement for a period, ready to print. */
    public function transactions(Request $request, SavingsAccount $account): View
    {
        $period = ReportPeriod::fromRequest($request, 'year');
        $before = $account->transactions()->where('created_at', '<', $period->start)->latest('id')->first();
        $next = $account->transactions()->where('created_at', '>=', $period->start)->oldest('id')->first();

        return view('savings.transactions', [
            'account' => $account->load('client', 'product'),
            'period' => $period,
            'opening' => (float) ($before?->balance_after ?? $next?->balance_before ?? $account->balance),
            'transactions' => $account->transactions()->whereDate('created_at', '>=', $period->start)->whereDate('created_at', '<=', $period->end)->orderBy('id')->get(),
        ]);
    }

    // ==================== SAVINGS DASHBOARD ====================

    public function dashboard()
    {
        $stats = [
            'total_accounts' => SavingsAccount::where('status', 'Active')->count(),
            'total_balance' => (float) SavingsAccount::where('status', 'Active')->sum('balance'),
            'avg_balance' => (float) SavingsAccount::where('status', 'Active')->avg('balance') ?: 0,
            'total_deposits' => (float) SavingsTransaction::where('type', 'Deposit')->whereNull('reversed_at')->sum('amount'),
            'total_withdrawals' => (float) SavingsTransaction::where('type', 'Withdrawal')->whereNull('reversed_at')->sum('amount'),
            'interest_posted' => (float) SavingsTransaction::where('type', 'Interest')->sum('amount'),
        ];

        $recent = SavingsTransaction::with(['account.client', 'account.product'])
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        $monthExpr = DB::connection()->getDriverName() === 'sqlite' ? "strftime('%Y-%m', created_at)" : "DATE_FORMAT(created_at, '%Y-%m')";
        $rawTrends = SavingsTransaction::select(
            DB::raw("{$monthExpr} as month"),
            DB::raw("COALESCE(SUM(CASE WHEN type = 'Deposit' AND reversed_at IS NULL THEN amount ELSE 0 END), 0) as deposits"),
            DB::raw("COALESCE(SUM(CASE WHEN type = 'Withdrawal' AND reversed_at IS NULL THEN amount ELSE 0 END), 0) as withdrawals")
        )
            ->where('created_at', '>=', now()->subMonths(5)->startOfMonth())
            ->groupBy('month')
            ->orderBy('month')
            ->get();

        $trends = collect();
        for ($i = 5; $i >= 0; $i--) {
            $month = now()->startOfMonth()->subMonths($i);
            $key = $month->format('Y-m');
            $row = $rawTrends->firstWhere('month', $key);
            $trends->push((object) [
                'month' => $month->format('M'),
                'deposits' => (float) ($row->deposits ?? 0),
                'withdrawals' => (float) ($row->withdrawals ?? 0),
            ]);
        }

        $byProduct = SavingsAccount::where('status', 'Active')->with('product')
            ->selectRaw('product_id, COUNT(*) as accounts')->groupBy('product_id')->orderByDesc('accounts')->get();
        $termDeposits = (float) FixedDeposit::whereIn('status', ['Active', 'Matured'])->sum('principal_amount')
            + (float) RecurringDeposit::sum('balance');
        $held = $stats['total_balance'] + $termDeposits;
        $lockedRatio = $held > 0 ? round($termDeposits / $held * 100, 1) : null;

        return view('savings.dashboard', compact('stats', 'recent', 'trends', 'byProduct', 'termDeposits', 'lockedRatio'));
    }

    // ==================== INTEREST POSTING ====================

    public function postInterestForm()
    {
        $products = SavingsProduct::where('is_active', true)->orderBy('name')->get();

        return view('savings.post_interest', compact('products'));
    }

    public function postInterest(Request $request): View
    {
        $data = $request->validate([
            'product_id' => ['nullable', Tenant::exists('savings_products')],
            'as_of_date' => ['required', 'date', 'before_or_equal:today'],
            'first_day' => ['nullable', 'date', 'before_or_equal:as_of_date'],
        ]);
        $until = CarbonImmutable::parse($data['as_of_date']);
        $firstDay = isset($data['first_day']) ? CarbonImmutable::parse($data['first_day']) : null;

        $results = SavingsProduct::when($data['product_id'] ?? null, fn ($query, $id) => $query->whereKey($id), fn ($query) => $query->where('is_active', true))
            ->orderBy('name')->get()
            ->map(fn (SavingsProduct $product) => $this->savings->postInterest($product, $until, $firstDay, Auth::id()))->all();

        return view('savings.post_interest', [
            'products' => SavingsProduct::where('is_active', true)->orderBy('name')->get(),
            'results' => $results,
            'selectedProduct' => $request->product_id,
            'asOfDate' => $data['as_of_date'],
        ]);
    }

    private function postJournal(SavingsTransaction $transaction, ?string $date = null): void
    {
        $journals = app(JournalPoster::class);
        $journal = $journals->post($journals->savings($transaction, $date));

        $transaction->update(['journal_id' => $journal?->id]);
    }

    public function interestHistory(Request $request)
    {
        $postings = InterestPosting::with('product')
            ->orderByDesc('id')
            ->paginate(50)
            ->withQueryString();

        return view('savings.interest_history', compact('postings'));
    }

    // ==================== TRANSFER BETWEEN ACCOUNTS ====================

    public function transferForm(SavingsAccount $account)
    {
        abort_unless($account->status === 'Active', 403, 'Account is not active.');

        $account->load(['client', 'product']);

        $accounts = SavingsAccount::where('status', 'Active')
            ->where('id', '!=', $account->id)
            ->with('client')
            ->orderBy('account_no')
            ->get();

        return view('savings.transfer', compact('account', 'accounts'));
    }

    public function transfer(Request $request, SavingsAccount $account)
    {
        abort_unless($account->status === 'Active', 403, 'Source account is not active.');

        $data = $request->validate([
            'to_account_id' => ['required', Tenant::exists('savings_accounts')],
            'amount' => ['required', 'numeric', 'gt:0'],
            'reference' => ['nullable', 'string', 'max:255'],
        ]);

        if ((int) $data['to_account_id'] === $account->id) {
            return back()->withErrors(['to_account_id' => 'Cannot transfer to the same account.']);
        }

        $toAccount = SavingsAccount::findOrFail($data['to_account_id']);
        if ($toAccount->status !== 'Active') {
            return back()->withErrors(['to_account_id' => 'Destination account is not active.']);
        }

        $amount = round((float) $data['amount'], 2);
        if ($amount <= 0) {
            return back()->withErrors(['amount' => 'Amount must be greater than zero.']);
        }
        $this->orFail(fn () => $this->savings->transfer($account, $toAccount, $amount, $data['reference'] ?? null, Auth::id()));

        return redirect()->route('savings.show', $account)
            ->with('success', 'Transfer of TZS '.number_format($amount).' to '.$toAccount->account_no.' completed successfully.');
    }
}

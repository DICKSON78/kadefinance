<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Charge;
use App\Models\Client;
use App\Models\FixedDeposit;
use App\Models\InterestPosting;
use App\Models\RecurringDeposit;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\SavingsTransaction;
use App\Services\JournalPoster;
use App\Support\ReportPeriod;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SavingsAccountController extends Controller
{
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
        $account->load(['client', 'product', 'transactions' => fn ($q) => $q->orderByDesc('id')]);

        $charges = Charge::usableOn('savings', Charge::ON_REQUEST)->orderBy('name')->get();

        return view('savings.show', compact('account', 'charges'));
    }

    public function deposit(Request $request, SavingsAccount $account)
    {
        abort_unless($account->status === 'Active', 403, 'Account is not active.');

        $request->validate([
            'amount' => ['required', 'numeric', 'min:'.max(500, (float) $account->product?->min_deposit)],
            'description' => ['nullable', 'string'],
            'payment_method' => ['nullable', 'in:Cash,Bank,Mobile_Money'],
        ]);

        $amount = round($request->amount, 0);
        DB::transaction(function () use ($account, $amount, $request) {
            $account = SavingsAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            $balanceBefore = $account->balance;
            $account->increment('balance', $amount);

            $transaction = SavingsTransaction::create([
                'savings_account_id' => $account->id,
                'type' => 'Deposit',
                'amount' => $amount,
                'balance_before' => $balanceBefore,
                'balance_after' => $account->balance,
                'reference' => 'DEP-'.str_pad((SavingsTransaction::withoutGlobalScopes()->max('id') ?? 0) + 1, 6, '0', STR_PAD_LEFT),
                'description' => $request->description ?? 'Savings account deposit',
                'payment_method' => $request->input('payment_method') ?? 'Cash',
                'created_by' => Auth::id(),
            ]);
            $this->postJournal($transaction);

            AuditLog::create([
                'user_id' => Auth::id(),
                'username' => auth()->user()->username,
                'action' => 'DEPOSIT',
                'entity_type' => 'SavingsAccount',
                'entity_id' => $account->id,
                'entity_code' => $account->account_no,
                'summary' => 'Deposit TZS '.number_format($amount, 2),
                'institution_id' => $account->institution_id,
            ]);
        });

        return back()->with('success', 'Deposit of TZS '.number_format($amount).' recorded successfully. Balance: TZS '.number_format($account->refresh()->balance));
    }

    public function withdraw(Request $request, SavingsAccount $account)
    {
        abort_unless($account->status === 'Active', 403, 'Account is not active.');

        $request->validate([
            'amount' => ['required', 'numeric', 'min:'.max(500, (float) $account->product?->min_withdrawal)],
            'description' => ['nullable', 'string'],
            'payment_method' => ['nullable', 'in:Cash,Bank,Mobile_Money'],
        ]);

        $amount = round($request->amount, 0);

        DB::transaction(function () use ($account, $amount, $request) {
            // Checked under a lock so two withdrawals cannot both spend the same balance.
            $account = SavingsAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
            $this->ensureMayTakeOut($account, $amount);

            $balanceBefore = $account->balance;
            $account->decrement('balance', $amount);

            $transaction = SavingsTransaction::create([
                'savings_account_id' => $account->id,
                'type' => 'Withdrawal',
                'amount' => $amount,
                'balance_before' => $balanceBefore,
                'balance_after' => $account->balance,
                'reference' => 'WDR-'.str_pad((SavingsTransaction::withoutGlobalScopes()->max('id') ?? 0) + 1, 6, '0', STR_PAD_LEFT),
                'description' => $request->description ?? 'Savings withdrawal',
                'payment_method' => $request->input('payment_method') ?? 'Cash',
                'created_by' => Auth::id(),
            ]);
            $this->postJournal($transaction);

            AuditLog::create([
                'user_id' => Auth::id(),
                'username' => auth()->user()->username,
                'action' => 'WITHDRAW',
                'entity_type' => 'SavingsAccount',
                'entity_id' => $account->id,
                'entity_code' => $account->account_no,
                'summary' => 'Withdrawal TZS '.number_format($amount, 2),
                'institution_id' => $account->institution_id,
            ]);
        });

        return back()->with('success', 'Withdrawal of TZS '.number_format($amount).' recorded successfully. Balance: TZS '.number_format($account->refresh()->balance));
    }

    /** What the product allows to leave the account, by withdrawal or transfer. Zero means no limit was set. */
    private function ensureMayTakeOut(SavingsAccount $account, float $amount): void
    {
        $product = $account->product;
        $today = $account->transactions()->whereIn('type', ['Withdrawal', 'Transfer_Out'])->whereDate('created_at', today())->get(['amount']);
        $left = (float) $account->balance - $amount;

        $problem = match (true) {
            $left < 0 => 'Insufficient balance. Balance: TZS '.number_format($account->balance),
            $account->lockedUntil() !== null => 'The savings are locked in until '.$account->lockedUntil()->format('d M Y').'.',
            $left < (float) $product?->min_balance => 'TZS '.number_format($product->min_balance).' must stay in the account. Close the account to take everything out.',
            $product?->max_withdrawal_per_day > 0 && $today->sum('amount') + $amount > $product->max_withdrawal_per_day => 'Daily withdrawals are limited to TZS '.number_format($product->max_withdrawal_per_day).'.',
            $product?->withdrawal_limit_count > 0 && $today->count() >= $product->withdrawal_limit_count => 'Only '.$product->withdrawal_limit_count.' withdrawals a day are allowed.',
            default => null,
        };

        if ($problem) {
            throw ValidationException::withMessages(['amount' => $problem]);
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
            'total_deposits' => (float) SavingsTransaction::where('type', 'Deposit')->sum('amount'),
            'total_withdrawals' => (float) SavingsTransaction::where('type', 'Withdrawal')->sum('amount'),
            'interest_posted' => (float) SavingsTransaction::where('type', 'Interest')->sum('amount'),
        ];

        $recent = SavingsTransaction::with(['account.client', 'account.product'])
            ->orderByDesc('id')
            ->limit(8)
            ->get();

        $monthExpr = DB::connection()->getDriverName() === 'sqlite' ? "strftime('%Y-%m', created_at)" : "DATE_FORMAT(created_at, '%Y-%m')";
        $rawTrends = SavingsTransaction::select(
            DB::raw("{$monthExpr} as month"),
            DB::raw("COALESCE(SUM(CASE WHEN type = 'Deposit' THEN amount ELSE 0 END), 0) as deposits"),
            DB::raw("COALESCE(SUM(CASE WHEN type = 'Withdrawal' THEN amount ELSE 0 END), 0) as withdrawals")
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

    public function postInterest(Request $request)
    {
        $data = $request->validate([
            'product_id' => ['nullable', Tenant::exists('savings_products')],
            'as_of_date' => ['required', 'date'],
        ]);

        $results = $this->postBulkInterest(
            $request->filled('product_id') ? $request->product_id : null,
            Carbon::parse($data['as_of_date'])->toDateString()
        );

        $products = SavingsProduct::where('is_active', true)->orderBy('name')->get();
        $selectedProduct = $request->product_id;
        $asOfDate = $data['as_of_date'];

        return view('savings.post_interest', compact('products', 'results', 'selectedProduct', 'asOfDate'));
    }

    private function postBulkInterest($productId = null, $asOfDate = null)
    {
        $asOfDate = $asOfDate ?: today()->toDateString();

        $products = SavingsProduct::query()
            ->when($productId, fn ($q) => $q->where('id', $productId))
            ->get();

        $results = [];
        foreach ($products as $product) {
            if ($product->interest_posting_frequency === 'maturity') {
                $results[] = ['product' => $product->name, 'accounts' => 0, 'interest' => 0, 'message' => 'Skipped - interest posted at maturity', 'errors' => []];

                continue;
            }
            if ((float) $product->interest_rate <= 0) {
                $results[] = ['product' => $product->name, 'accounts' => 0, 'interest' => 0, 'message' => 'Skipped - product has no interest rate', 'errors' => []];

                continue;
            }
            $results[] = $this->postInterestForProduct($product, $asOfDate);
        }

        return $results;
    }

    private function postInterestForProduct(SavingsProduct $product, string $asOfDate)
    {
        $daysInYear = ($product->days_in_year ?? '365') === '360' ? 360 : 365;
        $minBalance = (float) ($product->min_balance_for_interest ?? 0);

        $lastPosting = InterestPosting::where('product_id', $product->id)
            ->where('status', 'Posted')
            ->max('period_end');

        $periodStart = $lastPosting
            ? Carbon::parse($lastPosting)->addDay()->toDateString()
            : Carbon::parse($asOfDate)->subDays(30)->toDateString();

        if ($periodStart >= $asOfDate) {
            return ['product' => $product->name, 'accounts' => 0, 'interest' => 0, 'message' => 'Already posted for this period', 'errors' => []];
        }

        $days = Carbon::parse($periodStart)->diffInDays(Carbon::parse($asOfDate));
        if ($days <= 0) {
            return ['product' => $product->name, 'accounts' => 0, 'interest' => 0, 'message' => 'Invalid period', 'errors' => []];
        }

        $accounts = SavingsAccount::where('product_id', $product->id)
            ->where('status', 'Active')
            ->where('balance', '>=', $minBalance)
            ->get();

        $totalInterest = 0;
        $postedCount = 0;
        $errors = [];

        foreach ($accounts as $account) {
            $interest = $this->calculateSimpleInterest($account->balance, $product->interest_rate, $days, $daysInYear);
            if ($interest <= 0) {
                continue;
            }

            try {
                DB::transaction(function () use ($account, $product, $interest, $asOfDate, $days) {
                    $balanceBefore = $account->balance;
                    $balanceAfter = $balanceBefore + $interest;

                    $transaction = SavingsTransaction::create([
                        'savings_account_id' => $account->id,
                        'type' => 'Interest',
                        'amount' => $interest,
                        'balance_before' => $balanceBefore,
                        'balance_after' => $balanceAfter,
                        'reference' => 'INT-'.str_pad((SavingsTransaction::withoutGlobalScopes()->max('id') ?? 0) + 1, 6, '0', STR_PAD_LEFT),
                        'description' => 'Interest posting at '.$product->interest_rate.'% for '.$days.' days',
                        'created_by' => Auth::id(),
                    ]);

                    $account->increment('balance', $interest);
                    $account->increment('interest_accrued', $interest);

                    $this->postJournal($transaction, $asOfDate);
                });
                $totalInterest += $interest;
                $postedCount++;
            } catch (\Throwable $e) {
                $errors[] = 'Account '.$account->account_no.': '.$e->getMessage();
            }
        }

        InterestPosting::create([
            'product_id' => $product->id,
            'posting_date' => $asOfDate,
            'period_start' => $periodStart,
            'period_end' => $asOfDate,
            'total_accounts' => $postedCount,
            'total_interest' => $totalInterest,
            'status' => $postedCount > 0 ? 'Posted' : 'No Accounts',
            'created_by' => Auth::id(),
        ]);

        return [
            'product' => $product->name,
            'accounts' => $postedCount,
            'interest' => $totalInterest,
            'errors' => $errors,
            'message' => $postedCount.' account(s) posted, TZS '.number_format($totalInterest).' total interest',
        ];
    }

    private function calculateSimpleInterest($balance, $annualRate, $days, $daysInYear = 365)
    {
        if ($balance <= 0 || $annualRate <= 0 || $days <= 0) {
            return 0;
        }

        return round(($balance * ($annualRate / 100) * $days) / $daysInYear, 2);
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
        $reference = $data['reference'] ?? 'Transfer';

        DB::transaction(function () use ($account, $toAccount, $amount, $reference) {
            // Lock in id order so opposite transfers cannot deadlock.
            $locked = SavingsAccount::whereKey([$account->id, $toAccount->id])->orderBy('id')->lockForUpdate()->get()->keyBy('id');
            $account = $locked[$account->id];
            $toAccount = $locked[$toAccount->id];

            $this->ensureMayTakeOut($account, $amount);

            $fromBefore = $account->balance;
            $toBefore = $toAccount->balance;

            SavingsTransaction::create([
                'savings_account_id' => $account->id,
                'type' => 'Transfer_Out',
                'amount' => $amount,
                'balance_before' => $fromBefore,
                'balance_after' => $fromBefore - $amount,
                'reference' => $reference,
                'description' => 'Transfer to '.$toAccount->account_no,
                'created_by' => Auth::id(),
            ]);

            SavingsTransaction::create([
                'savings_account_id' => $toAccount->id,
                'type' => 'Transfer_In',
                'amount' => $amount,
                'balance_before' => $toBefore,
                'balance_after' => $toBefore + $amount,
                'reference' => $reference,
                'description' => 'Transfer from '.$account->account_no,
                'created_by' => Auth::id(),
            ]);

            $account->decrement('balance', $amount);
            $toAccount->increment('balance', $amount);

            AuditLog::create([
                'user_id' => Auth::id(),
                'username' => auth()->user()->username,
                'action' => 'TRANSFER',
                'entity_type' => 'SavingsAccount',
                'entity_id' => $account->id,
                'entity_code' => $account->account_no,
                'summary' => 'Transfer TZS '.number_format($amount, 2).' to '.$toAccount->account_no,
                'institution_id' => $account->institution_id,
            ]);
        });

        return redirect()->route('savings.show', $account)
            ->with('success', 'Transfer of TZS '.number_format($amount).' to '.$toAccount->account_no.' completed successfully.');
    }
}

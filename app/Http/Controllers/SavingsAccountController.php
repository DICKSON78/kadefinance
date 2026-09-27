<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Coa;
use App\Models\Institution;
use App\Models\InterestPosting;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\SavingsTransaction;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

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
            'client_id' => ['required', 'exists:clients,id'],
            'product_id' => ['required', 'exists:savings_products,id'],
            'opened_at' => ['nullable', 'date'],
        ]);

        $product = SavingsProduct::findOrFail($data['product_id']);
        $institution = \App\Support\Tenant::institution();

        $account = SavingsAccount::create([
            'account_no' => 'ACC-' . str_pad((SavingsAccount::max('id') ?? 0) + 1, 6, '0', STR_PAD_LEFT),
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
            ->with('success', 'Savings account opened successfully: ' . $account->account_no);
    }

    public function show(SavingsAccount $account)
    {
        $account->load(['client', 'product', 'transactions' => fn ($q) => $q->orderByDesc('id')]);
        return view('savings.show', compact('account'));
    }

    public function deposit(Request $request, SavingsAccount $account)
    {
        abort_unless($account->status === 'Active', 403, 'Account is not active.');

        $request->validate([
            'amount' => ['required', 'numeric', 'min:500'],
            'description' => ['nullable', 'string'],
            'product_deposit' => ['nullable', 'boolean'],
        ]);

        $amount = round($request->amount, 0);
        $balanceBefore = $account->balance;

        DB::transaction(function () use ($account, $amount, $balanceBefore, $request) {
            $account->increment('balance', $amount);

            SavingsTransaction::create([
                'savings_account_id' => $account->id,
                'type' => 'Deposit',
                'amount' => $amount,
                'balance_before' => $balanceBefore,
                'balance_after' => $account->balance,
                'reference' => 'DEP-' . str_pad((SavingsTransaction::max('id') ?? 0) + 1, 6, '0', STR_PAD_LEFT),
                'description' => $request->description ?? 'Savings account deposit',
                'created_by' => Auth::id(),
            ]);

            AuditLog::create([
                'user_id' => Auth::id(),
                'username' => auth()->user()->username,
                'action' => 'DEPOSIT',
                'entity_type' => 'SavingsAccount',
                'entity_id' => $account->id,
                'entity_code' => $account->account_no,
                'summary' => 'Deposit TZS ' . number_format($amount, 2),
                'institution_id' => $account->institution_id,
            ]);
        });

        return back()->with('success', 'Deposit of TZS ' . number_format($amount) . ' recorded successfully. Balance: TZS ' . number_format($account->refresh()->balance));
    }

    public function withdraw(Request $request, SavingsAccount $account)
    {
        abort_unless($account->status === 'Active', 403, 'Account is not active.');

        $request->validate([
            'amount' => ['required', 'numeric', 'min:500'],
            'description' => ['nullable', 'string'],
        ]);

        $amount = round($request->amount, 0);
        $product = $account->product;

        $minWithdrawal = $product?->min_withdrawal ?? 0;
        $maxPerDay = $product?->max_withdrawal_per_day ?? PHP_INT_MAX;

        if ($amount < $minWithdrawal) {
            return back()->withErrors(['amount' => 'Minimum withdrawal amount is TZS ' . number_format($minWithdrawal)]);
        }
        if ($amount > $maxPerDay) {
            return back()->withErrors(['amount' => 'Daily withdrawals are limited to TZS ' . number_format($maxPerDay)]);
        }

        $todayWithdrawals = $account->transactions()
            ->where('type', 'Withdrawal')
            ->whereDate('created_at', today())
            ->sum('amount');
        if (($todayWithdrawals + $amount) > $maxPerDay) {
            return back()->withErrors(['amount' => 'The daily withdrawal limit has been reached.']);
        }

        if ($account->balance < $amount) {
            return back()->withErrors(['amount' => 'Insufficient balance. Balance: TZS ' . number_format($account->balance)]);
        }

        $balanceBefore = $account->balance;

        DB::transaction(function () use ($account, $amount, $balanceBefore, $request) {
            $account->decrement('balance', $amount);

            SavingsTransaction::create([
                'savings_account_id' => $account->id,
                'type' => 'Withdrawal',
                'amount' => $amount,
                'balance_before' => $balanceBefore,
                'balance_after' => $account->balance,
                'reference' => 'WDR-' . str_pad((SavingsTransaction::max('id') ?? 0) + 1, 6, '0', STR_PAD_LEFT),
                'description' => $request->description ?? 'Savings withdrawal',
                'created_by' => Auth::id(),
            ]);

            AuditLog::create([
                'user_id' => Auth::id(),
                'username' => auth()->user()->username,
                'action' => 'WITHDRAW',
                'entity_type' => 'SavingsAccount',
                'entity_id' => $account->id,
                'entity_code' => $account->account_no,
                'summary' => 'Withdrawal TZS ' . number_format($amount, 2),
                'institution_id' => $account->institution_id,
            ]);
        });

        return back()->with('success', 'Withdrawal of TZS ' . number_format($amount) . ' recorded successfully. Balance: TZS ' . number_format($account->refresh()->balance));
    }

    public function transactions(SavingsAccount $account)
    {
        $account->load(['transactions' => fn ($q) => $q->orderByDesc('id')]);
        return view('savings.transactions', compact('account'));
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
            ->limit(15)
            ->get();

        $rawTrends = SavingsTransaction::select(
            DB::raw("DATE_FORMAT(created_at, '%Y-%m') as month"),
            DB::raw("COALESCE(SUM(CASE WHEN type = 'Deposit' THEN amount ELSE 0 END), 0) as deposits"),
            DB::raw("COALESCE(SUM(CASE WHEN type = 'Withdrawal' THEN amount ELSE 0 END), 0) as withdrawals")
        )
            ->where('created_at', '>=', now()->subMonths(5)->startOfMonth())
            ->groupBy('month')
            ->orderBy('month')
            ->get();

        $trends = collect();
        for ($i = 5; $i >= 0; $i--) {
            $month = now()->subMonths($i);
            $key = $month->format('Y-m');
            $row = $rawTrends->firstWhere('month', $key);
            $trends->push((object) [
                'month' => $month->format('M y'),
                'deposits' => (float) ($row->deposits ?? 0),
                'withdrawals' => (float) ($row->withdrawals ?? 0),
            ]);
        }

        return view('savings.dashboard', compact('stats', 'recent', 'trends'));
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
            'product_id' => ['nullable', 'exists:savings_products,id'],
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

        $liabilityCoa = $product->coa_liability ?: $this->defaultCoa('Liability', 'Credit');
        $expenseCoa = $product->coa_interest_expense ?: $this->defaultCoa('Expense', 'Debit');

        $totalInterest = 0;
        $postedCount = 0;
        $errors = [];

        foreach ($accounts as $account) {
            $interest = $this->calculateSimpleInterest($account->balance, $product->interest_rate, $days, $daysInYear);
            if ($interest <= 0) {
                continue;
            }

            try {
                DB::transaction(function () use ($account, $product, $interest, $asOfDate, $periodStart, $days, $liabilityCoa, $expenseCoa) {
                    $balanceBefore = $account->balance;
                    $balanceAfter = $balanceBefore + $interest;

                    $transaction = SavingsTransaction::create([
                        'savings_account_id' => $account->id,
                        'type' => 'Interest',
                        'amount' => $interest,
                        'balance_before' => $balanceBefore,
                        'balance_after' => $balanceAfter,
                        'reference' => 'INT-' . str_pad((SavingsTransaction::max('id') ?? 0) + 1, 6, '0', STR_PAD_LEFT),
                        'description' => 'Interest posting at ' . $product->interest_rate . '% for ' . $days . ' days',
                        'created_by' => Auth::id(),
                    ]);

                    $account->increment('balance', $interest);
                    $account->increment('interest_accrued', $interest);

                    $entryNo = 'JE-' . date('Y') . '-' . str_pad((JournalEntry::max('id') ?? 0) + 1, 5, '0', STR_PAD_LEFT);
                    $journal = JournalEntry::create([
                        'journal_no' => $entryNo,
                        'entry_date' => $asOfDate,
                        'description' => 'Savings interest posting - ' . $account->account_no . ' (' . $periodStart . ' to ' . $asOfDate . ')',
                        'reference_type' => 'savings_interest',
                        'reference_id' => $transaction->id,
                        'status' => 'Posted',
                        'institution_id' => $account->institution_id,
                        'branch_id' => $account->branch_id,
                        'created_by' => Auth::id(),
                    ]);

                    JournalEntryLine::create([
                        'journal_id' => $journal->id,
                        'coa_id' => $expenseCoa?->id,
                        'debit' => $interest,
                        'credit' => 0,
                        'memo' => 'Savings interest - ' . $account->account_no,
                    ]);

                    JournalEntryLine::create([
                        'journal_id' => $journal->id,
                        'coa_id' => $liabilityCoa?->id,
                        'debit' => 0,
                        'credit' => $interest,
                        'memo' => 'Savings interest accrued - ' . $account->account_no,
                    ]);

                    $transaction->update(['journal_id' => $journal->id]);
                });
                $totalInterest += $interest;
                $postedCount++;
            } catch (\Throwable $e) {
                $errors[] = 'Account ' . $account->account_no . ': ' . $e->getMessage();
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
            'message' => $postedCount . ' account(s) posted, TZS ' . number_format($totalInterest) . ' total interest',
        ];
    }

    private function calculateSimpleInterest($balance, $annualRate, $days, $daysInYear = 365)
    {
        if ($balance <= 0 || $annualRate <= 0 || $days <= 0) {
            return 0;
        }
        return round(($balance * ($annualRate / 100) * $days) / $daysInYear, 2);
    }

    private function defaultCoa(string $type, string $normalBalance)
    {
        return Coa::query()
            ->where('type', $type)
            ->where('normal_balance', $normalBalance)
            ->orderBy('code')
            ->first();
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
            'to_account_id' => ['required', 'exists:savings_accounts,id'],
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
        if ($account->balance < $amount) {
            return back()->withErrors(['amount' => 'Insufficient balance in source account.']);
        }

        $reference = $data['reference'] ?? 'Transfer';

        DB::transaction(function () use ($account, $toAccount, $amount, $reference) {
            $fromBefore = $account->balance;
            $toBefore = $toAccount->balance;

            SavingsTransaction::create([
                'savings_account_id' => $account->id,
                'type' => 'Transfer_Out',
                'amount' => $amount,
                'balance_before' => $fromBefore,
                'balance_after' => $fromBefore - $amount,
                'reference' => $reference,
                'description' => 'Transfer to ' . $toAccount->account_no,
                'created_by' => Auth::id(),
            ]);

            SavingsTransaction::create([
                'savings_account_id' => $toAccount->id,
                'type' => 'Transfer_In',
                'amount' => $amount,
                'balance_before' => $toBefore,
                'balance_after' => $toBefore + $amount,
                'reference' => $reference,
                'description' => 'Transfer from ' . $account->account_no,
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
                'summary' => 'Transfer TZS ' . number_format($amount, 2) . ' to ' . $toAccount->account_no,
                'institution_id' => $account->institution_id,
            ]);
        });

        return redirect()->route('savings.show', $account)
            ->with('success', 'Transfer of TZS ' . number_format($amount) . ' to ' . $toAccount->account_no . ' completed successfully.');
    }
}
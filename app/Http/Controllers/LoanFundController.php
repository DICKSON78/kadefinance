<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Loan;
use App\Models\LoanFundAccount;
use App\Models\LoanFundTransaction;
use App\Models\LoanRepayment;
use App\Services\JournalPoster;
use App\Support\Tenant;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class LoanFundController extends Controller
{
    public function index()
    {
        $accounts = LoanFundAccount::withCount('transactions')->orderBy('name')->get();

        $totalDeposits = (float) LoanFundTransaction::where('type', 'Deposit')->sum('amount');
        $totalWithdrawals = (float) LoanFundTransaction::where('type', 'Withdrawal')->sum('amount');
        $totalDisbursed = (float) Loan::whereIn('status', ['Disbursed', 'Active', 'Paid', 'Bad'])
            ->sum('disbursed_amount');
        // Principal that came back can be lent again.
        $totalRepaid = (float) LoanRepayment::sum('principal');

        $stats = [
            'total_fund' => $totalDeposits,
            'total_withdrawals' => $totalWithdrawals,
            'total_disbursed' => $totalDisbursed,
            'total_repaid' => $totalRepaid,
            'available' => $totalDeposits - $totalWithdrawals - $totalDisbursed + $totalRepaid,
            'account_balance' => (float) LoanFundAccount::where('status', 'Active')->sum('balance'),
        ];

        $recent = LoanFundTransaction::with('account')->orderByDesc('id')->limit(10)->get();

        return view('accounting.loan_fund', compact('accounts', 'stats', 'recent'));
    }

    public function storeAccount(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'source' => ['required', Rule::in(['internal', 'share_capital', 'bank', 'donor', 'other'])],
            'opening_balance' => ['nullable', 'numeric', 'min:0'],
            'description' => ['nullable', 'string'],
        ]);

        $institution = Tenant::institution();

        $account = DB::transaction(function () use ($data, $institution) {
            $account = LoanFundAccount::create([
                'account_no' => 'LF-'.str_pad((LoanFundAccount::withoutGlobalScopes()->max('id') ?? 0) + 1, 5, '0', STR_PAD_LEFT),
                'name' => $data['name'],
                'balance' => $data['opening_balance'] ?? 0,
                'source' => $data['source'],
                'description' => $data['description'] ?? null,
                'status' => 'Active',
                'institution_id' => $institution?->id,
                'branch_id' => Auth::user()->branch_id,
                'created_by' => Auth::id(),
            ]);

            $opening = (float) ($data['opening_balance'] ?? 0);
            if ($opening > 0) {
                $transaction = LoanFundTransaction::create([
                    'loan_fund_account_id' => $account->id,
                    'type' => 'Deposit',
                    'amount' => $opening,
                    'description' => 'Opening balance',
                    'transaction_date' => today(),
                    'created_by' => Auth::id(),
                ]);
                $this->postJournal($transaction, $data['source']);
            }

            return $account;
        });

        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => auth()->user()->username,
            'action' => 'CREATE',
            'entity_type' => 'LoanFundAccount',
            'entity_id' => $account->id,
            'entity_code' => $account->account_no,
            'summary' => 'Opened loan fund account: '.$account->name,
            'institution_id' => $institution?->id,
        ]);

        return redirect()->route('accounting.loan_fund')
            ->with('success', 'Loan fund account "'.$account->name.'" created.');
    }

    public function deposit(Request $request)
    {
        $data = $request->validate([
            'account_id' => ['required', Tenant::exists('loan_fund_accounts')],
            'amount' => ['required', 'numeric', 'gt:0'],
            'source' => ['required', Rule::in(['internal', 'share_capital', 'bank', 'donor', 'other'])],
            'reference' => ['nullable', 'string', 'max:255'],
        ]);

        $account = LoanFundAccount::findOrFail($data['account_id']);
        abort_unless($account->status === 'Active', 403, 'Account is not active.');

        $amount = round((float) $data['amount'], 2);

        DB::transaction(function () use ($account, $amount, $data) {
            $account->increment('balance', $amount);

            $transaction = LoanFundTransaction::create([
                'loan_fund_account_id' => $account->id,
                'type' => 'Deposit',
                'amount' => $amount,
                'description' => 'Loan Fund: '.$data['source'].(! empty($data['reference']) ? ' - '.$data['reference'] : ''),
                'transaction_date' => today(),
                'created_by' => Auth::id(),
            ]);
            $this->postJournal($transaction, $data['source']);

            AuditLog::create([
                'user_id' => Auth::id(),
                'username' => auth()->user()->username,
                'action' => 'DEPOSIT',
                'entity_type' => 'LoanFundAccount',
                'entity_id' => $account->id,
                'entity_code' => $account->account_no,
                'summary' => 'Loan fund deposit TZS '.number_format($amount, 2),
                'institution_id' => $account->institution_id,
            ]);
        });

        return redirect()->route('accounting.loan_fund')
            ->with('success', 'TZS '.number_format($amount).' added to '.$account->name.'. Available for lending.');
    }

    public function withdraw(Request $request)
    {
        $data = $request->validate([
            'account_id' => ['required', Tenant::exists('loan_fund_accounts')],
            'amount' => ['required', 'numeric', 'gt:0'],
            'description' => ['nullable', 'string', 'max:255'],
        ]);

        $account = LoanFundAccount::findOrFail($data['account_id']);
        abort_unless($account->status === 'Active', 403, 'Account is not active.');

        $amount = round((float) $data['amount'], 2);
        if ($account->balance < $amount) {
            return back()->withErrors(['amount' => 'Insufficient balance in '.$account->name.'.']);
        }

        DB::transaction(function () use ($account, $amount, $data) {
            $account->decrement('balance', $amount);

            $transaction = LoanFundTransaction::create([
                'loan_fund_account_id' => $account->id,
                'type' => 'Withdrawal',
                'amount' => $amount,
                'description' => $data['description'] ?? 'Loan fund withdrawal',
                'transaction_date' => today(),
                'created_by' => Auth::id(),
            ]);
            $this->postJournal($transaction, $account->source);

            AuditLog::create([
                'user_id' => Auth::id(),
                'username' => auth()->user()->username,
                'action' => 'WITHDRAW',
                'entity_type' => 'LoanFundAccount',
                'entity_id' => $account->id,
                'entity_code' => $account->account_no,
                'summary' => 'Loan fund withdrawal TZS '.number_format($amount, 2),
                'institution_id' => $account->institution_id,
            ]);
        });

        return redirect()->route('accounting.loan_fund')
            ->with('success', 'TZS '.number_format($amount).' withdrawn from '.$account->name.'.');
    }

    public function history(Request $request)
    {
        $query = LoanFundTransaction::with('account');

        if ($request->filled('type')) {
            $query->where('type', $request->type);
        }
        if ($request->filled('account_id')) {
            $query->where('loan_fund_account_id', $request->account_id);
        }

        $transactions = $query->orderByDesc('transaction_date')->orderByDesc('id')->paginate(25)->withQueryString();
        $accounts = LoanFundAccount::where('status', 'Active')->orderBy('name')->get();

        return view('accounting.loan_fund_history', compact('transactions', 'accounts'));
    }

    private function postJournal(LoanFundTransaction $transaction, string $source): void
    {
        $journals = app(JournalPoster::class);
        $journals->post($journals->loanFundMovement($transaction, strtolower($source)));
    }
}

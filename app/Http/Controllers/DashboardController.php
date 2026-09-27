<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\FixedDeposit;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\RecurringDeposit;
use App\Models\SavingsAccount;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = Auth::user();

        $scope = fn ($query) => $user->institution_id
            ? $query->where('institution_id', $user->institution_id)
            : $query;

        $monthExpr = fn (string $column) => DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', $column)"
            : "DATE_FORMAT($column, '%Y-%m')";

        $totalClients = $scope(Client::query())->count();

        $totalActiveLoans = $scope(Loan::query())
            ->whereIn('status', ['Disbursed', 'Active'])->count();

        $portfolioOutstanding = $scope(Loan::query())
            ->whereIn('status', ['Disbursed', 'Active'])
            ->get()
            ->sum(fn ($l) => $l->outstandingBalance);

        $monthStart = now()->startOfMonth();

        $loanDisbursedThisMonth = $scope(Loan::query())
            ->where('disbursement_date', '>=', $monthStart)
            ->sum('disbursed_amount');

        $collectionsThisMonth = $user->institution_id
            ? LoanRepayment::where('payment_date', '>=', $monthStart)
                ->whereHas('loan', fn ($q) => $q->where('institution_id', $user->institution_id))
                ->sum('amount')
            : LoanRepayment::where('payment_date', '>=', $monthStart)->sum('amount');

        $totalSavings = $scope(SavingsAccount::query())->sum('balance');
        $activeSavingsAccounts = $scope(SavingsAccount::query())
            ->where('status', 'Active')->count();

        $fixedDeposits = $scope(FixedDeposit::query())->sum('principal_amount');
        $recurringDeposits = $scope(RecurringDeposit::query())->sum('balance');

        $pendingLoans = $scope(Loan::query())->where('status', 'Pending')->count();

        $recentLoans = $scope(Loan::with('client'))
            ->orderByDesc('created_at')->take(5)->get();

        $monthlyDisbursements = $scope(DB::table('loans'))
            ->selectRaw($monthExpr('disbursement_date') . ' as month, SUM(disbursed_amount) as total')
            ->whereNotNull('disbursement_date')
            ->where('disbursement_date', '>=', now()->subMonths(6)->startOfMonth())
            ->groupBy('month')
            ->orderBy('month')
            ->pluck('total', 'month')
            ->map(fn ($v) => (float) $v);

        $monthlyCollections = $user->institution_id
            ? DB::table('loan_repayments')
                ->join('loans', 'loans.id', '=', 'loan_repayments.loan_id')
                ->where('loan_repayments.payment_date', '>=', now()->subMonths(6)->startOfMonth())
                ->where('loans.institution_id', $user->institution_id)
                ->selectRaw($monthExpr('loan_repayments.payment_date') . ' as month, SUM(loan_repayments.amount) as total')
                ->groupBy('month')
                ->orderBy('month')
                ->pluck('total', 'month')
                ->map(fn ($v) => (float) $v)
            : $scope(DB::table('loan_repayments'))
                ->selectRaw($monthExpr('payment_date') . ' as month, SUM(amount) as total')
                ->where('payment_date', '>=', now()->subMonths(6)->startOfMonth())
                ->groupBy('month')
                ->orderBy('month')
                ->pluck('total', 'month')
                ->map(fn ($v) => (float) $v);

        return view('dashboard.index', compact(
            'totalClients', 'totalActiveLoans', 'portfolioOutstanding',
            'loanDisbursedThisMonth', 'collectionsThisMonth',
            'totalSavings', 'activeSavingsAccounts',
            'fixedDeposits', 'recurringDeposits', 'pendingLoans',
            'recentLoans', 'monthlyDisbursements', 'monthlyCollections',
        ));
    }
}

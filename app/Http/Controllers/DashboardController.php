<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\FixedDeposit;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\RecurringDeposit;
use App\Models\RepaymentSchedule;
use App\Models\SavingsAccount;
use App\Services\LoanBook;
use App\Support\Tenant;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /** The dashboard of the office is its lending; an insurance company has its own. */
    public function index(Request $request): View|RedirectResponse
    {
        if ($request->user()->isSuperAdmin()) {
            return redirect()->route('saas.dashboard');
        }
        if (Tenant::institution()?->isInsurer()) {
            return redirect()->route($request->user()->can('ins.view') ? 'ins.index' : 'home');
        }

        return $this->lending()->with('heading', 'Overview');
    }

    /** The overview of the lending app. */
    public function lending(): View
    {
        $institutionId = Tenant::currentId();

        $scope = fn ($query, string $column = 'institution_id') => $institutionId
            ? $query->where($column, $institutionId)
            : $query;

        $monthExpr = fn (string $column) => DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', $column)"
            : "DATE_FORMAT($column, '%Y-%m')";

        $totalClients = $scope(Client::query())->count();

        // Principal only: interest that has not been earned yet is not part of the portfolio.
        $book = app(LoanBook::class)->at(today());
        $activeLoans = $book->pluck('loan');
        $totalActiveLoans = $book->count();
        $portfolioOutstanding = $book->sum('principal');
        $arrears = ['1-30' => 0.0, '31-60' => 0.0, '61-90' => 0.0, '90+' => 0.0];

        foreach ($book->where('days', '>', 0) as ['days' => $days, 'principal' => $principal]) {
            $arrears[match (true) {
                $days <= 30 => '1-30', $days <= 60 => '31-60', $days <= 90 => '61-90', default => '90+'
            }] += $principal;
        }

        $parRatio = $portfolioOutstanding > 0 ? round(array_sum($arrears) / $portfolioOutstanding * 100, 1) : 0;

        $dueThisWeek = (float) RepaymentSchedule::whereIn('loan_id', $activeLoans->pluck('id'))
            ->whereIn('status', ['Pending', 'Partially_Paid'])
            ->whereDate('due_date', '>=', today())->whereDate('due_date', '<=', today()->addDays(6))
            ->sum(DB::raw('principal + interest + fees - paid_principal - paid_interest - paid_fees'));

        $loanStatuses = $scope(Loan::query())->toBase()->selectRaw('status, COUNT(*) as loans')->groupBy('status')->pluck('loans', 'status');

        $monthStart = now()->startOfMonth();

        $loanDisbursedThisMonth = $scope(Loan::query())
            ->where('disbursement_date', '>=', $monthStart)
            ->sum('disbursed_amount');

        $totalSavings = $scope(SavingsAccount::query())->sum('balance');
        $activeSavingsAccounts = $scope(SavingsAccount::query())
            ->where('status', 'Active')->count();

        $termDeposits = (float) $scope(FixedDeposit::whereIn('status', ['Active', 'Matured']))->sum('principal_amount')
            + (float) $scope(RecurringDeposit::query())->sum('balance');

        $recentLoans = $scope(Loan::with('client', 'product'))
            ->orderByDesc('created_at')->take(5)->get();

        // Every month is present, so a month without activity shows as zero.
        $months = collect(range(5, 0))->mapWithKeys(fn (int $ago) => [$monthStart->copy()->subMonths($ago)->format('Y-m') => 0.0]);
        $monthly = fn ($query, string $date, string $amount) => $months->merge($scope($query, 'loans.institution_id')
            ->selectRaw($monthExpr($date).' as month, SUM('.$amount.') as total')
            ->where($date, '>=', $monthStart->copy()->subMonths(5))
            ->groupBy('month')->pluck('total', 'month')
            ->only($months->keys())->map(fn ($total) => (float) $total));

        $monthlyDisbursements = $monthly(Loan::query()->toBase(), 'loans.disbursement_date', 'loans.disbursed_amount');
        $monthlyCollections = $monthly(LoanRepayment::query()->toBase()
            ->join('loans', 'loans.id', '=', 'loan_repayments.loan_id')
            ->whereNull('loan_repayments.reversed_at'), 'loan_repayments.payment_date', 'loan_repayments.amount');
        $collectionsThisMonth = $monthlyCollections[$monthStart->format('Y-m')];

        return view('loans.overview', compact(
            'totalClients', 'totalActiveLoans', 'portfolioOutstanding',
            'loanDisbursedThisMonth', 'collectionsThisMonth',
            'totalSavings', 'activeSavingsAccounts',
            'termDeposits', 'arrears', 'parRatio', 'dueThisWeek', 'loanStatuses',
            'recentLoans', 'monthlyDisbursements', 'monthlyCollections',
        ));
    }
}

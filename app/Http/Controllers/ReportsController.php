<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\RepaymentSchedule;
use App\Models\SavingsAccount;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ReportsController extends Controller
{
    public function portfolio(Request $request)
    {
        $from = $request->from ?? now()->subMonths(3)->toDateString();
        $to = $request->to ?? now()->toDateString();
        $from = Carbon::parse($from)->startOfDay();
        $to = Carbon::parse($to)->endOfDay();

        $activeLoans = Loan::whereIn('status', ['Disbursed', 'Active'])
            ->with('product', 'client')
            ->get();

        $totalLoanCount = $activeLoans->count();
        $totalPrincipal = $activeLoans->sum(fn ($l) => $l->approved_amount);
        $totalOutstanding = $activeLoans->sum(fn ($l) => $l->outstandingBalance);
        $totalPaid = $activeLoans->sum(fn ($l) => $l->totalPaid);

        $byProduct = $activeLoans->groupBy(fn ($l) => $l->product?->name ?? 'N/A')
            ->map(fn ($items, $name) => [
                'name' => $name,
                'count' => $items->count(),
                'principal' => $items->sum(fn ($l) => $l->approved_amount),
                'outstanding' => $items->sum(fn ($l) => $l->outstandingBalance),
                'paid' => $items->sum(fn ($l) => $l->totalPaid),
            ])->sortByDesc('outstanding')->values();

        $byOfficer = $activeLoans->groupBy(fn ($l) => $l->loanOfficer?->name ?? 'N/A')
            ->map(fn ($items, $name) => [
                'name' => $name,
                'count' => $items->count(),
                'principal' => $items->sum(fn ($l) => $l->approved_amount),
                'outstanding' => $items->sum(fn ($l) => $l->outstandingBalance),
            ])->sortByDesc('outstanding')->values();

        $recentLoans = Loan::with(['client', 'product'])
            ->whereIn('status', ['Disbursed', 'Active', 'Paid', 'Written_Off'])
            ->whereDate('disbursement_date', '>=', $from)
            ->whereDate('disbursement_date', '<=', $to)
            ->orderByDesc('disbursement_date')
            ->take(50)
            ->get();

        return view('reports.portfolio', compact(
            'totalLoanCount', 'totalPrincipal', 'totalOutstanding', 'totalPaid',
            'byProduct', 'byOfficer', 'recentLoans', 'from', 'to'
        ));
    }

    public function par(Request $request)
    {
        $allActiveLoans = Loan::whereIn('status', ['Disbursed', 'Active'])->get();

        $bucketConfig = [
            'Current' => ['from' => 0, 'to' => 0],
            '1-30' => ['from' => 1, 'to' => 30],
            '31-60' => ['from' => 31, 'to' => 60],
            '61-90' => ['from' => 61, 'to' => 90],
            '90+' => ['from' => 91, 'to' => PHP_INT_MAX],
        ];

        $buckets = collect();
        $totalOutstanding = $allActiveLoans->sum(fn ($l) => $l->outstandingBalance);

        foreach ($bucketConfig as $label => $range) {
            $loans = $allActiveLoans->filter(function ($l) use ($label, $range) {
                $days = $l->daysOverdue();

                return in_array($label, ['Current'])
                    ? $days === 0
                    : $days >= $range['from'] && $days <= $range['to'];
            });

            $bucketAmount = $loans->sum(fn ($l) => $l->outstandingBalance);
            $buckets->push([
                'label' => $label,
                'count' => $loans->count(),
                'amount' => $bucketAmount,
                'pct' => $totalOutstanding > 0 ? round($bucketAmount / $totalOutstanding * 100, 2) : 0,
            ]);
        }

        $overdueAmount = $allActiveLoans->filter(fn ($l) => $l->daysOverdue() > 0)->sum(fn ($l) => $l->outstandingBalance);
        $atRiskCount = $buckets->where('label', '!=', 'Current')->sum('count');
        $parRatio = $totalOutstanding > 0 ? round($overdueAmount / $totalOutstanding * 100, 2) : 0;

        return view('reports.par', compact('buckets', 'parRatio', 'totalOutstanding', 'overdueAmount', 'atRiskCount'));
    }

    public function collections(Request $request)
    {
        $from = $request->from ?? now()->startOfMonth()->toDateString();
        $to = $request->to ?? now()->endOfMonth()->toDateString();
        $from = Carbon::parse($from)->startOfDay();
        $to = Carbon::parse($to)->endOfDay();

        $repayments = LoanRepayment::with(['loan.client'])
            ->whereDate('payment_date', '>=', $from)
            ->whereDate('payment_date', '<=', $to)
            ->orderByDesc('payment_date')
            ->get();

        $total = $repayments->sum('amount');
        $principal = $repayments->sum('principal');
        $interest = $repayments->sum('interest');
        $fees = $repayments->sum('fees');
        $penalties = $repayments->sum('penalty');

        $byDay = $repayments->groupBy(fn ($r) => $r->payment_date?->format('Y-m-d'))
            ->map(fn ($items, $date) => [
                'date' => $date,
                'count' => $items->count(),
                'total' => $items->sum('amount'),
                'principal' => $items->sum('principal'),
                'interest' => $items->sum('interest'),
                'other' => $items->sum('fees') + $items->sum('penalty'),
            ])->sortByDesc('date')->values();

        $byMethod = $repayments->groupBy('payment_method')
            ->map(fn ($items, $method) => [
                'method' => $method,
                'count' => $items->count(),
                'total' => $items->sum('amount'),
            ])->sortByDesc('total')->values();

        return view('reports.collections', compact(
            'total', 'principal', 'interest', 'fees', 'penalties',
            'byDay', 'byMethod', 'repayments', 'from', 'to'
        ));
    }

    public function operations(Request $request)
    {
        $clients = Client::count();
        $activeClients = Client::where('is_active', true)->count();

        $totalLoans = Loan::count();
        $pendingLoans = Loan::where('status', 'Pending')->count();
        $disbursedLoans = Loan::where('status', 'Disbursed')->count();
        $activeLoans = Loan::whereIn('status', ['Disbursed', 'Active'])->count();
        $paidLoans = Loan::where('status', 'Paid')->count();
        $overdueLoans = Loan::whereIn('status', ['Disbursed', 'Active'])
            ->whereHas('schedules', fn ($q) => $q->where('status', '!=', 'Paid')
                ->where('due_date', '<', now()->toDateString()))
            ->count();

        $savingsAccounts = SavingsAccount::where('status', 'Active')->count();
        $totalSavings = SavingsAccount::sum('balance');

        $thisMonthDisbursed = Loan::whereDate('disbursement_date', '>=', now()->startOfMonth())
            ->sum('disbursed_amount');

        $thisMonthCollected = LoanRepayment::whereDate('payment_date', '>=', now()->startOfMonth())
            ->whereDate('payment_date', '<=', today())
            ->sum('amount');

        $dueThisMonth = RepaymentSchedule::whereHas('loan', fn ($q) => $q->whereIn('status', ['Disbursed', 'Active', 'Paid']))
            ->whereDate('due_date', '>=', now()->startOfMonth())
            ->whereDate('due_date', '<=', today())
            ->get(['total', 'paid_total']);
        $thisMonthDue = $dueThisMonth->sum('total');
        $thisMonthPaid = $dueThisMonth->sum('paid_total');

        return view('reports.operations', compact(
            'clients', 'activeClients',
            'totalLoans', 'pendingLoans', 'disbursedLoans', 'activeLoans', 'paidLoans', 'overdueLoans',
            'savingsAccounts', 'totalSavings', 'thisMonthDisbursed', 'thisMonthCollected', 'thisMonthDue', 'thisMonthPaid'
        ));
    }

    public function parAging()
    {
        $activeLoans = Loan::whereIn('status', ['Disbursed', 'Active'])->with('schedules')->get();

        $totalOutstanding = round($activeLoans->sum(fn ($l) => $l->outstandingBalance));
        $labels = ['Current', '1-30 Days', '31-60 Days', '61-90 Days', '91-180 Days', '180+ Days'];

        $buckets = collect($labels)->map(fn ($label) => ['label' => $label, 'count' => 0, 'amount' => 0.0])->keyBy('label');

        foreach ($activeLoans as $loan) {
            $days = $loan->daysOverdue();
            $label = match (true) {
                $days <= 0 => 'Current',
                $days <= 30 => '1-30 Days',
                $days <= 60 => '31-60 Days',
                $days <= 90 => '61-90 Days',
                $days <= 180 => '91-180 Days',
                default => '180+ Days',
            };
            $b = $buckets->get($label);
            $b['count']++;
            $b['amount'] += $loan->outstandingBalance;
            $buckets->put($label, $b);
        }

        $parOutstanding = $totalOutstanding - $buckets->get('Current')['amount'];
        $parRatio = $totalOutstanding > 0 ? ($parOutstanding / $totalOutstanding) * 100 : 0;

        $buckets = $buckets->map(fn ($b) => [
            'label' => $b['label'],
            'count' => $b['count'],
            'amount' => round($b['amount']),
            'pct' => $totalOutstanding > 0 ? round($b['amount'] / $totalOutstanding * 100, 2) : 0,
        ]);

        return view('reports.par_aging', compact('buckets', 'parOutstanding', 'parRatio', 'totalOutstanding', 'activeLoans'));
    }

    public function portfolioTrend()
    {
        $start = now()->subMonths(11)->startOfMonth();
        $months = [];

        for ($i = 0; $i < 12; $i++) {
            $month = $start->copy()->addMonths($i);
            $key = $month->format('Y-m');

            $loans = Loan::whereYear('disbursement_date', $month->year)
                ->whereMonth('disbursement_date', $month->month)
                ->get();

            $months[$key] = [
                'label' => $month->format('M Y'),
                'new_loans' => $loans->count(),
                'disbursed' => round($loans->sum('disbursed_amount')),
                'collections' => round((float) LoanRepayment::whereYear('payment_date', $month->year)
                    ->whereMonth('payment_date', $month->month)
                    ->whereDate('payment_date', '<=', today())
                    ->sum('amount')),
                'active_portfolio' => round($loans->whereIn('status', ['Disbursed', 'Active'])->sum('disbursed_amount')),
                'par_amount' => round($loans->sum(fn ($l) => (float) $l->schedules()
                    ->whereIn('status', ['Pending', 'Partially_Paid'])
                    ->where('due_date', '<', now()->toDateString())
                    ->sum('balance'))),
            ];
        }

        return view('reports.portfolio_trend', compact('months'));
    }

    public function loanProductPerformance()
    {
        $rows = [];
        $today = now()->startOfDay();

        foreach (LoanProduct::orderBy('name')->get() as $product) {
            $loans = $product->loans()
                ->with('schedules')
                ->whereIn('status', ['Disbursed', 'Active', 'Paid'])
                ->get();

            if ($loans->isEmpty()) {
                continue;
            }

            $repaid = round($loans->sum(fn ($l) => $l->schedules->sum('paid_principal')));
            $outstanding = round($loans->sum(fn ($l) => $l->schedules->sum(fn ($s) => $s->principal - $s->paid_principal)));
            $disbursed = round($loans->sum('disbursed_amount'));

            // Portfolio at risk is the whole unpaid principal of every loan with a late installment.
            $parLoans = $loans->filter(fn ($l) => $l->schedules->contains(
                fn ($s) => $s->balance > 0 && $s->due_date?->lt($today)
            ));
            $parAmount = round($parLoans->sum(fn ($l) => $l->schedules->sum(fn ($s) => $s->principal - $s->paid_principal)));

            $rows[] = [
                'product' => $product->name,
                'total_loans' => $loans->count(),
                'disbursed' => $disbursed,
                'repaid' => $repaid,
                'outstanding' => $outstanding,
                'par_loans' => $parLoans->count(),
                'par_amount' => $parAmount,
                'par_pct' => $outstanding > 0 ? round($parAmount / $outstanding * 100, 2) : 0,
            ];
        }

        usort($rows, fn ($a, $b) => $b['total_loans'] <=> $a['total_loans']);

        return view('reports.loan_product_performance', compact('rows'));
    }

    /**
     * What clients did after finishing a loan. A client left when they took no loan after it
     * and hold no savings today; nobody leaves while a loan is still running.
     */
    public function clientSurvival(): View
    {
        $start = now()->startOfMonth()->subMonths(11);
        $newClients = Client::where('created_at', '>=', $start)->get(['id', 'created_at'])->countBy(fn (Client $client) => $client->created_at->format('Y-m'));
        $loans = Loan::whereNotNull('client_id')->whereNotIn('status', ['Rejected'])->withMax('repayments', 'payment_date')
            ->get(['id', 'client_id', 'status', 'application_date', 'disbursement_date', 'created_at']);
        $savers = SavingsAccount::where('status', 'Active')->where('balance', '>', 0)->pluck('client_id')->flip();
        $byClient = $loans->groupBy('client_id');

        // The last finished loan of a client within a month stands for that client.
        $finished = $loans->where('status', 'Paid')->whereNotNull('repayments_max_payment_date')
            ->map(fn (Loan $loan): array => ['client' => $loan->client_id, 'loan' => $loan->id, 'on' => Carbon::parse($loan->repayments_max_payment_date)])
            ->filter(fn (array $row) => $row['on']->gte($start))->sortByDesc('on')
            ->unique(fn (array $row) => $row['client'].$row['on']->format('Y-m'))
            ->map(fn (array $row): array => [...$row, 'stayed' => $savers->has($row['client']) || $byClient[$row['client']]->contains(
                fn (Loan $other) => $other->id !== $row['loan'] && ($other->status !== 'Paid' || $other->disbursement_date?->gte($row['on']))
            )])->groupBy(fn (array $row) => $row['on']->format('Y-m'));

        $months = collect(range(0, 11))->map(function (int $ago) use ($start, $newClients, $loans, $finished): array {
            $month = $start->copy()->addMonths($ago);
            $key = $month->format('Y-m');
            $done = $finished->get($key, collect());
            $left = $done->where('stayed', false)->count();

            return [
                'label' => $month->format('M Y'),
                'new' => $newClients->get($key, 0),
                'borrowed' => $loans->filter(fn (Loan $loan) => $loan->disbursement_date?->format('Y-m') === $key)->unique('client_id')->count(),
                'finished' => $done->count(),
                'left' => $left,
                'rate' => $done->isNotEmpty() ? round($left / $done->count() * 100, 1) : null,
            ];
        });

        return view('reports.client_survival', ['months' => $months]);
    }
}

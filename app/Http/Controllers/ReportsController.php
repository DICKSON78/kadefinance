<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\RepaymentSchedule;
use App\Models\SavingsAccount;
use App\Services\ListCards;
use App\Services\LoanBook;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class ReportsController extends Controller
{
    public function portfolio(Request $request)
    {
        $from = $request->from ?? now()->subMonths(3)->toDateString();
        $to = $request->to ?? now()->toDateString();
        $from = Carbon::parse($from)->startOfDay();
        $to = Carbon::parse($to)->endOfDay();

        $book = app(LoanBook::class)->at(today(), ['product:id,name', 'loanOfficer:id,name']);
        $owed = $book->pluck('principal', 'loan.id');
        $activeLoans = $book->pluck('loan');
        $paid = LoanRepayment::whereIn('loan_id', $activeLoans->pluck('id'))->toBase()->groupBy('loan_id')->selectRaw('loan_id, SUM(amount) as paid')->pluck('paid', 'loan_id');

        $totalLoanCount = $activeLoans->count();
        $totalPrincipal = $activeLoans->sum(fn ($l) => $l->disbursed_amount ?? $l->approved_amount);
        $totalOutstanding = $activeLoans->sum(fn ($l) => $owed[$l->id]);
        $totalPaid = $activeLoans->sum(fn ($l) => $paid[$l->id] ?? 0);

        $byProduct = $activeLoans->groupBy(fn ($l) => $l->product?->name ?? 'N/A')
            ->map(fn ($items, $name) => [
                'name' => $name,
                'count' => $items->count(),
                'principal' => $items->sum(fn ($l) => $l->disbursed_amount ?? $l->approved_amount),
                'outstanding' => $items->sum(fn ($l) => $owed[$l->id]),
                'paid' => $items->sum(fn ($l) => $paid[$l->id] ?? 0),
            ])->sortByDesc('outstanding')->values();

        $byOfficer = $activeLoans->groupBy(fn ($l) => $l->loanOfficer?->name ?? 'N/A')
            ->map(fn ($items, $name) => [
                'officer' => $items->first()->loanOfficer,
                'name' => $name,
                'count' => $items->count(),
                'principal' => $items->sum(fn ($l) => $l->disbursed_amount ?? $l->approved_amount),
                'outstanding' => $items->sum(fn ($l) => $owed[$l->id]),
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

    public function par(Request $request): View
    {
        $asOf = $this->asOf($request);
        $book = app(LoanBook::class)->at($asOf);
        $buckets = $this->ageing($book, ['Current' => 0, '1-30' => 30, '31-60' => 60, '61-90' => 90, '90+' => PHP_INT_MAX]);
        $totalOutstanding = $book->sum('principal');
        $overdueAmount = $book->where('days', '>', 0)->sum('principal');

        return view('reports.par', [
            'asOf' => $asOf, 'buckets' => $buckets, 'totalOutstanding' => $totalOutstanding, 'overdueAmount' => $overdueAmount,
            'atRiskCount' => $book->where('days', '>', 0)->count(),
            'parRatio' => $totalOutstanding > 0 ? round($overdueAmount / $totalOutstanding * 100, 2) : 0,
        ]);
    }

    /** The date a report looks back to; today when it is left out. */
    private function asOf(Request $request): Carbon
    {
        $request->validate(['as_of' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today']]);

        return $request->filled('as_of') ? Carbon::parse($request->as_of) : today();
    }

    /**
     * Loans by how late they are. The whole principal of a loan is at risk once one installment is late.
     *
     * @param  Collection<int, array{loan: Loan, principal: float, days: int}>  $book
     * @param  array<string, int>  $limits  Label => the most days late it holds, in order.
     * @return Collection<string, array{label: string, count: int, amount: float, pct: float}>
     */
    private function ageing(Collection $book, array $limits): Collection
    {
        $total = $book->sum('principal');
        $groups = $book->groupBy(fn (array $row) => collect($limits)->search(fn (int $most) => $row['days'] <= $most));

        return collect($limits)->map(function (int $most, string $label) use ($groups, $total): array {
            $amount = (float) ($groups[$label] ?? collect())->sum('principal');

            return ['label' => $label, 'count' => ($groups[$label] ?? collect())->count(), 'amount' => round($amount), 'pct' => $total > 0 ? round($amount / $total * 100, 2) : 0.0];
        });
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

    public function parAging(Request $request): View
    {
        $asOf = $this->asOf($request);
        $activeLoans = app(LoanBook::class)->at($asOf);
        $totalOutstanding = $activeLoans->sum('principal');
        $parOutstanding = $activeLoans->where('days', '>', 0)->sum('principal');

        return view('reports.par_aging', [
            'asOf' => $asOf, 'activeLoans' => $activeLoans, 'totalOutstanding' => $totalOutstanding, 'parOutstanding' => $parOutstanding,
            'parRatio' => $totalOutstanding > 0 ? $parOutstanding / $totalOutstanding * 100 : 0,
            'buckets' => $this->ageing($activeLoans, ['Current' => 0, '1-30 Days' => 30, '31-60 Days' => 60, '61-90 Days' => 90, '91-180 Days' => 180, '180+ Days' => PHP_INT_MAX]),
        ]);
    }

    /** The portfolio and its risk as they stood at the end of each of the last twelve months. */
    public function portfolioTrend(): View
    {
        $start = CarbonImmutable::today()->startOfMonth()->subMonths(11);
        $ends = collect(range(0, 11))->mapWithKeys(fn (int $i): array => [
            $start->addMonths($i)->format('Y-m') => $start->addMonths($i)->endOfMonth()->startOfDay()->min(CarbonImmutable::today()),
        ]);
        $standing = app(LoanBook::class)->totals($ends->all());

        $lent = Loan::whereIn('status', ['Disbursed', 'Active', 'Paid', 'Written_Off'])->whereDate('disbursement_date', '>=', $start)
            ->get(['id', 'disbursement_date', 'disbursed_amount'])->groupBy(fn (Loan $loan) => $loan->disbursement_date->format('Y-m'));
        $collected = LoanRepayment::whereDate('payment_date', '>=', $start)->whereDate('payment_date', '<=', today())
            ->get(['id', 'payment_date', 'amount'])->groupBy(fn (LoanRepayment $payment) => $payment->payment_date->format('Y-m'));

        $months = $ends->map(function (CarbonImmutable $end, string $key) use ($standing, $lent, $collected): array {
            ['portfolio' => $portfolio, 'par1' => $par1, 'par30' => $par30, 'loans' => $loans] = $standing[$key];

            return [
                'label' => $end->format('M Y'),
                'new_loans' => ($lent[$key] ?? collect())->count(),
                'disbursed' => round(($lent[$key] ?? collect())->sum('disbursed_amount')),
                'collections' => round(($collected[$key] ?? collect())->sum('amount')),
                'loans' => $loans,
                'portfolio' => round($portfolio),
                'par1' => $portfolio > 0 ? round($par1 / $portfolio * 100, 1) : 0.0,
                'par30' => $portfolio > 0 ? round($par30 / $portfolio * 100, 1) : 0.0,
            ];
        });

        return view('reports.portfolio_trend', ['months' => $months]);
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

        return view('reports.loan_product_performance', compact('rows') + ['cards' => app(ListCards::class)->loanProducts(collect($rows))]);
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

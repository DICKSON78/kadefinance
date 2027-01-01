<?php

namespace App\Http\Controllers\Accounting;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Services\PdfPaper;
use App\Services\Statements;
use App\Support\Money;
use App\Support\ReportPeriod;
use App\Support\Sheet;
use App\Support\Tenant;
use App\Support\Xlsx;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

/** The financial statements, on the screen, as a PDF and as an Excel file. */
class StatementController extends Controller
{
    private const PAGES = [
        'trial_balance' => ['Trial Balance', 'What was posted to each account'],
        'income_statement' => ['Profit and Loss', 'What was earned and spent'],
        'balance_sheet' => ['Balance Sheet', 'What the institution owns and owes'],
        'cash_flow' => ['Cash Flow', 'Money in and out of cash, bank and mobile money'],
        'equity' => ['Changes in Equity', 'How what belongs to the owners changed'],
    ];

    public function __construct(private readonly Statements $statements) {}

    public function trialBalance(Request $request): View|Response
    {
        $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);
        [$from, $to, $branch] = [$request->input('from'), $request->input('to'), $this->branch($request)];
        $facts = $this->statements->trialBalance($from, $to, $branch);
        $gap = round($facts['totalDebit'] - $facts['totalCredit'], 2);

        return $this->answer($request, 'trial_balance', $facts + ['from' => $from, 'to' => $to, 'branch' => $branch], [
            ['ph-list-numbers', 'Accounts used', number_format($facts['accounts']->count()), 'With a balance or entries'],
            ['ph-arrow-line-left', 'Total debits', Money::short($facts['totalDebit']), 'Posted in this time'],
            ['ph-arrow-line-right', 'Total credits', Money::short($facts['totalCredit']), 'Posted in this time'],
            $this->agrees($gap, 'The books balance', 'The books do not balance'),
        ]);
    }

    public function incomeStatement(Request $request): View|Response
    {
        [$period, $before, $branch] = [$period = ReportPeriod::fromRequest($request, 'year'), $this->before($request, $period), $this->branch($request)];
        $facts = $this->statements->income($period, $before, $branch, $this->isInsurer());

        return $this->answer($request, 'income_statement', $facts + compact('period', 'before', 'branch'), [
            ['ph-trend-up', 'Income', Money::short($facts['totalIncome']), 'Earned in this time'],
            ['ph-trend-down', 'Costs', Money::short($facts['totalExpenses']), Money::share($facts['totalExpenses'], $facts['totalIncome'], 'of income')],
            ['ph-briefcase', $facts['operating'] < 0 ? 'Operating loss' : 'Operating profit', Money::short(abs($facts['operating'])), 'From the everyday business'],
            ['ph-coins', $facts['profit'] < 0 ? 'Loss' : 'Profit', Money::short(abs($facts['profit'])), 'After everything'],
        ]);
    }

    public function balanceSheet(Request $request): View|Response
    {
        $request->validate(['to' => ['nullable', 'date_format:Y-m-d']]);
        $date = $request->filled('to') ? CarbonImmutable::parse($request->to) : CarbonImmutable::today();
        $branch = $this->branch($request);
        $facts = $this->statements->balance($date, $branch);
        $now = $facts['now'];

        return $this->answer($request, 'balance_sheet', $facts + ['date' => $date, 'branch' => $branch, 'totalAssets' => $now['Asset'], 'totalLiabilities' => $now['Liability'], 'totalEquity' => $now['Equity']], [
            ['ph-buildings', 'Assets', Money::short($now['Asset']), 'What it owns'],
            ['ph-receipt', 'Liabilities', Money::short($now['Liability']), 'What it owes'],
            ['ph-scales', 'Equity', Money::short($now['Equity']), 'What belongs to the owners'],
            $this->agrees(round($now['Asset'] - $now['Liability'] - $now['Equity'], 2), 'The sheet balances', 'The sheet does not balance'),
        ]);
    }

    /** Cash in and out, grouped by what the money was for. */
    public function cashFlow(Request $request): View|Response
    {
        [$period, $before, $branch] = [$period = ReportPeriod::fromRequest($request, 'year'), $this->before($request, $period), $this->branch($request)];
        $facts = $this->statements->cashFlow($period, $before, $branch, $this->isInsurer());
        $lines = $facts['sections']->flatten();

        return $this->answer($request, 'cash_flow', $facts + compact('period', 'before', 'branch'), [
            ['ph-flag', 'At the start', Money::short($facts['opening']), 'Cash, bank and mobile'],
            ['ph-arrow-down-left', 'Money in', Money::short($lines->sum('money_in')), 'Received in this time'],
            ['ph-arrow-up-right', 'Money out', Money::short($lines->sum('money_out')), 'Paid in this time'],
            ['ph-wallet', 'At the end', Money::short($facts['closing']), ($facts['net'] < 0 ? 'Down ' : 'Up ').Money::short(abs($facts['net']))],
        ]);
    }

    public function equity(Request $request): View|Response
    {
        [$period, $before] = [$period = ReportPeriod::fromRequest($request, 'year'), $this->before($request, $period)];
        $facts = $this->statements->equity($period, $before);

        return $this->answer($request, 'equity', $facts + compact('period', 'before'), [
            ['ph-flag', 'At the start', Money::short($facts['opening']), 'Belonged to the owners'],
            ['ph-coins', $facts['profit'] < 0 ? 'Loss' : 'Profit', Money::short(abs($facts['profit'])), 'Of this time'],
            ['ph-arrows-left-right', 'Other changes', Money::short($facts['others']), 'Capital, shares and dividends'],
            ['ph-scales', 'At the end', Money::short($facts['closing']), 'Belongs to the owners'],
        ], orientation: 'landscape');
    }

    /**
     * @param  array<string, mixed>  $facts
     * @param  list<array{string, string, string, string}>  $cards
     */
    private function answer(Request $request, string $page, array $facts, array $cards, string $orientation = 'portrait'): View|Response
    {
        /** @var Sheet $sheet */
        $sheet = $facts['sheet'];
        $institution = Tenant::institution();

        return match ($request->query('as')) {
            'pdf' => PdfPaper::show('accounting.statement_pdf', ['sheet' => $sheet, 'institution' => $institution, 'orientation' => $orientation = count($sheet->columns) > 4 ? 'landscape' : $orientation], $sheet->fileName().'.pdf', $orientation),
            'xlsx' => Xlsx::statement($sheet, $institution?->name),
            default => view('accounting.statement', $facts + [
                'heading' => self::PAGES[$page][0], 'about' => self::PAGES[$page][1], 'route' => 'accounting.'.$page, 'cards' => $cards,
                'period' => null, 'branch' => null, 'hasBranches' => $page !== 'equity', 'branches' => Branch::orderBy('name')->get(['id', 'name']), 'compare' => $request->query('compare'),
                'ledger' => array_filter(['branch' => ($facts['branch'] ?? null)?->id] + (isset($facts['period']) ? $facts['period']->query() : ['from' => $facts['from'] ?? null, 'to' => $facts['to'] ?? ($facts['date'] ?? null)?->toDateString()])),
            ]),
        };
    }

    /** @return array{string, string, string, string} */
    private function agrees(float $gap, string $good, string $bad): array
    {
        return [$gap == 0 ? 'ph-check-circle' : 'ph-warning', 'Difference', $gap == 0 ? 'None' : number_format(abs($gap), 2), $gap == 0 ? $good : $bad];
    }

    /** A year is held against the same days of the year before it, other times against the time just before. */
    private function before(Request $request, ReportPeriod $period): ReportPeriod
    {
        $isYear = $period->start->isSameDay($period->start->startOfYear());
        $compare = $request->validate(['compare' => ['nullable', 'in:year,before']])['compare'] ?? ($isYear ? 'year' : 'before');

        return $compare === 'year' ? new ReportPeriod($period->start->subYearNoOverflow(), $period->end->isLastOfMonth() ? $period->end->subYearNoOverflow()->endOfMonth()->startOfDay() : $period->end->subYearNoOverflow()) : $period->previous();
    }

    private function branch(Request $request): ?Branch
    {
        return $request->filled('branch') ? Branch::findOrFail($request->integer('branch')) : null;
    }

    private function isInsurer(): bool
    {
        return Tenant::institution()?->isInsurer() ?? false;
    }
}

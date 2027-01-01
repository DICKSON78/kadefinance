<?php

namespace App\Services;

use App\Models\Branch;
use App\Models\Coa;
use App\Models\JournalEntryLine;
use App\Support\ReportPeriod;
use App\Support\Sheet;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The statements an auditor and the Bank of Tanzania ask for: trial balance, profit and loss, balance sheet,
 * cash flow and changes in equity (GN 679 of 2019, reg. 26). Each is worked out from the posted journals.
 */
class Statements
{
    /** Parts of the profit and loss since IFRS 18, in their order. */
    public const SECTIONS = ['Operating', 'Investing', 'Financing', 'Tax'];

    public function __construct(private readonly MoneyAccounts $money) {}

    /** @return array{sheet: Sheet, accounts: Collection<int, Coa>, totalDebit: float, totalCredit: float} */
    public function trialBalance(?string $from, ?string $to, ?Branch $branch): array
    {
        $before = $from ? $this->movements(null, CarbonImmutable::parse($from)->subDay()->toDateString(), $branch?->id)->get()->keyBy('id') : collect();
        $accounts = $this->movements($from, $to, $branch?->id)->orderBy('code')->get()
            ->each(function (Coa $account) use ($before): void {
                $account->opening = round((float) $before->get($account->id)?->debits - (float) $before->get($account->id)?->credits, 2);
                $account->closing = round($account->opening + $account->debits - $account->credits, 2);
            })
            ->filter(fn (Coa $account) => $account->opening != 0 || $account->debits > 0 || $account->credits > 0)->values();

        $day = fn (string $date): string => CarbonImmutable::parse($date)->format('d M Y');
        $until = $to ?? today()->toDateString();
        $debit = fn (float $amount): float => max(0.0, $amount);
        $credit = fn (float $amount): float => max(0.0, -$amount);
        $sheet = new Sheet('Trial Balance', $from ? $day($from).' to '.$day($until) : 'As at '.$day($until), [...($from ? ['Opening debit', 'Opening credit'] : []), 'Debit', 'Credit', 'Closing debit', 'Closing credit'], ['Branch' => $branch?->name], hasCodes: true);
        $row = fn (Collection $of): array => [
            ...($from ? [$of->sum(fn ($one) => $debit($one->opening)), $of->sum(fn ($one) => $credit($one->opening))] : []),
            (float) $of->sum('debits'), (float) $of->sum('credits'), $of->sum(fn ($one) => $debit($one->closing)), $of->sum(fn ($one) => $credit($one->closing)),
        ];
        $accounts->each(fn (Coa $account) => $sheet->line($account->name, $row(collect([$account])), $account->id, $account->code));
        $sheet->grand('Total', $row($accounts));

        return ['sheet' => $sheet, 'accounts' => $accounts, 'totalDebit' => (float) $accounts->sum('debits'), 'totalCredit' => (float) $accounts->sum('credits')];
    }

    /** @return array{sheet: Sheet, totalIncome: float, totalExpenses: float, operating: float, profit: float} */
    public function income(ReportPeriod $period, ReportPeriod $before, ?Branch $branch, bool $isInsurer): array
    {
        $columns = [$this->results($period->query()['from'], $period->query()['to'], $branch?->id), $this->results($before->query()['from'], $before->query()['to'], $branch?->id)];
        $all = $columns[0]->union($columns[1])->sortBy('code')->groupBy(fn (Coa $account) => $this->section($account, $isInsurer));
        $of = fn (Coa $account): array => array_map(fn (Collection $results) => (float) ($results->get($account->id)?->balance ?? 0), $columns);
        $sum = fn (Collection $accounts): array => array_map(fn (Collection $results) => (float) $accounts->sum(fn (Coa $account) => ($account->type === 'Income' ? 1 : -1) * ($results->get($account->id)?->balance ?? 0)), $columns);
        $plus = fn (array $one, array $two): array => array_map(fn ($a, $b) => $a + $b, $one, $two);

        $sheet = new Sheet('Statement of Profit or Loss', $period->label(), [$period->label(), $before->label()], ['Branch' => $branch?->name],
            ($isInsurer ? 'Premium counts as income over the days of cover once the month is closed.' : (InterestEarned::isOn(Tenant::require()) ? 'Interest counts as income as it is earned.' : 'Interest counts as income when it is paid.'))
            .' Set out as IFRS 18 asks from 1 January 2027.');
        $operating = $all->get('Operating', collect());
        foreach (['Income' => 'Income from operations', 'Expense' => 'Costs of operations'] as $type => $heading) {
            $sheet->section($heading);
            $lines = $operating->where('type', $type);
            $lines->each(fn (Coa $account) => $sheet->line($account->name, $of($account), $account->id));
            $sheet->total('Total '.lcfirst($heading), array_map(fn (float $amount) => $type === 'Income' ? $amount : -$amount, $sum($lines)));
        }
        $running = $sum($operating);
        $sheet->grand($running[0] < 0 ? 'Operating loss' : 'Operating profit', $running);
        $operatingResult = $running[0];

        $names = ['Investing' => ['From investments', 'Before financing and income tax'], 'Financing' => ['Cost of money borrowed', 'Before income tax'], 'Tax' => ['Income tax', null]];
        foreach ($names as $section => [$heading, $subtotal]) {
            $lines = $all->get($section, collect());
            if ($lines->isEmpty()) {
                continue;
            }
            $sheet->section($heading);
            $lines->each(fn (Coa $account) => $sheet->line($account->name, array_map(fn (float $amount) => $account->type === 'Income' ? $amount : -$amount, $of($account)), $account->id));
            $running = $plus($running, $sum($lines));
            // The last subtotal would only repeat the profit itself.
            $isLast = collect(self::SECTIONS)->slice(array_search($section, self::SECTIONS, true) + 1)->every(fn (string $next) => $all->get($next, collect())->isEmpty());
            if ($subtotal && ! $isLast) {
                $sheet->total(($running[0] < 0 ? 'Loss ' : 'Profit ').lcfirst($subtotal), $running);
            }
        }
        $sheet->grand($running[0] < 0 ? 'Loss of the period' : 'Profit of the period', $running);

        return ['sheet' => $sheet, 'totalIncome' => (float) $columns[0]->where('type', 'Income')->sum('balance'), 'totalExpenses' => (float) $columns[0]->where('type', 'Expense')->sum('balance'), 'operating' => $operatingResult, 'profit' => $running[0]];
    }

    /** What an account belongs to in the profit and loss: its own choice, else what its code stands for. */
    public function section(Coa $account, bool $isInsurer): string
    {
        return $account->section ?? match (true) {
            $account->code === '6400' => 'Tax',
            // For an insurer investing the premiums is its business, and for a lender borrowing to lend is.
            in_array($account->code, ['4400', '4600'], true) => $isInsurer ? 'Operating' : 'Investing',
            $account->code === '6500' => $isInsurer ? 'Financing' : 'Operating',
            default => 'Operating',
        };
    }

    /** @return array{sheet: Sheet, now: array<string, mixed>, earlier: array<string, mixed>, yearBefore: CarbonImmutable} */
    public function balance(CarbonImmutable $date, ?Branch $branch): array
    {
        $yearBefore = $date->subYear()->endOfYear()->startOfDay();
        $now = $this->position($date, $branch?->id);
        $earlier = $this->position($yearBefore, $branch?->id);
        $accounts = $now['accounts']->union($earlier['accounts'])->sortBy('code')->groupBy('type');

        $sheet = new Sheet('Statement of Financial Position', 'As at '.$date->format('d M Y'), [$date->format('d M Y'), $yearBefore->format('d M Y')], ['Branch' => $branch?->name]);
        foreach (['Asset' => 'Assets', 'Liability' => 'Liabilities', 'Equity' => 'Equity'] as $type => $heading) {
            $sheet->section($heading);
            foreach ($accounts->get($type, []) as $account) {
                $sheet->line($account->name, [(float) ($now['accounts']->get($account->id)?->balance ?? 0), (float) ($earlier['accounts']->get($account->id)?->balance ?? 0)], $account->id);
            }
            if ($type === 'Equity') {
                $sheet->line('Profit kept from earlier years', [$now['earnings'] - $now['thisYear'], $earlier['earnings'] - $earlier['thisYear']]);
                $sheet->line('Profit of the year so far', [$now['thisYear'], $earlier['thisYear']]);
            }
            $sheet->{$type === 'Asset' ? 'grand' : 'total'}('Total '.strtolower($heading), [$now[$type], $earlier[$type]]);
        }
        $sheet->grand('Liabilities and equity', [$now['Liability'] + $now['Equity'], $earlier['Liability'] + $earlier['Equity']]);

        return compact('sheet', 'now', 'earlier', 'yearBefore');
    }

    /** @return array<string, mixed> What is owned and owed at the end of a day, each account on the side its type normally has. */
    private function position(CarbonImmutable $date, ?int $branchId): array
    {
        // The closing of a year belongs to no branch, so a branch keeps its profits as they were earned.
        $without = $branchId ? YearEnd::TYPES : [];
        $accounts = $this->movements(null, $date->toDateString(), $branchId, $without)->get()
            ->each(function (Coa $account): void {
                $net = round($account->debits - $account->credits, 2);
                $account->balance = in_array($account->type, ['Asset', 'Expense'], true) ? $net : -$net;
            })
            ->filter(fn (Coa $account) => $account->balance != 0)->keyBy('id');

        // Profit not yet closed to retained earnings belongs to equity.
        $earnings = $accounts->where('type', 'Income')->sum('balance') - $accounts->where('type', 'Expense')->sum('balance');

        // Each new year starts from zero, and the profit of years that were not closed yet is shown as kept earnings.
        $thisYear = $this->results($date->startOfYear()->toDateString(), $date->toDateString(), $branchId, withClosing: $branchId === null);
        $thisYear = $thisYear->where('type', 'Income')->sum('balance') - $thisYear->where('type', 'Expense')->sum('balance');

        return [
            'accounts' => $accounts->whereIn('type', ['Asset', 'Liability', 'Equity']),
            'earnings' => $earnings,
            'thisYear' => $thisYear,
            'Asset' => $accounts->where('type', 'Asset')->sum('balance'),
            'Liability' => $accounts->where('type', 'Liability')->sum('balance'),
            'Equity' => $accounts->where('type', 'Equity')->sum('balance') + $earnings,
        ];
    }

    /** @return array{sheet: Sheet, sections: Collection<string, Collection<int, JournalEntryLine>>, opening: float, net: float, closing: float} */
    public function cashFlow(ReportPeriod $period, ReportPeriod $before, ?Branch $branch, bool $isInsurer): array
    {
        [$sections, $opening] = $this->flows($period, $branch?->id, $isInsurer);
        [$earlier, $openingBefore] = $this->flows($before, $branch?->id, $isInsurer);
        $net = fn (Collection $lines): float => (float) $lines->sum(fn (JournalEntryLine $line) => $line->money_in - $line->money_out);
        $change = $net($sections->flatten());
        $changeBefore = $net($earlier->flatten());

        $sheet = new Sheet('Statement of Cash Flows', $period->label(), ['Money in', 'Money out', 'Net', $before->label()], ['Branch' => $branch?->name], 'Direct method. Lending and deposits are the everyday business of a lender, so they are operating cash flows (IAS 7, paragraph 15).');
        $sheet->total('Cash at the start', [null, null, $opening, $openingBefore]);
        foreach (['Operating' => 'Operating: lending, deposits and running costs', 'Investing' => 'Investing: equipment and investments', 'Financing' => 'Financing: capital, dividends and bank loans'] as $section => $heading) {
            $lines = $sections->get($section, collect());
            $old = $earlier->get($section, collect())->keyBy('coa_id');
            $sheet->section($heading);
            foreach ($lines->keyBy('coa_id')->union($old)->sortBy('coa.code') as $id => $line) {
                $is = $lines->firstWhere('coa_id', $id);
                $was = $old->get($id);
                $sheet->line($line->coa->name, [(float) $is?->money_in ?: null, (float) $is?->money_out ?: null, (float) $is?->money_in - (float) $is?->money_out, (float) $was?->money_in - (float) $was?->money_out], $id);
            }
            $sheet->total('Net '.strtolower($section).' cash', [(float) $lines->sum('money_in'), (float) $lines->sum('money_out'), $net($lines), $net($old)]);
        }
        $sheet->grand('Cash at the end', [null, null, $opening + $change, $openingBefore + $changeBefore]);

        return ['sheet' => $sheet, 'sections' => $sections, 'opening' => $opening, 'net' => $change, 'closing' => $opening + $change];
    }

    /** @return array{Collection<string, Collection<int, JournalEntryLine>>, float} */
    private function flows(ReportPeriod $period, ?int $branchId, bool $isInsurer): array
    {
        ['from' => $from, 'to' => $to] = $period->query();
        $cash = $this->money->coaIds(Tenant::currentId());
        $opening = (float) $this->movements(null, $period->start->subDay()->toDateString(), $branchId)->whereIn('id', $cash)->get()->sum(fn (Coa $account) => $account->debits - $account->credits);

        // The other side of each cash journal says what the money was for. Those lines add up to the
        // movement in cash, and money moved between two cash accounts leaves nothing to show.
        $sections = JournalEntryLine::with('coa')->whereNotIn('coa_id', $cash)
            ->whereHas('journal', fn ($journal) => $this->posted($journal, $from, $to, $branchId)->whereHas('lines', fn ($line) => $line->whereIn('coa_id', $cash)))
            ->selectRaw('coa_id, SUM(credit) as money_in, SUM(debit) as money_out')->groupBy('coa_id')->get()
            ->sortBy('coa.code')->groupBy(fn (JournalEntryLine $line) => $this->flowSection($line->coa, $isInsurer));

        return [$sections, $opening];
    }

    /** Investing is equipment and investments; financing is capital, dividends and bank loans. The rest is the everyday business. */
    private function flowSection(Coa $account, bool $isInsurer): string
    {
        $code = (string) $account->code;

        return match (true) {
            in_array($account->type, ['Income', 'Expense'], true) => ['Investing' => 'Investing', 'Financing' => 'Financing'][$this->section($account, $isInsurer)] ?? 'Operating',
            str_starts_with($code, '16'), str_starts_with($code, '17'), str_starts_with($code, '18') => 'Investing',
            str_starts_with($code, '3'), $account->type === 'Equity', str_starts_with($code, '26') && ! in_array($code, ['2650', '2670', '2680'], true) => 'Financing',
            default => 'Operating',
        };
    }

    /**
     * How what belongs to the owners changed, for this time and the one before it.
     *
     * @return array{sheet: Sheet, opening: float, profit: float, closing: float, others: float}
     */
    public function equity(ReportPeriod $period, ReportPeriod $before): array
    {
        $accounts = Coa::where('type', 'Equity')->orderBy('code')->get(['id', 'code', 'name']);
        $parts = array_map(fn (ReportPeriod $one) => $this->equityOf($one, $accounts), [$before, $period]);
        $used = $accounts->filter(fn (Coa $account) => collect($parts)->contains(fn (array $rows) => collect($rows)->contains(fn (array $row) => round($row[$account->id] ?? 0, 2) != 0)))->values();

        $sheet = new Sheet('Statement of Changes in Equity', $period->label(), [...$used->pluck('name')->all(), 'Profit not closed yet', 'Total']);
        $values = fn (array $row): array => [...$used->map(fn (Coa $account) => $row[$account->id] ?? 0.0)->all(), $row['open'] ?? 0.0, array_sum($row)];
        foreach ([[$before, $parts[0]], [$period, $parts[1]]] as [$one, $rows]) {
            $sheet->section($one->label());
            foreach ($rows as $label => $row) {
                $isEdge = in_array($label, ['At the start', 'At the end'], true);
                if ($isEdge || $label === 'Profit or loss of the period' || collect($row)->contains(fn ($amount) => round($amount, 2) != 0)) {
                    $sheet->{$isEdge ? 'total' : 'line'}($label, $values($row));
                }
            }
        }
        [$first, $last] = [$parts[1]['At the start'], $parts[1]['At the end']];
        $profit = array_sum($parts[1]['Profit or loss of the period']);

        return ['sheet' => $sheet, 'opening' => array_sum($first), 'profit' => $profit, 'closing' => array_sum($last), 'others' => round(array_sum($last) - array_sum($first) - $profit, 2)];
    }

    /**
     * @param  Collection<int, Coa>  $accounts
     * @return array<string, array<int|string, float>> Label => account (or `open` for profit not closed) => amount.
     */
    private function equityOf(ReportPeriod $period, Collection $accounts): array
    {
        $ids = $accounts->modelKeys();
        $day = $period->start->subDay()->toDateString();
        $opening = $this->movements(null, $day)->whereIn('type', ['Equity', 'Income', 'Expense'])->get();
        $isResult = fn (Coa $account): bool => in_array($account->type, ['Income', 'Expense'], true);
        $credit = fn (Coa $account): float => (float) $account->credits - (float) $account->debits;
        $rows = ['At the start' => $opening->reject($isResult)->mapWithKeys(fn (Coa $account) => [$account->id => $credit($account)])->all() + ['open' => (float) $opening->filter($isResult)->sum($credit)]];

        ['from' => $from, 'to' => $to] = $period->query();
        $results = $this->results($from, $to);
        $rows['Profit or loss of the period'] = ['open' => (float) $results->sum(fn (Coa $account) => ($account->type === 'Income' ? 1 : -1) * $account->balance)];

        $names = ['Profit moved to kept earnings and reserves' => [], 'Capital, shares and grants' => [], 'Dividends' => [], 'Balances brought over' => [], 'Other changes' => []];
        $moved = JournalEntryLine::query()->whereHas('coa')->toBase()->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_id')
            ->whereIn('journal_entry_lines.coa_id', $ids)->where('journal_entries.status', 'Posted')->whereDate('journal_entries.entry_date', '>=', $from)->whereDate('journal_entries.entry_date', '<=', $to)
            ->groupBy('journal_entry_lines.coa_id', 'journal_entries.reference_type')->selectRaw('journal_entry_lines.coa_id, journal_entries.reference_type as kind, SUM(credit - debit) as amount')->get();
        foreach ($moved as $row) {
            $kind = (string) $row->kind;
            $label = match (true) {
                in_array($kind, YearEnd::TYPES, true) => 'Profit moved to kept earnings and reserves',
                str_starts_with($kind, 'share_movement'), str_starts_with($kind, 'money_move'), $kind === 'loan_fund' => 'Capital, shares and grants',
                str_starts_with($kind, 'dividend') => 'Dividends',
                str_starts_with($kind, 'opening_') => 'Balances brought over',
                default => 'Other changes',
            };
            $names[$label][$row->coa_id] = ($names[$label][$row->coa_id] ?? 0) + (float) $row->amount;
        }
        // What went to kept earnings left the profit that was still open.
        $names['Profit moved to kept earnings and reserves']['open'] = -array_sum($names['Profit moved to kept earnings and reserves']);
        $rows += $names;

        $rows['At the end'] = collect([...$ids, 'open'])->mapWithKeys(fn ($key) => [$key => round(collect($rows)->sum(fn (array $row) => $row[$key] ?? 0), 2)])->all();

        return $rows;
    }

    /** @return Collection<int, Coa> Income and expense accounts by id, each with its result for the dates. */
    public function results(string $from, string $to, ?int $branchId = null, bool $withClosing = false): Collection
    {
        // Net of both sides, so a reversed payment also takes its income back.
        return $this->movements($from, $to, $branchId, $withClosing ? [] : YearEnd::TYPES)->whereIn('type', ['Income', 'Expense'])->get()
            ->each(function (Coa $account): void {
                $net = round($account->credits - $account->debits, 2);
                $account->balance = $account->type === 'Income' ? $net : -$net;
            })
            ->filter(fn (Coa $account) => $account->balance != 0)->keyBy('id');
    }

    /**
     * Accounts with what was posted to each side between the dates, as `debits` and `credits`.
     *
     * @param  list<string>  $without  Kinds of journals to leave out.
     */
    public function movements(?string $from, ?string $to, ?int $branchId = null, array $without = []): Builder
    {
        $lines = fn ($query) => $query->whereHas('journal', fn ($journal) => $this->posted($journal, $from, $to, $branchId)->when($without, fn ($journal) => $journal->where(fn ($kind) => $kind->whereNull('reference_type')->orWhereNotIn('reference_type', $without))));

        return Coa::withSum(['journalLines as debits' => $lines], 'debit')->withSum(['journalLines as credits' => $lines], 'credit');
    }

    public function posted(Builder $journals, ?string $from, ?string $to, ?int $branchId = null): Builder
    {
        return $journals->where('status', 'Posted')->when($branchId, fn ($query) => $query->where('branch_id', $branchId))
            ->when($from, fn ($query) => $query->whereDate('entry_date', '>=', $from))
            ->when($to, fn ($query) => $query->whereDate('entry_date', '<=', $to));
    }
}

<?php

namespace App\Services\Insurance;

use App\Models\InstitutionSetting;
use App\Models\Insurance\Cession;
use App\Models\Insurance\Closing;
use App\Models\Insurance\Transaction;
use App\Services\Statements;
use App\Support\ReportPeriod;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Whether the company can pay what it owes: what it owns has to be above what it owes by 20% of the
 * net premium of the last twelve months (Insurance Regulations 2009, regulation 21).
 */
class Solvency
{
    /** The part of net premium that has to be left over. */
    public const SHARE = 20;

    /** Codes of the accounts the director leaves out of what the company owns. */
    public const LEFT_OUT = 'ins_assets_left_out';

    /** What each reserve is in the accounts: more of it is something owned, or something owed. */
    private const OWNED = ['ceded_unearned', 'deferred_commission'];

    private const OWED = ['unearned', 'deferred_ceded_commission', 'ibnr'];

    public function __construct(private Closings $closings, private Statements $statements, private Performance $performance) {}

    /** @return list<string> */
    public static function leftOut(int $institutionId): array
    {
        return array_values(array_map('strval', (array) json_decode((string) InstitutionSetting::getValue($institutionId, self::LEFT_OUT), true)));
    }

    /**
     * @return array{day: CarbonImmutable, assets: Collection<int, array{code: string, name: string, amount: float, counts: bool}>, liabilities: Collection<int, array{code: string, name: string, amount: float}>, unposted_assets: float, unposted_liabilities: float, owned: float, owed: float, left_out: float, written: float, ceded: float, net: float, needed: float, over: float, spare: float, passes: bool, cover: float|null}
     */
    public function at(int $institutionId, CarbonImmutable $day): array
    {
        $accounts = $this->statements->balance($day, null)['now']['accounts'];
        $out = self::leftOut($institutionId);
        $row = fn ($account): array => ['code' => (string) $account->code, 'name' => $account->name, 'amount' => round((float) $account->balance, 2)];
        $assets = $accounts->where('type', 'Asset')->sortBy('code')->map(fn ($account): array => $row($account) + ['counts' => ! in_array((string) $account->code, $out, true)])->values()->toBase();
        $liabilities = $accounts->where('type', 'Liability')->sortBy('code')->map($row)->values()->toBase();

        // The accounts hold the reserves of the last month that was closed. What changed since then counts too.
        $closing = Closing::where('institution_id', $institutionId)->whereDate('closed_to', '<=', $day)->orderByDesc('closed_to')->first();
        $levels = $this->closings->levels($institutionId, $day);
        $since = fn (array $columns): float => round(collect($columns)->sum(fn (string $column): float => $levels[$column] - (float) ($closing?->{$column} ?? 0)), 2);

        $premium = $this->netPremium($institutionId, $day->subYearNoOverflow()->addDay(), $day);
        $owned = round($assets->where('counts', true)->sum('amount') + $since(self::OWNED), 2);
        $owed = round($liabilities->sum('amount') + $since(self::OWED), 2);
        $needed = round(max(0, $premium['net']) * self::SHARE / 100, 2);
        $over = round($owned - $owed, 2);

        return ['day' => $day, 'assets' => $assets, 'liabilities' => $liabilities, 'unposted_assets' => $since(self::OWNED), 'unposted_liabilities' => $since(self::OWED),
            'owned' => $owned, 'owed' => $owed, 'left_out' => round($assets->where('counts', false)->sum('amount'), 2)] + $premium
            + ['needed' => $needed, 'over' => $over, 'spare' => round($over - $needed, 2), 'passes' => $over >= $needed, 'cover' => $needed > 0 ? round($over / $needed * 100) : null];
    }

    /** @return array{written: float, ceded: float, net: float} Premium charged, less what was handed to reinsurers. */
    private function netPremium(int $institutionId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $written = (float) Transaction::where('institution_id', $institutionId)->whereDate('booked_on', '>=', $from)->whereDate('booked_on', '<=', $to)->sum('premium');
        $onPolicies = (float) Cession::where('institution_id', $institutionId)->whereHas('transaction', fn ($query) => $query->whereDate('booked_on', '>=', $from)->whereDate('booked_on', '<=', $to))->sum('premium');
        $onTreaties = (float) Cession::where('institution_id', $institutionId)->whereNull('transaction_id')->whereDate('booked_on', '>=', $from)->whereDate('booked_on', '<=', $to)->sum('premium');
        $ceded = round($onPolicies + $onTreaties, 2);

        return ['written' => round($written, 2), 'ceded' => $ceded, 'net' => round($written - $ceded, 2)];
    }

    /** @return list<CarbonImmutable> The last day of the quarters that are over, the latest first. */
    public static function quarters(int $many = 8): array
    {
        $start = CarbonImmutable::today()->startOfQuarter();

        return array_map(fn (int $back): CarbonImmutable => $start->subMonthsNoOverflow(3 * $back)->subDay(), range(0, $many - 1));
    }

    /**
     * What happened in one quarter, by class of business, with where the company stood at its end.
     *
     * @return array{period: ReportPeriod, rows: Collection<string, array<string, float|int|null>>, totals: array<string, float|int|null>, place: array<string, mixed>}
     */
    public function quarter(int $institutionId, CarbonImmutable $end): array
    {
        $period = new ReportPeriod($end->startOfQuarter(), $end);
        $rows = $this->performance->by('class', $period);

        return ['period' => $period, 'rows' => $rows, 'totals' => $this->performance->totals($period, $rows), 'place' => $this->at($institutionId, $end)];
    }
}

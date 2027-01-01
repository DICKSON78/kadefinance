<?php

namespace App\Services;

use App\Models\IncomeTaxYear;
use App\Models\Institution;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/** Every tax that is still to be handed over, with the day it is due, whichever page it is paid on. */
class TaxesOwed
{
    public function __construct(private readonly TaxDesk $desk, private readonly IncomeTaxes $income, private readonly InterestTaxes $interest) {}

    /** @return Collection<int, array{key: string, name: string, period: string, month: ?string, owed: float, due: CarbonImmutable, url: ?string}> The first due comes first. */
    public function of(Institution $institution): Collection
    {
        $monthly = collect(array_keys(TaxDesk::MONTHLY))->flatMap(fn (string $tax) => $this->desk->months($institution->id, $tax))->where('owed', '>', 0)
            ->map(fn (array $row) => ['key' => $row['tax'], 'name' => $row['name'], 'period' => CarbonImmutable::parse($row['month'].'-01')->format('F Y'), 'month' => $row['month'], 'owed' => $row['owed'], 'due' => $row['due'], 'url' => null]);
        $interest = $institution->isInsurer() ? collect() : $this->interest->months()->where('owed', '>', 0)
            ->map(fn (array $row) => ['key' => 'interest', 'name' => 'Tax on the interest of savers', 'period' => $row['due']->subMonth()->format('F Y'), 'month' => null, 'owed' => $row['owed'], 'due' => $row['due'], 'url' => route('savings.interest_tax')]);
        $parts = collect([today()->year - 1, today()->year])->flatMap(fn (int $year) => IncomeTaxYear::where('year', $year)->whereNotNull('estimate')->exists() ? $this->income->year($institution, $year)['parts'] : [])
            ->filter(fn (array $part) => $part['owed'] > 0 && $part['due'] <= today()->addMonths(3))
            ->map(fn (array $part) => ['key' => 'income', 'name' => 'Income tax, part '.substr($part['period'], -1).' of 4', 'period' => substr($part['period'], 0, 4), 'month' => null, 'owed' => $part['owed'], 'due' => $part['due'], 'url' => route('accounting.income_tax', ['year' => substr($part['period'], 0, 4)])]);

        return $monthly->concat($interest)->concat($parts)->sortBy('due')->values();
    }
}

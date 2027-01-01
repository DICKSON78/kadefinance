<?php

namespace App\Services;

use App\Models\AccountingPeriod;
use App\Models\AuditLog;
use App\Models\Coa;
use App\Models\FixedAsset;
use App\Models\IncomeTaxYear;
use App\Models\Institution;
use App\Models\JournalEntryLine;
use App\Models\TaxPayment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Corporate income tax of a year: what was expected, the four parts it is paid in, and the final figure from the books. */
class IncomeTaxes
{
    public const RATE = 30;

    /** Asked of a company with losses in this year and the two before it, on all it took in. */
    public const LEAST_RATE = 1;

    /** Category of an asset => [class of TRA, per cent a year, whether it is counted on what is left]. */
    private const CLASSES = [
        'Computers' => ['Class 1', 37.5, true], 'Motor vehicles' => ['Class 1', 37.5, true], 'Furniture' => ['Class 3', 12.5, true],
        'Office equipment' => ['Class 3', 12.5, true], 'Other' => ['Class 3', 12.5, true], 'Buildings' => ['Class 6', 5, false],
    ];

    public function __construct(private readonly JournalPoster $journals, private readonly Statements $statements) {}

    /** @return array{adjustments: list<array{label: string, amount: float}>, allowance: float} The two figures as the books give them, before anybody changes them. */
    public function fromBooks(Institution $institution, int $year): array
    {
        return [
            'adjustments' => $this->suggest($institution->id, $year, $this->statements->results("{$year}-01-01", "{$year}-12-31")),
            'allowance' => round((float) $this->wearAndTear($institution->id, $year)->sum('allowance')),
        ];
    }

    /** @return array<string, mixed> */
    public function year(Institution $institution, int $year): array
    {
        $saved = IncomeTaxYear::where('institution_id', $institution->id)->where('year', $year)->first();
        $results = $this->statements->results("{$year}-01-01", "{$year}-12-31")->reject(fn (Coa $account) => $this->statements->section($account, $institution->isInsurer()) === 'Tax');
        $turnover = (float) $results->where('type', 'Income')->sum('balance');
        $profit = round($turnover - (float) $results->where('type', 'Expense')->sum('balance'), 2);
        $adjustments = $saved?->adjustments ?? $this->suggest($institution->id, $year, $results);
        $classes = $this->wearAndTear($institution->id, $year);
        $allowance = $saved?->allowance ?? round((float) $classes->sum('allowance'));
        $isChanged = $saved?->adjustments !== null || $saved?->allowance !== null;
        $before = round($profit + array_sum(array_column($adjustments, 'amount')) - $allowance, 2);
        $lossesUsed = min((float) $saved?->losses_used, max(0.0, $before));
        $taxable = round($before - $lossesUsed, 2);
        $isLeast = $taxable <= 0 && IncomeTaxYear::where('institution_id', $institution->id)->whereIn('year', [$year - 1, $year - 2])->where('taxable', '<=', 0)->count() === 2;
        $tax = round($isLeast ? $turnover * self::LEAST_RATE / 100 : max(0.0, $taxable) * self::RATE / 100);
        $payments = TaxPayment::standing()->where('institution_id', $institution->id)->where('tax', 'income')->where('period', 'like', $year.'-%')->oldest('paid_on')->get();
        $paid = (float) $payments->sum('amount');
        $estimate = (float) $saved?->estimate;

        return [
            'saved' => $saved, 'turnover' => $turnover, 'profit' => $profit, 'adjustments' => $adjustments, 'classes' => $classes, 'allowance' => $allowance, 'isChanged' => $isChanged,
            'before' => $before, 'lossesUsed' => $lossesUsed, 'taxable' => $taxable, 'isLeast' => $isLeast, 'tax' => $tax, 'estimate' => $estimate,
            'payments' => $payments, 'paid' => $paid, 'charged' => $this->charged($institution->id, $year), 'parts' => $this->parts($year, $estimate, $payments),
            'left' => round($tax - $paid, 2), 'returnDue' => CarbonImmutable::create($year + 1, 6, 30),
        ];
    }

    /** @return Collection<int, array{period: string, due: CarbonImmutable, amount: float, paid: float, owed: float}> A quarter of the estimate, by the end of March, June, September and December. */
    private function parts(int $year, float $estimate, Collection $payments): Collection
    {
        return collect([1 => 3, 2 => 6, 3 => 9, 4 => 12])->map(function (int $month, int $quarter) use ($year, $estimate, $payments): array {
            $paid = (float) $payments->where('period', "{$year}-Q{$quarter}")->sum('amount');
            $amount = round($estimate / 4);

            return ['period' => "{$year}-Q{$quarter}", 'due' => CarbonImmutable::create($year, $month)->endOfMonth()->startOfDay(), 'amount' => $amount, 'paid' => $paid, 'owed' => max(0.0, $amount - $paid)];
        })->values();
    }

    /**
     * Costs the tax law counts in another way than the books: wear and tear takes the place of depreciation, and a loan lost is a cost when it is written off, not when it is feared.
     *
     * @param  Collection<int, Coa>  $results
     * @return list<array{label: string, amount: float}>
     */
    private function suggest(int $institutionId, int $year, Collection $results): array
    {
        $of = fn (string $code): float => (float) $results->firstWhere('code', $code)?->balance;
        $lost = (float) JournalEntryLine::withoutGlobalScopes()->toBase()->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_id')->join('coas', 'coas.id', '=', 'journal_entry_lines.coa_id')
            ->where('journal_entries.institution_id', $institutionId)->where('journal_entries.status', 'Posted')->whereIn('reference_type', ['loan_write_off', 'loan_write_off_reversal'])->whereYear('entry_date', $year)
            ->where('coas.type', 'Asset')->where('coas.code', '!=', JournalPoster::LOAN_LOSS_PROVISION)->sum(DB::raw('credit - debit'));

        return collect([
            ['Depreciation in the books', $of(JournalPoster::DEPRECIATION)], ['Provision for loans that may be lost', $of(JournalPoster::PROVISION_EXPENSE)], ['Loans written off', -$lost],
            ['Loss on assets sold', $of(JournalPoster::DISPOSAL_LOSS)], ['Gain on assets sold', -$of(JournalPoster::DISPOSAL_GAIN)],
        ])->map(fn (array $row) => ['label' => $row[0], 'amount' => round($row[1], 2)])->filter(fn (array $row) => $row['amount'] != 0)->values()->all();
    }

    /**
     * What the law lets a year carry for the wear of its assets, from the register of office assets.
     *
     * @return Collection<string, array{rate: float, opening: float, added: float, sold: float, allowance: float, closing: float}>
     */
    public function wearAndTear(int $institutionId, int $year): Collection
    {
        // An asset brought over with depreciation starts from what was left of it.
        $assets = FixedAsset::where('institution_id', $institutionId)->where('status', '!=', 'Cancelled')->get()->map(fn (FixedAsset $asset) => [
            'class' => self::CLASSES[$asset->category] ?? self::CLASSES['Other'],
            'cost' => (float) $asset->cost - (float) $asset->opening_depreciation,
            'from' => ($asset->opening_depreciation > 0 ? $asset->depreciates_from : $asset->purchased_on)->year,
            'out' => $asset->disposed_on?->year, 'proceeds' => (float) $asset->disposal_proceeds,
        ])->filter(fn (array $asset) => $asset['from'] <= $year);

        return $assets->groupBy(fn (array $asset) => $asset['class'][0])->map(function (Collection $same) use ($year): array {
            [, $rate, $isOnWhatIsLeft] = $same->first()['class'];
            $left = 0.0;
            $row = [];
            for ($one = $same->min('from'); $one <= $year; $one++) {
                $added = (float) $same->where('from', $one)->sum('cost');
                $sold = (float) $same->where('out', $one)->sum('proceeds');
                $base = max(0.0, $left + $added - $sold);
                $full = $same->filter(fn (array $asset) => $asset['from'] <= $one && ($asset['out'] === null || $asset['out'] > $one))->sum('cost');
                $allowance = round(min($base, ($isOnWhatIsLeft ? $base : $full) * $rate / 100), 2);
                $row = ['rate' => (float) $rate, 'opening' => $left, 'added' => $added, 'sold' => $sold, 'allowance' => $allowance, 'closing' => round($base - $allowance, 2)];
                $left = $row['closing'];
            }

            return $row;
        })->sortKeys();
    }

    /** What the books already say is owed for the year. */
    private function charged(int $institutionId, int $year): float
    {
        return round((float) JournalEntryLine::withoutGlobalScopes()->toBase()->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_id')->join('coas', 'coas.id', '=', 'journal_entry_lines.coa_id')
            ->where('journal_entries.institution_id', $institutionId)->where('reference_type', 'income_tax')->where('reference_id', $year)->where('journal_entries.status', 'Posted')
            ->where('coas.code', JournalPoster::INCOME_TAX)->sum(DB::raw('debit - credit')), 2);
    }

    /** @param  array<string, mixed>  $data */
    public function save(Institution $institution, int $year, array $data): void
    {
        $record = IncomeTaxYear::updateOrCreate(['institution_id' => $institution->id, 'year' => $year], $data);
        $record->update(['taxable' => $this->year($institution, $year)['taxable']]);
        AuditLog::record('UPDATE', $record, (string) $year, "Income tax of {$year} changed".AuditLog::changes($record));
    }

    /** The tax becomes a cost of its year. Written again after a change, only the difference is posted. */
    public function charge(Institution $institution, int $year, int $userId): float
    {
        return DB::transaction(function () use ($institution, $year, $userId): float {
            Institution::whereKey($institution->id)->lockForUpdate()->first();
            $facts = $this->year($institution, $year);
            $change = round($facts['tax'] - $facts['charged'], 2);
            if ($change == 0) {
                throw new \DomainException("The books already carry the tax of {$year}.");
            }
            $day = min(CarbonImmutable::create($year, 12, 31), CarbonImmutable::today());
            AccountingPeriod::assertOpen($institution->id, $day);
            $this->journals->post($this->journals->incomeTax($institution->id, $year, $change, $day->toDateString(), $userId), again: true);
            AuditLog::record('POST', $facts['saved'] ?? $institution, (string) $year, "Income tax of {$year} written in the books: TZS ".number_format($facts['tax']));

            return $change;
        });
    }

    /** @param  array{period: string, amount: float|string, payment_method: string, reference?: ?string, paid_on: string}  $data */
    public function pay(int $institutionId, array $data, int $userId): TaxPayment
    {
        return DB::transaction(function () use ($institutionId, $data, $userId): TaxPayment {
            $payment = TaxPayment::create($data + ['institution_id' => $institutionId, 'tax' => 'income', 'created_by' => $userId]);
            $this->journals->post($this->journals->taxPayment($payment));
            AuditLog::record('PAY', $payment, $payment->period, 'Income tax handed over: TZS '.number_format($payment->amount));

            return $payment;
        });
    }
}

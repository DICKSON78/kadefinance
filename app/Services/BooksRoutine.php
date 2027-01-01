<?php

namespace App\Services;

use App\Models\InstitutionSetting;
use Carbon\CarbonImmutable;

/** What the books need every month without anybody asking: depreciation, costs paid ahead, tax in the fees, and entries that come back. */
class BooksRoutine
{
    /** On unless the institution switched it off. */
    public const SETTING = 'books_by_themselves';

    public function __construct(private readonly AssetRegister $assets, private readonly Prepaids $prepaids, private readonly TaxDesk $tax, private readonly Taxes $taxes, private readonly RecurringEntries $recurring) {}

    public static function isOn(int $institutionId): bool
    {
        return InstitutionSetting::getValue($institutionId, self::SETTING, '1') === '1';
    }

    /** @return array<string, float|int> What was written. One that fails does not hold back the others. */
    public function run(int $institutionId): array
    {
        $ended = CarbonImmutable::today()->startOfMonth()->subMonth();
        $jobs = ['recurring' => fn () => $this->recurring->run($institutionId)];
        if (self::isOn($institutionId)) {
            $jobs += [
                'depreciation' => fn () => $this->assets->depreciateAll($institutionId, $ended, null),
                'prepaid' => fn () => $this->prepaids->releaseAll($institutionId, $ended, null),
                'fee_tax' => fn () => $this->countFees($institutionId, $ended),
            ];
        }

        return array_map(function (callable $job): float|int {
            try {
                return $job();
            } catch (\Throwable $problem) {
                report($problem);

                return 0;
            }
        }, $jobs);
    }

    /** The last months are looked at again, for something may have been written on them late. */
    private function countFees(int $institutionId, CarbonImmutable $ended): float
    {
        $from = $this->taxes->rules($institutionId)['fee_from'];

        return $from ? (float) collect(range(5, 0))->map(fn (int $back) => $ended->subMonths($back)->format('Y-m'))->filter(fn (string $month) => $month >= $from)->sum(fn (string $month) => $this->tax->countFees($institutionId, $month)) : 0.0;
    }
}

<?php

namespace App\Support;

/**
 * Regulatory loan classification & provisioning schedules aligned to
 * Bank of Tanzania standards:
 *  - Tier 1 / microfinance banks  -> BFIA (Microfinance Activities) Regs 2014
 *  - Tier 2 / non-deposit MFIs     -> Microfinance (NDTMP) Regulations 2019, Reg 45
 *  - Tier 3 / SACCOS               -> Microfinance (SACCOS) Regulations 2019, Reg 40
 *  - Tier 4 / VICOBA               -> simplified community schedule
 */
class Provisioning
{
    /** Built-in BOT schedules keyed by mfi_tier value. */
    public const SCHEDULES = [
        'tier1' => [
            ['classification' => 'Current', 'min' => 0, 'max' => 5, 'rate' => 0.01],
            ['classification' => 'Especially Mentioned', 'min' => 6, 'max' => 30, 'rate' => 0.05],
            ['classification' => 'Substandard', 'min' => 31, 'max' => 60, 'rate' => 0.25],
            ['classification' => 'Doubtful', 'min' => 61, 'max' => 90, 'rate' => 0.50],
            ['classification' => 'Loss', 'min' => 91, 'max' => null, 'rate' => 1.00],
        ],
        'tier2' => [
            ['classification' => 'Current', 'min' => 0, 'max' => 5, 'rate' => 0.01],
            ['classification' => 'Especially Mentioned', 'min' => 6, 'max' => 30, 'rate' => 0.05],
            ['classification' => 'Substandard', 'min' => 31, 'max' => 60, 'rate' => 0.25],
            ['classification' => 'Doubtful', 'min' => 61, 'max' => 90, 'rate' => 0.50],
            ['classification' => 'Loss', 'min' => 91, 'max' => null, 'rate' => 1.00],
        ],
        'tier3_saccos' => [
            ['classification' => 'Current', 'min' => 0, 'max' => 30, 'rate' => 0.00],
            ['classification' => 'Especially Mentioned', 'min' => 31, 'max' => 90, 'rate' => 0.10],
            ['classification' => 'Substandard', 'min' => 91, 'max' => 180, 'rate' => 0.30],
            ['classification' => 'Doubtful', 'min' => 181, 'max' => 360, 'rate' => 0.50],
            ['classification' => 'Loss', 'min' => 361, 'max' => null, 'rate' => 1.00],
        ],
        'vicoba' => [
            ['classification' => 'Current', 'min' => 0, 'max' => 5, 'rate' => 0.01],
            ['classification' => 'Especially Mentioned', 'min' => 6, 'max' => 30, 'rate' => 0.05],
            ['classification' => 'Substandard', 'min' => 31, 'max' => 60, 'rate' => 0.25],
            ['classification' => 'Doubtful', 'min' => 61, 'max' => 90, 'rate' => 0.50],
            ['classification' => 'Loss', 'min' => 91, 'max' => null, 'rate' => 1.00],
        ],
    ];

    /** Map an institution's mfi_tier value to a schedule key. */
    public static function scheduleKeyFor(?string $mfiTier): string
    {
        return match ($mfiTier) {
            'Tier 1', 'Tier 1 (Microfinance Bank)' => 'tier1',
            'Tier 3', 'Tier 3 (SACCOS)' => 'tier3_saccos',
            'VICOBA', 'Tier 4', 'Tier 4 (Community Group)' => 'vicoba',
            default => 'tier2',
        };
    }

    /** What people call the institutions of a tier. */
    public static function nameOf(?string $mfiTier): string
    {
        return match (self::scheduleKeyFor($mfiTier)) {
            'tier1' => 'a microfinance bank', 'tier3_saccos' => 'a SACCOS', 'vicoba' => 'a community group', default => 'a microfinance company',
        };
    }

    public static function schedule(?string $mfiTier): array
    {
        return self::SCHEDULES[self::scheduleKeyFor($mfiTier)];
    }

    /** Classify a loan given days past due; returns [classification, rate]. */
    public static function classify(int $daysPastDue, ?string $mfiTier): array
    {
        foreach (self::schedule($mfiTier) as $band) {
            if ($daysPastDue >= $band['min'] && ($band['max'] === null || $daysPastDue <= $band['max'])) {
                return [$band['classification'], $band['rate']];
            }
        }

        return ['Loss', 1.00];
    }

    /**
     * The band a loan falls in. A loan still being watched after a restructure is at least Substandard.
     *
     * @param  list<array{classification: string, min: int, max: int|null, rate: float}>  $bands
     * @return array{classification: string, min: int, max: int|null, rate: float}|null
     */
    public static function bandFor(array $bands, int $daysPastDue, bool $watched = false): ?array
    {
        $found = collect($bands)->search(fn (array $band) => $daysPastDue >= $band['min'] && ($band['max'] === null || $daysPastDue <= $band['max']));
        $position = $found === false ? null : $found;

        if ($watched) {
            $position = max($position ?? 0, self::nonPerformingFrom($bands));
        }

        return $position === null ? null : ($bands[$position] ?? null);
    }

    /**
     * Where non-performing loans start: Substandard, or the third band when the institution uses its own names.
     *
     * @param  list<array{classification: string, min: int, max: int|null, rate: float}>  $bands
     */
    public static function nonPerformingFrom(array $bands): int
    {
        $found = collect($bands)->search(fn (array $band) => strcasecmp($band['classification'], 'Substandard') === 0);

        return $found === false ? max(0, min(2, count($bands) - 1)) : $found;
    }

    /**
     * Resolve DB-stored rules for an institution if present, otherwise the
     * built-in BOT schedule. Returns a normalized list of bands.
     */
    public static function rulesFor(iterable $dbRules, ?string $mfiTier): array
    {
        if (collect($dbRules)->isNotEmpty()) {
            return collect($dbRules)
                ->sortBy('min_par_days')
                ->values()
                ->map(fn ($r) => [
                    'id' => $r->id ?? null,
                    'classification' => $r->name ?? 'Unclassified',
                    'min' => (int) $r->min_par_days,
                    'max' => $r->max_par_days === null ? null : (int) $r->max_par_days,
                    'rate' => (float) $r->provision_percentage / 100,
                ])
                ->all();
        }

        return self::schedule($mfiTier);
    }
}

<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\WithheldTax;
use Illuminate\Support\Collection;

/** The tax rules of an institution, and what is kept back from people who are paid. */
class Taxes
{
    public const SETTING = 'tax_rules';

    /** What is kept back from payments, in per cent (Income Tax Act, First Schedule; published by TRA for 2025/26 and 2026/27). */
    public const KINDS = [
        'services' => ['Services, professionals and consultants', 5],
        'rent' => ['Rent of a building or land', 10],
        'commission' => ['Commission of an agent', 10],
        'directors' => ['Fees of directors who are not full-time', 15],
        'abroad' => ['Services from abroad', 15],
    ];

    /** VAT kept back by those TRA appointed to do so. */
    public const VAT_KINDS = ['goods' => ['Goods', 3], 'services' => ['Services', 6]];

    public const VAT_RATE = 18;

    public const EXCISE_RATE = 10;

    /** @return array{rates: array<string, float>, vat_rates: array<string, float>, vat_registered: bool, vat_agent: bool, fee_tax: string, fee_rate: float, fee_from: ?string, fee_codes: list<string>} */
    public function rules(int $institutionId): array
    {
        $saved = json_decode((string) InstitutionSetting::getValue($institutionId, self::SETTING), true) ?: [];

        return [
            'rates' => array_map('floatval', array_intersect_key($saved['rates'] ?? [], self::KINDS) + array_map(fn (array $kind) => $kind[1], self::KINDS)),
            'vat_rates' => array_map('floatval', array_intersect_key($saved['vat_rates'] ?? [], self::VAT_KINDS) + array_map(fn (array $kind) => $kind[1], self::VAT_KINDS)),
            'vat_registered' => (bool) ($saved['vat_registered'] ?? false),
            'vat_agent' => (bool) ($saved['vat_agent'] ?? false),
            'fee_tax' => $saved['fee_tax'] ?? 'none',
            'fee_rate' => (float) ($saved['fee_rate'] ?? self::EXCISE_RATE),
            'fee_from' => $saved['fee_from'] ?? null,
            'fee_codes' => $saved['fee_codes'] ?? [JournalPoster::PROCESSING_FEE_INCOME],
        ];
    }

    /** @param  array<string, mixed>  $rules */
    public function save(Institution $institution, array $rules): void
    {
        InstitutionSetting::setValue($institution->id, self::SETTING, json_encode($rules));
        AuditLog::record('UPDATE', $institution, $institution->code, 'Tax rules changed: '.json_encode($rules));
    }

    /**
     * What is kept back from a payment, in whole shillings. Both taxes are counted on the price without VAT.
     *
     * @return array{base: float, tax_withheld: float, vat_withheld: float}
     */
    public static function keep(float $paid, float $vat, float $rate, float $vatRate): array
    {
        $base = round($paid - $vat, 2);

        return ['base' => $base, 'tax_withheld' => round($base * $rate / 100), 'vat_withheld' => min($vat, round($base * $vatRate / 100))];
    }

    /** @param  array{institution_id: int, source: string, source_id: int, vendor_id: ?int, payee: string, tin: ?string, what_for: ?string, withheld_on: string, created_by: ?int, base: float, tax_withheld: float, vat_withheld: float, withholding: ?string, withholding_rate: float, vat_kept: ?string, vat_kept_rate: float}  $of */
    public function note(array $of): void
    {
        $same = array_intersect_key($of, array_flip(['institution_id', 'source', 'source_id', 'vendor_id', 'payee', 'tin', 'what_for', 'withheld_on', 'created_by', 'base']));
        if ($of['tax_withheld'] > 0) {
            WithheldTax::create($same + ['tax' => WithheldTax::INCOME, 'kind' => $of['withholding'], 'rate' => $of['withholding_rate'], 'amount' => $of['tax_withheld']]);
        }
        if ($of['vat_withheld'] > 0) {
            WithheldTax::create($same + ['tax' => WithheldTax::VAT, 'kind' => $of['vat_kept'], 'rate' => $of['vat_kept_rate'], 'amount' => $of['vat_withheld']]);
        }
    }

    /** The payment was taken back, so its tax is no longer owed: it leaves its own month, or lowers the next payment when that month was handed over already. */
    public function takeBack(string $source, int $sourceId, string $day): void
    {
        foreach (WithheldTax::withoutGlobalScopes()->where('source', $source)->where('source_id', $sourceId)->where('amount', '>', 0)->get() as $row) {
            $row->replicate(['tax_payment_id'])->fill(['withheld_on' => $row->tax_payment_id ? $day : $row->withheld_on, 'base' => -$row->base, 'amount' => -$row->amount])->save();
        }
    }

    /** @return Collection<int, WithheldTax> Only what still stands, for those have a certificate. */
    public function keptFrom(string $source, int $sourceId): Collection
    {
        return WithheldTax::standing()->where('source', $source)->where('source_id', $sourceId)->get();
    }

    public static function kindName(WithheldTax $row): string
    {
        return $row->tax === WithheldTax::VAT ? 'VAT on '.strtolower(self::VAT_KINDS[$row->kind][0] ?? $row->kind) : (self::KINDS[$row->kind][0] ?? $row->kind);
    }
}

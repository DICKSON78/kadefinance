<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\InstitutionSetting;
use App\Models\InterestTax;
use App\Models\InterestTaxPayment;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Withholding tax on the interest savers earn: kept back when interest is paid, handed over month by month. */
class InterestTaxes
{
    public const SETTING = 'interest_tax_pct';

    /** What Tanzania asks on interest, for residents and non-residents alike. */
    public const LAW = 10;

    /** Day of the next month by which the tax must be handed over. */
    public const DUE_DAY = 7;

    public function __construct(private readonly JournalPoster $journals) {}

    public static function rate(int $institutionId): float
    {
        return (float) InstitutionSetting::getValue($institutionId, self::SETTING);
    }

    /** In whole shillings. */
    public function on(?Client $client, float $interest): float
    {
        return ! $client || $client->is_tax_exempt || $interest <= 0 ? 0.0 : round($interest * self::rate((int) $client->institution_id) / 100);
    }

    public function note(Client $client, string $source, int $sourceId, string $recordNo, float $interest, float $tax, string $date, ?float $rate = null): void
    {
        if ($tax != 0) {
            InterestTax::create([
                'institution_id' => $client->institution_id, 'client_id' => $client->id, 'source' => $source, 'source_id' => $sourceId, 'record_no' => $recordNo,
                'withheld_on' => $date, 'interest' => $interest, 'rate' => $rate ?? self::rate((int) $client->institution_id), 'tax' => $tax,
            ]);
        }
    }

    /** Interest was taken back, so the tax on it is no longer owed. What was already handed over lowers the next payment. */
    public function takeBack(string $source, int $sourceId, string $date): void
    {
        foreach (InterestTax::withoutGlobalScopes()->where('source', $source)->where('source_id', $sourceId)->where('tax', '>', 0)->get() as $row) {
            $back = $row->replicate(['interest_tax_payment_id']);
            $back->fill(['withheld_on' => $date, 'interest' => -(float) $row->interest, 'tax' => -(float) $row->tax])->save();
        }
    }

    /** @return Collection<int, array{month: string, savers: int, interest: float, tax: float, owed: float, due: CarbonImmutable}> */
    public function months(): Collection
    {
        return InterestTax::orderByDesc('withheld_on')->get()->groupBy(fn (InterestTax $row) => $row->withheld_on->format('Y-m'))
            ->map(fn (Collection $rows, string $month) => [
                'month' => $month, 'savers' => $rows->unique('client_id')->count(), 'interest' => (float) $rows->sum('interest'), 'tax' => (float) $rows->sum('tax'),
                'owed' => (float) $rows->whereNull('interest_tax_payment_id')->sum('tax'), 'due' => self::dueFor(CarbonImmutable::parse($month.'-01')),
            ])->values();
    }

    public static function dueFor(CarbonInterface $month): CarbonImmutable
    {
        return $month->toImmutable()->startOfMonth()->addMonth()->addDays(self::DUE_DAY - 1);
    }

    public function handOver(int $institutionId, string $month, string $method, ?string $reference, string $paidOn, int $userId): InterestTaxPayment
    {
        return DB::transaction(function () use ($institutionId, $month, $method, $reference, $paidOn, $userId): InterestTaxPayment {
            $first = CarbonImmutable::createFromFormat('!Y-m', $month);
            // Tax given back in an earlier month was paid too much, so it is taken off here.
            $rows = InterestTax::where('institution_id', $institutionId)->whereNull('interest_tax_payment_id')->whereDate('withheld_on', '<=', $first->endOfMonth())
                ->where(fn ($query) => $query->whereDate('withheld_on', '>=', $first)->orWhere('tax', '<', 0))->lockForUpdate()->get();
            if ($rows->sum('tax') <= 0) {
                throw new \DomainException('No tax is owed for this month.');
            }
            $payment = InterestTaxPayment::create(['institution_id' => $institutionId, 'month' => $month, 'amount' => $rows->sum('tax'), 'payment_method' => $method, 'reference' => $reference, 'paid_on' => $paidOn, 'created_by' => $userId]);
            InterestTax::whereKey($rows->modelKeys())->update(['interest_tax_payment_id' => $payment->id]);
            $this->journals->post($this->journals->interestTaxPaid($payment));
            AuditLog::record('PAY', $payment, $month, 'Tax on interest handed over: TZS '.number_format((float) $payment->amount));

            return $payment;
        });
    }
}

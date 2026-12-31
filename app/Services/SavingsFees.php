<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Charge;
use App\Models\Client;
use App\Models\SavingsAccount;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Arr;

/** Fees of savers begin or rise only after they were told (GN 884 of 2019, regulation 30). */
class SavingsFees
{
    /** Taken without anybody asking, so the savers must know of them first. */
    private const BY_ITSELF = [Charge::WITHDRAWAL, ...Charge::REPEATS];

    public function __construct(private readonly SavingsNotices $notices) {}

    /**
     * What to write for a new or changed charge. Whatever is worse for savers waits until they have had their notice.
     *
     * @param  array<string, mixed>  $new
     * @return array<string, mixed>
     */
    public function prepare(?Charge $old, array $new): array
    {
        if (! $this->concernsSavers($new) || ! $this->savers($new)->exists()) {
            return $new + ['starts_on' => null, 'next_amount' => null, 'next_percentage' => null, 'next_from' => null];
        }
        $from = CarbonImmutable::today()->addDays(SavingsService::NOTICE_DAYS)->toDateString();
        $isSame = $old && $old->is_active && $this->concernsSavers($old->only(['is_active', 'module', 'collection_type']))
            && $old->charge_type === $new['charge_type'] && $old->collection_type === $new['collection_type']
            && ($old->savings_product_id === null || (int) $old->savings_product_id === (int) ($new['savings_product_id'] ?? 0));
        if (! $isSame) {
            return $new + ['starts_on' => $from, 'next_amount' => null, 'next_percentage' => null, 'next_from' => null];
        }
        $price = $new['charge_type'] === 'percentage' ? 'percentage' : 'amount';
        // Not begun yet: the savers were told another price, so the notice starts again.
        if ($old->starts_on?->isFuture()) {
            return $new + ['starts_on' => (float) $new[$price] > (float) $old->{$price} ? $from : $old->starts_on->toDateString()];
        }
        if ((float) $new[$price] > (float) $old->{$price}) {
            return Arr::except($new, ['amount', 'percentage']) + ['next_amount' => $new['amount'], 'next_percentage' => $new['percentage'], 'next_from' => $from];
        }

        // Saving other details leaves a rise that was already announced as it is.
        return (float) $new[$price] === (float) $old->{$price} ? $new : $new + ['next_amount' => null, 'next_percentage' => null, 'next_from' => null];
    }

    /** Tells the savers what will begin. Returns how many. */
    public function tell(Charge $charge): int
    {
        $from = $charge->next_from ?? ($charge->starts_on?->isFuture() ? $charge->starts_on : null);
        if (! $from || ! ($charge->wasRecentlyCreated || $charge->wasChanged(['next_from', 'next_amount', 'next_percentage', 'starts_on']))) {
            return 0;
        }
        $price = $charge->charge_type === 'percentage' ? (float) ($charge->next_percentage ?? $charge->percentage).'%' : 'TZS '.number_format((float) ($charge->next_amount ?? $charge->amount));
        $told = 0;
        foreach (Client::withoutGlobalScopes()->whereIn('id', $this->savers($charge->only(['institution_id', 'savings_product_id']))->select('client_id'))->lazyById(200) as $client) {
            $told += $this->notices->tell($client, 'A fee on your savings', "Dear {$client->first_name}, from {$from->format('d M Y')} the fee \"{$charge->name}\" on your savings is {$price}, ".mb_strtolower(Charge::WHEN[$charge->collection_type]).'.') ? 1 : 0;
        }
        AuditLog::record('RATE', $charge, $charge->code, "From {$from->format('d M Y')}: {$price}, {$told} saver(s) told");

        return $told;
    }

    /** Begins the higher prices whose day has come. */
    public function refresh(CarbonImmutable $date): int
    {
        return Charge::withoutGlobalScopes()->whereNotNull('next_from')->whereDate('next_from', '<=', $date)->get()
            ->each(fn (Charge $charge) => $charge->update(['amount' => $charge->next_amount, 'percentage' => $charge->next_percentage, 'next_amount' => null, 'next_percentage' => null, 'next_from' => null]))->count();
    }

    /** @param  array<string, mixed>  $charge */
    private function concernsSavers(array $charge): bool
    {
        return $charge['is_active'] && in_array($charge['module'], ['savings', 'both'], true) && in_array($charge['collection_type'], self::BY_ITSELF, true);
    }

    /**
     * @param  array<string, mixed>  $charge
     * @return Builder<SavingsAccount>
     */
    private function savers(array $charge): Builder
    {
        return SavingsAccount::query()->where('status', 'Active')->when($charge['institution_id'] ?? null, fn (Builder $query, int $id) => $query->where('institution_id', $id))
            ->when($charge['savings_product_id'] ?? null, fn (Builder $query, int|string $id) => $query->where('product_id', $id));
    }
}

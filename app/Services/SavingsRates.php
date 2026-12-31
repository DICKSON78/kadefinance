<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\SavingsProductRate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** New rates of savings products. They begin on a day and never reach back, and the savers are told first. */
class SavingsRates
{
    /** Stands for every day before the first change. */
    private const ALWAYS = '2000-01-01';

    public function __construct(private readonly SavingsNotices $notices) {}

    /** @return SavingsProductRate|null Null when nothing changes. */
    public function change(SavingsProduct $product, float $rate, float $overdraft, CarbonImmutable $from, int $userId): ?SavingsProductRate
    {
        return DB::transaction(function () use ($product, $rate, $overdraft, $from, $userId): ?SavingsProductRate {
            $product = SavingsProduct::withoutGlobalScopes()->whereKey($product->id)->lockForUpdate()->firstOrFail();
            $today = CarbonImmutable::today();
            [$old, $oldOverdraft] = [(float) $product->interest_rate, (float) $product->overdraft_rate];
            if ($rate === $old && $overdraft === $oldOverdraft) {
                return null;
            }
            if ($from->lt($today)) {
                throw new \DomainException('A new rate cannot begin on a day that has passed.');
            }
            $savers = SavingsAccount::withoutGlobalScopes()->where('product_id', $product->id)->where('status', 'Active');
            $isWorse = $rate < $old || $overdraft > $oldOverdraft;
            $first = $today->addDays(SavingsService::NOTICE_DAYS);
            if ($isWorse && $from->lt($first) && (clone $savers)->exists()) {
                throw new \DomainException('Savers must hear of a rate that is worse for them before it begins. The first day it can begin is '.$first->format('d M Y').'.');
            }
            if (! $product->rates()->withoutGlobalScopes()->exists()) {
                $this->write($product, self::ALWAYS, $old, $oldOverdraft, $userId);
            }
            // A change that was planned and has not begun makes room for the new one.
            $product->rates()->withoutGlobalScopes()->whereDate('from_date', '>=', $from->lt($today->addDay()) ? $today : $today->addDay())->delete();
            $new = $this->write($product, $from->toDateString(), $rate, $overdraft, $userId);
            $told = 0;
            foreach (Client::withoutGlobalScopes()->whereIn('id', (clone $savers)->select('client_id'))->lazyById(200) as $client) {
                $told += $this->notices->tell($client, 'Interest on your savings', "Dear {$client->first_name}, from {$from->format('d M Y')} savings on {$product->name} earn {$rate}% a year instead of {$old}%.".($overdraft !== $oldOverdraft ? " Interest on an overdraft is {$overdraft}% a year." : '')) ? 1 : 0;
            }
            $new->update(['told' => $told]);
            if ($from->lte($today)) {
                $this->begin($product, $new);
            }
            AuditLog::record('RATE', $product, $product->code, "From {$from->format('d M Y')}: {$rate}% instead of {$old}%, {$told} saver(s) told");

            return $new;
        });
    }

    /** Takes back a change that has not begun, and tells the savers who heard of it. */
    public function cancel(SavingsProduct $product): void
    {
        DB::transaction(function () use ($product): void {
            $planned = $product->rates()->withoutGlobalScopes()->whereDate('from_date', '>', today())->lockForUpdate()->get();
            if ($planned->isEmpty()) {
                throw new \DomainException('No new rate is planned.');
            }
            $product->rates()->withoutGlobalScopes()->whereKey($planned->modelKeys())->delete();
            foreach (Client::withoutGlobalScopes()->whereIn('id', SavingsAccount::withoutGlobalScopes()->where('product_id', $product->id)->where('status', 'Active')->select('client_id'))->lazyById(200) as $client) {
                $this->notices->tell($client, 'Interest on your savings', "Dear {$client->first_name}, the new rate on {$product->name} will not begin. Your savings go on earning ".(float) $product->interest_rate.'% a year.');
            }
            AuditLog::record('RATE', $product, $product->code, 'The rate planned for '.$planned->first()->from_date->format('d M Y').' was taken back');
        });
    }

    /** Products show the rate of today. Interest itself always goes by the rate of each day. */
    public function refresh(CarbonImmutable $date): int
    {
        $count = 0;
        foreach (SavingsProduct::withoutGlobalScopes()->whereIn('id', SavingsProductRate::whereDate('from_date', '<=', $date)->select('savings_product_id'))->get() as $product) {
            $rate = SavingsProductRate::where('savings_product_id', $product->id)->whereDate('from_date', '<=', $date)->orderByDesc('from_date')->first();
            if ((float) $rate->interest_rate !== (float) $product->interest_rate || (float) $rate->overdraft_rate !== (float) $product->overdraft_rate) {
                $this->begin($product, $rate);
                $count++;
            }
        }

        return $count;
    }

    private function begin(SavingsProduct $product, SavingsProductRate $rate): void
    {
        $product->update(['interest_rate' => $rate->interest_rate, 'overdraft_rate' => $rate->overdraft_rate]);
        SavingsAccount::withoutGlobalScopes()->where('product_id', $product->id)->where('status', 'Active')->update(['interest_rate' => $rate->interest_rate]);
    }

    private function write(SavingsProduct $product, string $from, float $rate, float $overdraft, int $userId): SavingsProductRate
    {
        return SavingsProductRate::create(['institution_id' => $product->institution_id, 'savings_product_id' => $product->id, 'from_date' => $from, 'interest_rate' => $rate, 'overdraft_rate' => $overdraft, 'created_by' => $userId]);
    }
}

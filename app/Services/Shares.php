<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Dividend;
use App\Models\DividendLine;
use App\Models\SavingsAccount;
use App\Models\ShareAccount;
use App\Models\ShareMovement;
use App\Models\ShareProduct;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/** Shares that members own, and the profit shared out on them. */
class Shares
{
    public function __construct(private readonly JournalPoster $journals, private readonly SavingsService $savings, private readonly InterestTaxes $taxes) {}

    public function buy(ShareProduct $product, Client $client, int $shares, CarbonImmutable $on, string $method, ?SavingsAccount $savings, int $userId): ShareMovement
    {
        return DB::transaction(function () use ($product, $client, $shares, $on, $method, $savings, $userId): ShareMovement {
            // Locked, so that two buyers cannot take the last shares together.
            $product = ShareProduct::whereKey($product->id)->lockForUpdate()->firstOrFail();
            $account = ShareAccount::where('share_product_id', $product->id)->where('client_id', $client->id)->lockForUpdate()->first();
            $price = $product->priceOn($on);
            $sold = (int) ShareAccount::withoutGlobalScopes()->where('share_product_id', $product->id)->sum('shares');
            $after = ($account?->shares ?? 0) + $shares;
            $problem = match (true) {
                ! $product->is_active => 'These shares are no longer sold.',
                ! $client->is_active => 'The client is not active.',
                $price === null => 'There is no price for that day yet.',
                $sold + $shares > $product->total_shares => 'Only '.number_format(max(0, $product->total_shares - $sold)).' shares are left.',
                $after < $product->min_shares => 'A member needs at least '.number_format($product->min_shares).' shares.',
                $product->max_shares && $after > $product->max_shares => 'A member can have at most '.number_format($product->max_shares).' shares.',
                default => null,
            };
            $this->stopFor($problem);
            $this->ensureOwn($client->id, $savings);
            $account ??= ShareAccount::create([
                'institution_id' => $product->institution_id, 'share_product_id' => $product->id, 'client_id' => $client->id, 'branch_id' => $client->branch_id, 'shares' => 0, 'paid_in' => 0,
                'account_no' => 'SHR-'.str_pad((string) ((ShareAccount::withoutGlobalScopes()->max('id') ?? 0) + 1), 5, '0', STR_PAD_LEFT),
            ]);
            if ($savings) {
                $account->savings_account_id = $savings->id;
            }
            $amount = round($shares * $price, 2);
            $fee = round($amount * $product->buy_fee_pct / 100);
            $paid = $method === JournalPoster::FROM_SAVINGS ? $this->savings->toShares($this->savingsOf($account), $amount + $fee, $shares.' shares, '.$account->account_no, $userId) : null;
            $account->fill(['shares' => $after, 'paid_in' => round($account->paid_in + $amount, 2)])->save();

            return $this->write($account, ShareMovement::BUY, $shares, $price, $amount, $amount, $fee, $method, $on, $paid?->id, $userId);
        });
    }

    /** The institution buys shares back at the price of the day. */
    public function sell(ShareAccount $account, int $shares, string $method, int $userId): ShareMovement
    {
        return DB::transaction(function () use ($account, $shares, $method, $userId): ShareMovement {
            $account = $this->lock($account);
            $product = $account->product;
            $today = CarbonImmutable::today();
            $price = $product->priceOn($today);
            $left = $account->shares - $shares;
            $free = $this->free($account);
            $problem = match (true) {
                $shares > $account->shares => 'The member has '.number_format($account->shares).' shares.',
                $shares > $free => 'Shares are kept for '.$product->lock_days.' days. '.number_format($free).' can be given back today.',
                $left > 0 && $left < $product->min_shares => 'At least '.number_format($product->min_shares).' shares must stay, or give all of them back.',
                $product->keep_while_loan && $account->client->loans()->whereIn('status', ['Disbursed', 'Active'])->exists() => 'The member has a running loan. Shares can be given back once it is paid.',
                $price === null => 'There is no price for today yet.',
                default => null,
            };
            $this->stopFor($problem);
            $amount = round($shares * $price, 2);
            $fee = round($amount * $product->sell_fee_pct / 100);
            // Each share takes the same part of what was paid; the last one takes the rest.
            $capital = $left === 0 ? (float) $account->paid_in : round($account->paid_in * $shares / $account->shares, 2);
            $paid = $method === JournalPoster::FROM_SAVINGS ? $this->savings->fromShares($this->savingsOf($account), $amount - $fee, $shares.' shares of '.$account->account_no.' given back', $userId) : null;
            $account->fill(['shares' => $left, 'paid_in' => round($account->paid_in - $capital, 2)])->save();

            return $this->write($account, ShareMovement::SELL, $shares, $price, $amount, $capital, $fee, $method, $today, $paid?->id, $userId);
        });
    }

    /** Only the newest movement can be undone, so what came after it stays true. */
    public function reverse(ShareMovement $movement, string $reason, int $userId): void
    {
        DB::transaction(function () use ($movement, $reason, $userId): void {
            $account = $this->lock($movement->account);
            $newest = ShareMovement::where('share_account_id', $account->id)->whereNull('reversed_at')->latest('id')->first();
            $shared = Dividend::where('share_product_id', $account->share_product_id)->where('status', '!=', 'Draft')->whereDate('ends_on', '>=', $movement->moved_on)->exists();
            $this->stopFor(match (true) {
                $newest?->id !== $movement->id => 'Only the newest movement can be reversed.',
                $shared => 'A dividend was already shared out over that day.',
                default => null,
            });
            $bought = $movement->type === ShareMovement::BUY;
            $total = $movement->amount + ($bought ? $movement->fee : -$movement->fee);
            if ($movement->savings_transaction_id) {
                $savings = $this->savingsOf($account);
                $bought ? $this->savings->fromShares($savings, $total, 'Reversed: '.$reason, $userId) : $this->savings->toShares($savings, $total, 'Reversed: '.$reason, $userId);
            }
            $account->fill(['shares' => $account->shares + ($bought ? -1 : 1) * $movement->shares, 'paid_in' => round($account->paid_in + ($bought ? -1 : 1) * $movement->capital, 2)])->save();
            $movement->update(['reversed_at' => now(), 'reversed_by' => $userId, 'reversal_reason' => $reason]);
            $this->journals->undo('share_movement', $movement->id, $reason, $userId);
            AuditLog::record('REVERSE', $account, $account->account_no, $movement->shares.' shares: '.$reason);
        });
    }

    /** Shares that were held long enough to be given back. */
    public function free(ShareAccount $account): int
    {
        $locked = $account->product->lock_days > 0
            ? (int) $account->movements()->where('type', ShareMovement::BUY)->whereNull('reversed_at')->whereDate('moved_on', '>', today()->subDays($account->product->lock_days)->toDateString())->sum('shares') : 0;

        return max(0, $account->shares - $locked);
    }

    /** Works out the part of every member. Nothing is owed before it is approved. */
    public function plan(ShareProduct $product, CarbonImmutable $from, CarbonImmutable $to, float $amount, float $taxPct, int $userId): Dividend
    {
        return DB::transaction(function () use ($product, $from, $to, $amount, $taxPct, $userId): Dividend {
            ShareProduct::whereKey($product->id)->lockForUpdate()->first();
            if (Dividend::where('share_product_id', $product->id)->whereDate('starts_on', '<=', $to)->whereDate('ends_on', '>=', $from)->exists()) {
                throw new \DomainException('There is already a dividend over some of these days.');
            }
            $dividend = Dividend::create(['institution_id' => $product->institution_id, 'share_product_id' => $product->id, 'starts_on' => $from->toDateString(), 'ends_on' => $to->toDateString(), 'amount' => $amount, 'tax_pct' => $taxPct, 'created_by' => $userId]);
            $this->divide($dividend);
            AuditLog::record('CREATE', $dividend, $product->name, 'Dividend of TZS '.number_format($amount).' worked out');

            return $dividend;
        });
    }

    public function approve(Dividend $dividend, int $userId): void
    {
        DB::transaction(function () use ($dividend, $userId): void {
            $dividend = Dividend::whereKey($dividend->id)->lockForUpdate()->firstOrFail();
            $this->stopFor($dividend->status !== 'Draft' ? 'This dividend was approved already.' : null);
            // Shares may have moved since it was worked out.
            $this->divide($dividend);
            $dividend->update(['status' => 'Approved', 'approved_by' => $userId, 'approved_on' => today()->toDateString()]);
            $this->journals->post($this->journals->dividend($dividend));
            foreach ($dividend->lines()->with('account.savingsAccount')->get() as $line) {
                // The others are paid by hand.
                if ($line->account->savingsAccount?->status === 'Active') {
                    $this->pay($line, JournalPoster::FROM_SAVINGS, $userId);
                }
            }
            AuditLog::record('APPROVE', $dividend, $dividend->product->name, 'Dividend of TZS '.number_format((float) $dividend->amount));
        });
    }

    public function pay(DividendLine $line, string $method, int $userId): void
    {
        DB::transaction(function () use ($line, $method, $userId): void {
            $line = DividendLine::whereKey($line->id)->lockForUpdate()->firstOrFail();
            $this->stopFor($line->paid_on || $line->dividend->status === 'Draft' ? 'There is nothing to pay here.' : null);
            $line->update(['paid_on' => today()->toDateString(), 'payment_method' => $method, 'paid_by' => $userId]);
            $account = $line->account;
            if ($method === JournalPoster::FROM_SAVINGS) {
                $this->savings->fromShares($this->savingsOf($account), $line->net(), 'Dividend to '.$line->dividend->ends_on->format('d M Y').', '.$account->account_no, $userId, 'Dividend');
            }
            $this->taxes->note($account->client, 'dividend', $line->id, $account->account_no, (float) $line->amount, (float) $line->tax, $line->paid_on->toDateString(), (float) $line->dividend->tax_pct);
            $this->journals->post($this->journals->dividendPayment($line));
            if (! $line->dividend->lines()->whereNull('paid_on')->exists()) {
                $line->dividend->update(['status' => 'Paid']);
            }
        });
    }

    private function divide(Dividend $dividend): void
    {
        $product = $dividend->product;
        [$from, $to] = [$dividend->starts_on->toImmutable(), $dividend->ends_on->toImmutable()];
        /** @var Collection<int, ShareAccount> $accounts */
        $accounts = ShareAccount::withoutGlobalScopes()->where('share_product_id', $product->id)->with(['client' => fn ($query) => $query->withoutGlobalScopes(), 'movements' => fn ($query) => $query->withoutGlobalScopes()->whereNull('reversed_at')->whereDate('moved_on', '<=', $to)])->orderBy('id')->get()
            ->filter(fn (ShareAccount $account) => $product->dividends_for_inactive || $account->client?->is_active);
        $days = $accounts->mapWithKeys(fn (ShareAccount $account) => [$account->id => $this->shareDays($account, $from, $to, $product->dividend_days)])->filter()->all();
        $all = array_sum($days);
        $this->stopFor($all === 0 ? 'Nobody held shares long enough between these dates.' : null);

        // Whole shillings, rounded down; what is left over goes one by one to those who lost most by it.
        $total = (int) floor((float) $dividend->amount);
        $parts = [];
        $lost = [];
        foreach ($days as $id => $count) {
            $parts[$id] = intdiv($total * $count, $all);
            $lost[$id] = ($total * $count) % $all;
        }
        arsort($lost);
        foreach (array_slice(array_keys($lost), 0, $total - array_sum($parts)) as $id) {
            $parts[$id]++;
        }

        $dividend->lines()->delete();
        $dividend->update(['amount' => $total]);
        foreach ($accounts->whereIn('id', array_keys(array_filter($parts))) as $account) {
            $dividend->lines()->create(['share_account_id' => $account->id, 'share_days' => $days[$account->id], 'amount' => $parts[$account->id], 'tax' => $account->client->is_tax_exempt ? 0 : round($parts[$account->id] * $dividend->tax_pct / 100)]);
        }
    }

    /** One share held for one day counts one. Both the first and the last day count. */
    private function shareDays(ShareAccount $account, CarbonImmutable $from, CarbonImmutable $to, int $least): int
    {
        $count = 0;
        foreach ($account->movements as $movement) {
            $day = $movement->moved_on->toImmutable();
            $bought = $movement->type === ShareMovement::BUY;
            if ($bought && $day->diffInDays($to) < $least) {
                continue;
            }
            $count += ($bought ? 1 : -1) * $movement->shares * ((int) $day->max($from)->diffInDays($to) + 1);
        }

        return max(0, (int) $count);
    }

    private function write(ShareAccount $account, string $type, int $shares, float $price, float $amount, float $capital, float $fee, string $method, CarbonImmutable $on, ?int $savingsTransactionId, int $userId): ShareMovement
    {
        $movement = $account->movements()->create([
            'institution_id' => $account->institution_id, 'type' => $type, 'shares' => $shares, 'price' => $price, 'amount' => $amount, 'capital' => $capital, 'fee' => $fee,
            'payment_method' => $method, 'moved_on' => $on->toDateString(), 'savings_transaction_id' => $savingsTransactionId, 'created_by' => $userId,
        ]);
        $this->journals->post($this->journals->shareMovement($movement));
        AuditLog::record(strtoupper($type), $account, $account->account_no, number_format($shares).' shares, TZS '.number_format($amount));

        return $movement;
    }

    private function lock(ShareAccount $account): ShareAccount
    {
        return ShareAccount::whereKey($account->id)->lockForUpdate()->firstOrFail();
    }

    private function savingsOf(ShareAccount $account): SavingsAccount
    {
        return $account->load('savingsAccount')->savingsAccount ?? throw new \DomainException('Choose a savings account of the member first.');
    }

    public function ensureOwn(int $clientId, ?SavingsAccount $savings): void
    {
        $this->stopFor($savings && ($savings->client_id !== $clientId || $savings->status !== 'Active') ? 'Choose an active savings account of the same member.' : null);
    }

    private function stopFor(?string $problem): void
    {
        if ($problem) {
            throw new \DomainException($problem);
        }
    }
}

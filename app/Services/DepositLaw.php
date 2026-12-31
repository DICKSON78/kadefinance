<?php

namespace App\Services;

use App\Models\BankAccount;
use App\Models\Coa;
use App\Models\FixedDeposit;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Models\RecurringDeposit;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use Illuminate\Support\Collection;

/**
 * What each kind of institution may do with savings. Lenders that take no deposits (GN 679 of 2019, regulations 22 and 23)
 * keep only compulsory savings, in a bank account of their own. A SACCOS holds liquid assets (GN 675 of 2019, regulation 46).
 */
class DepositLaw
{
    /** Number of the Bank of Tanzania letter that lets a Tier 2 institution take deposits. */
    public const LICENCE = 'deposit_licence';

    public const LIQUID_PCT = 15;

    /** Bank, cash and mobile money, and what a SACCOS owes within a short time. */
    private const SHORT_TERM = [JournalPoster::CLIENT_SAVINGS, JournalPoster::FIXED_DEPOSITS, JournalPoster::RECURRING_DEPOSITS, JournalPoster::UNCLAIMED, JournalPoster::ACCRUED_INTEREST];

    public function __construct(private readonly MoneyAccounts $money) {}

    /** Whether only savings that come with a loan may be taken. */
    public function onlyCompulsory(int $institutionId): bool
    {
        return Institution::withoutGlobalScopes()->whereKey($institutionId)->value('mfi_tier') === 'Tier 2' && blank(InstitutionSetting::getValue($institutionId, self::LICENCE));
    }

    /** @throws \DomainException */
    public function ensureMayTake(?SavingsProduct $product, int $institutionId): void
    {
        if (! $product?->is_compulsory && $this->onlyCompulsory($institutionId)) {
            throw new \DomainException('A Tier 2 institution may not take deposits from the public. Use a product of compulsory savings, or write the number of the permission of the Bank of Tanzania on the savings overview.');
        }
    }

    /** @return array{have: float, owe: float, pct: float|null, needed: float}|null For a SACCOS: what it can pay with now against what it owes savers. */
    public function liquidity(Institution $institution): ?array
    {
        if ($institution->mfi_tier !== 'Tier 3') {
            return null;
        }
        $have = array_sum($this->money->balances(BankAccount::where('institution_id', $institution->id)->whereNotNull('coa_id')->pluck('coa_id')->all()));
        $owe = -array_sum($this->money->balances($this->accounts($institution->id)));

        return ['have' => $have, 'owe' => $owe, 'pct' => $owe > 0 ? round($have / $owe * 100, 1) : null, 'needed' => max(0, round($owe * self::LIQUID_PCT / 100 - $have, 2))];
    }

    /** @return Collection<int, array{product: SavingsProduct, bank: ?BankAccount, owed: float, held: float, short: float}> Whether the bank account of the compulsory savings holds them all. */
    public function compulsory(int $institutionId): Collection
    {
        return SavingsProduct::where('institution_id', $institutionId)->where('is_compulsory', true)->with('keptIn')->withSum('accounts', 'balance')->orderBy('name')->get()->map(function (SavingsProduct $product): array {
            $owed = (float) $product->accounts_sum_balance;
            $held = $product->keptIn?->coa_id ? $this->money->balance($product->keptIn->coa_id) : 0.0;

            return ['product' => $product, 'bank' => $product->keptIn, 'owed' => $owed, 'held' => $held, 'short' => max(0, round($owed - $held, 2))];
        });
    }

    /** @return Collection<int, SavingsAccount> Compulsory savings of clients whose loan is paid. */
    public function toGiveBack(int $institutionId): Collection
    {
        return SavingsAccount::where('institution_id', $institutionId)->where('status', 'Active')->where('balance', '>', 0)->whereHas('product', fn ($query) => $query->where('is_compulsory', true))
            ->whereIn('client_id', Loan::where('institution_id', $institutionId)->where('status', 'Paid')->select('client_id'))
            ->whereNotIn('client_id', Loan::where('institution_id', $institutionId)->whereIn('status', ['Applied', 'Under_Review', 'Approved', 'Disbursed', 'Active'])->select('client_id'))->with('client')->get();
    }

    /** What is in deposits for a set time and is still open. */
    public function inDeposits(): float
    {
        return (float) FixedDeposit::whereIn('status', ['Active', 'Matured'])->sum('principal_amount') + (float) RecurringDeposit::sum('balance');
    }

    /** @return list<int> */
    private function accounts(int $institutionId): array
    {
        $own = SavingsProduct::where('institution_id', $institutionId)->whereNotNull('coa_liability')->pluck('coa_liability');

        return Coa::where('institution_id', $institutionId)->where(fn ($query) => $query->whereIn('code', self::SHORT_TERM)->orWhereIn('id', $own))->pluck('id')->all();
    }
}

<?php

namespace App\Services;

use App\Models\BankAccount;
use App\Models\Coa;
use App\Models\LoanProduct;
use App\Models\SavingsProduct;
use Illuminate\Support\Collection;

/**
 * Accounts whose balance is the sum of loans, savings or other records. An entry by hand would make the books say
 * something else than the records, so they move only through the work itself.
 */
class ControlAccounts
{
    private const CODES = [
        '1500', '1510', '1520', '1521', '1522', '1523', '1530', '1540', '1560', '1570', '1580', '1590', '1950', '1970', '1990',
        '2000', '2100', '2200', '2310', '2350', '2380', '2390', '2400', '2450', '2510', '2520', '2530', '2540', '2550', '2560', '2650', '2660', '2670', '2680',
        '2700', '2710', '2720', '2730', '2800', '2850', '2860', '2870', '2880',
    ];

    /** @return list<int> */
    public function ids(int $institutionId): array
    {
        $ofProducts = $this->ofProducts($institutionId);

        return $this->accounts($institutionId)->filter(fn (Coa $coa) => ! ($coa->by_hand ?? ! (in_array((string) $coa->code, self::CODES, true) || $ofProducts->has($coa->id))))->pluck('id')->all();
    }

    /**
     * @param  iterable<int|string>  $coaIds
     *
     * @throws \DomainException when one of them may not be written on by hand
     */
    public function ensureFree(int $institutionId, iterable $coaIds): void
    {
        $asked = collect($coaIds)->map(fn ($id) => (int) $id)->unique();
        $closed = $this->accounts($institutionId)->whereIn('id', $asked);
        if ($off = $closed->firstWhere('is_active', false)) {
            throw new \DomainException("{$off->code} {$off->name} is switched off. Choose another account.");
        }
        $kept = $closed->whereIn('id', $this->ids($institutionId))->first();
        if ($kept) {
            throw new \DomainException("{$kept->code} {$kept->name} follows its own records, such as loans, savings or bills. Do the work there, and the books follow.");
        }
    }

    /** Whether the system posts to it by itself, so that switching it off would stop the work. */
    public function isUsedBySystem(Coa $coa): bool
    {
        $codes = array_filter((new \ReflectionClass(JournalPoster::class))->getConstants(), fn ($value) => is_string($value) && preg_match('/^\d{4}$/', $value));

        return in_array((string) $coa->code, $codes, true) || $this->ofProducts((int) $coa->institution_id)->has($coa->id)
            || BankAccount::withoutGlobalScopes()->where('coa_id', $coa->id)->where('status', 'Active')->exists();
    }

    /** @return Collection<int, Coa> */
    private function accounts(int $institutionId): Collection
    {
        return Coa::withoutGlobalScopes()->where('institution_id', $institutionId)->get(['id', 'code', 'name', 'by_hand', 'is_active'])->toBase();
    }

    /** @return Collection<int, int> */
    private function ofProducts(int $institutionId): Collection
    {
        return LoanProduct::withoutGlobalScopes()->where('institution_id', $institutionId)->whereNotNull('coa_loan_receivable')->pluck('coa_loan_receivable')
            ->merge(SavingsProduct::withoutGlobalScopes()->where('institution_id', $institutionId)->whereNotNull('coa_liability')->pluck('coa_liability'))->map(fn ($id) => (int) $id)->flip();
    }
}

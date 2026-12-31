<?php

namespace App\Services;

use App\Models\FixedDeposit;
use App\Models\RecurringDeposit;
use App\Models\RecurringDepositInstallment;
use App\Models\SavingsTransaction;

/** The number a bank or a phone company gives a payment. Each may be used for savings and deposits once. */
class SavingsReferences
{
    private const FROM_OUTSIDE = ['Bank', 'Mobile_Money'];

    /** @return string|null The number as it is kept, or null when the money did not come through a bank or a phone. */
    public static function take(int $institutionId, ?string $method, ?string $reference): ?string
    {
        $reference = mb_strtoupper(trim((string) $reference));
        if ($reference === '' || ! in_array($method, self::FROM_OUTSIDE, true)) {
            return null;
        }
        $where = self::whereUsed($institutionId, $reference);
        if ($where !== null) {
            throw new \DomainException("Reference {$reference} was already used on {$where}.");
        }

        return $reference;
    }

    private static function whereUsed(int $institutionId, string $reference): ?string
    {
        $movement = SavingsTransaction::withoutGlobalScopes()->where('payer_reference', $reference)->whereNull('reversed_at')
            ->whereHas('account', fn ($query) => $query->withoutGlobalScopes()->where('institution_id', $institutionId))->with(['account' => fn ($query) => $query->withoutGlobalScopes()])->first();
        if ($movement) {
            return $movement->account->account_no.', '.$movement->reference.' of TZS '.number_format((float) $movement->amount);
        }
        $fixed = FixedDeposit::withoutGlobalScopes()->where('institution_id', $institutionId)->where('status', '!=', 'Cancelled')->where(fn ($query) => $query->where('payer_reference', $reference)->orWhere('paid_reference', $reference))->first();
        if ($fixed) {
            return 'deposit '.$fixed->deposit_no;
        }
        $recurring = RecurringDeposit::withoutGlobalScopes()->where('institution_id', $institutionId)->where(fn ($query) => $query->where('paid_reference', $reference)
            ->orWhereIn('id', RecurringDepositInstallment::where('payer_reference', $reference)->select('recurring_deposit_id')))->first();

        return $recurring ? 'deposit '.$recurring->deposit_no : null;
    }
}

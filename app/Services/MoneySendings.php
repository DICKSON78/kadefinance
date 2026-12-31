<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\JournalEntryLine;
use App\Models\Loan;
use App\Models\LoanAdjustment;
use App\Models\MoneySending;
use App\Models\User;
use App\Support\MoneyPlaces;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Follows the money of a loan from our account to the account of the borrower, until somebody confirms it arrived. */
class MoneySendings
{
    public function __construct(private readonly MoneyAccounts $accounts) {}

    /**
     * Where the form says the money goes. What the form leaves out is taken from the application.
     *
     * @return array<string, ?string>
     */
    public function placeFrom(Request $request, Loan $loan, string $method): array
    {
        if ($method !== 'Cash' && $loan->payout_method === $method) {
            foreach (['payout_provider', 'payout_account', 'payout_name'] as $field) {
                $request->mergeIfMissing([$field => $loan->{$field}]);
            }
        }
        $request->validate([
            ...MoneyPlaces::rules('payment_method', $method),
            // The gateway gets a number of ours, so nobody has to type one.
            'payout_reference' => ['nullable', ...($request->boolean('through_gateway') ? [] : ['required_if:payment_method,Bank,Mobile_Money']), 'string', 'max:100'],
            'payout_note' => ['nullable', 'string', 'max:255'],
        ], [], MoneyPlaces::labels());
        if ($method === GoodsLoans::LATER) {
            return [];
        }
        $place = $request->only(['payout_provider', 'payout_account', 'payout_name', 'payout_reference', 'payout_note']);
        $doubts = $this->doubts($loan, $method, $place);
        if ($doubts && blank($place['payout_note'] ?? null)) {
            throw ValidationException::withMessages(['payout_note' => implode(' ', $doubts).' Write why, so that it can be followed up.']);
        }

        return $place;
    }

    /**
     * What has to be explained in writing before money is sent there.
     *
     * @param  array{payout_provider?: ?string, payout_account?: ?string}  $place
     * @return list<string>
     */
    public function doubts(Loan $loan, string $method, array $place): array
    {
        if ($method === 'Cash') {
            return $loan->payout_method && $loan->payout_method !== 'Cash' ? ['The application asked for '.MoneyPlaces::METHODS[$loan->payout_method].', not cash.'] : [];
        }
        $account = MoneyPlaces::account($method, $place['payout_account'] ?? null);
        $doubts = [];
        $own = $loan->vendor;
        $isSeller = $own && $own->payout_method === $method && $own->payout_provider === ($place['payout_provider'] ?? null) && MoneyPlaces::account($method, $own->payout_account) === $account;
        if (filled($loan->payout_account) && ($loan->payout_method !== $method || $loan->payout_provider !== ($place['payout_provider'] ?? null) || MoneyPlaces::account($method, $loan->payout_account) !== $account)) {
            $doubts[] = 'This is not the account written on the application.';
        }
        $others = MoneySending::withoutGlobalScopes()->where('institution_id', $loan->institution_id)->where('method', $method)->where('provider', $place['payout_provider'] ?? null)->where('account_no', $account)
            ->where('client_id', '!=', $loan->client_id)->where('status', '!=', MoneySending::TAKEN_BACK)->distinct()->count('client_id');
        // The seller of goods is paid for many borrowers.
        if ($others > 0 && ! $isSeller) {
            $doubts[] = 'This account already received loans of '.($others === 1 ? 'another client.' : $others.' other clients.');
        }

        return $doubts;
    }

    public function ensureNewReference(int $institutionId, ?string $reference): void
    {
        $known = $reference ? MoneySending::withoutGlobalScopes()->where('institution_id', $institutionId)->where('reference', $reference)->where('status', '!=', MoneySending::TAKEN_BACK)->with(['loan' => fn ($query) => $query->withoutGlobalScopes()])->first() : null;
        if ($known) {
            throw new \DomainException('Reference '.$reference.' was already used for '.$known->loan?->loan_no.'.');
        }
    }

    /** @param  array{payout_provider?: ?string, payout_account?: ?string, payout_name?: ?string, payout_reference?: ?string, payout_note?: ?string}  $place */
    public function record(Loan $loan, Carbon $date, float $amount, string $method, array $place, int $userId, ?LoanAdjustment $part = null): ?MoneySending
    {
        if ($amount <= 0) {
            return null;
        }
        $reference = filled($place['payout_reference'] ?? null) ? mb_strtoupper(trim($place['payout_reference'])) : null;
        $this->ensureNewReference($loan->institution_id, $reference);
        $far = $method !== 'Cash';

        return MoneySending::create([
            'institution_id' => $loan->institution_id, 'branch_id' => $loan->branch_id, 'loan_id' => $loan->id, 'client_id' => $loan->client_id, 'vendor_id' => $loan->vendor_id, 'loan_adjustment_id' => $part?->id,
            'coa_id' => $this->leftFrom($loan, $part), 'sent_on' => $date->toDateString(), 'amount' => $amount, 'method' => $method,
            'provider' => $far ? $place['payout_provider'] ?? $loan->payout_provider : null,
            'account_no' => $far ? (MoneyPlaces::account($method, $place['payout_account'] ?? $loan->payout_account) ?: null) : null,
            'account_name' => $far ? $place['payout_name'] ?? $loan->payout_name : null,
            'reference' => $reference, 'note' => $place['payout_note'] ?? null, 'sent_by' => $userId,
            // Cash is counted into the hand of the borrower, who signs for it there.
            ...($far ? [] : ['status' => MoneySending::RECEIVED, 'settled_at' => now(), 'settled_by' => $userId, 'settled_note' => 'Paid in cash']),
        ]);
    }

    /** The account of ours that the journal of the payout took the money from. */
    private function leftFrom(Loan $loan, ?LoanAdjustment $part): ?int
    {
        return JournalEntryLine::withoutGlobalScopes()->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_id')
            ->where('journal_entries.reference_type', $part ? 'loan_adjustment' : 'loan_disbursement')->where('journal_entries.reference_id', $part?->id ?? $loan->id)
            ->whereIn('journal_entry_lines.coa_id', $this->accounts->coaIds($loan->institution_id))->where('journal_entry_lines.credit', '>', 0)
            ->orderByDesc('journal_entries.id')->value('journal_entry_lines.coa_id');
    }

    public function settle(MoneySending $sending, bool $arrived, ?string $note, User $by): void
    {
        DB::transaction(function () use ($sending, $arrived, $note, $by): void {
            $sending = MoneySending::whereKey($sending->id)->lockForUpdate()->firstOrFail();
            if (! in_array($sending->status, [MoneySending::SENT, MoneySending::NOT_RECEIVED], true)) {
                throw new \DomainException('This was already settled.');
            }
            if ($sending->sent_by === $by->id) {
                throw new \DomainException('Somebody else has to ask whoever received it. You sent this money yourself.');
            }
            $sending->update(['status' => $arrived ? MoneySending::RECEIVED : MoneySending::NOT_RECEIVED, 'settled_by' => $by->id, 'settled_at' => now(), 'settled_note' => $note]);
            AuditLog::record($arrived ? 'CONFIRM' : 'ALERT', $sending, $sending->loan?->loan_no, 'TZS '.number_format($sending->amount).' to '.$sending->place().' '.MoneyPlaces::hidden($sending->account_no).($arrived ? ' was received' : ' did not arrive').($note ? ': '.$note : ''));
        });
    }

    public function takeBack(Loan $loan, ?LoanAdjustment $part = null): void
    {
        MoneySending::where('loan_id', $loan->id)->where('loan_adjustment_id', $part?->id)->where('status', '!=', MoneySending::TAKEN_BACK)->update(['status' => MoneySending::TAKEN_BACK]);
    }
}

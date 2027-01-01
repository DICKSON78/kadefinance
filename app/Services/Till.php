<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Coa;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\LoanProduct;
use App\Models\SavingsProduct;
use App\Models\TillMovement;
use App\Models\TillSession;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * A cashier's drawer. What should be in it is read from the posted journals of that
 * cashier, so a payment, a withdrawal, an expense or a reversal all count by themselves.
 */
class Till
{
    /** Reversal journals and what they undo. */
    private const REVERSALS = [
        'loan_repayment_reversal' => ['loan_repayment'],
        'branch_transfer_back' => ['branch_transfer_out'],
        'loan_recovery_reversal' => ['loan_recovery'],
        'collateral_sale_reversal' => ['collateral_sale'],
        'client_refund_reversal' => ['client_refund'],
        'referral_reward_reversal' => ['referral_reward'],
        'loan_disbursement_reversal' => ['loan_disbursement'],
        'loan_adjustment_reversal' => ['loan_adjustment'],
        'originator_payment_reversal' => ['originator_payment'],
        'share_movement_reversal' => ['share_movement'],
        'savings_reversal' => ['savings_deposit', 'savings_withdrawal'],
        'fixed_deposit_open_reversal' => ['fixed_deposit_open'],
        'recurring_deposit_payment_reversal' => ['recurring_deposit_payment'],
        'expense_reversal' => ['expense'],
        'vicoba_meeting_reversal' => ['vicoba_meeting'],
        'ins_receipt_reversal' => ['ins_receipt'],
    ];

    public function __construct(private JournalPoster $journals) {}

    public function open(User $user, float $amount): TillSession
    {
        return DB::transaction(function () use ($user, $amount): TillSession {
            User::whereKey($user->id)->lockForUpdate()->first();

            if (TillSession::openFor($user)) {
                throw new \DomainException('Your till is already open.');
            }

            return TillSession::create([
                'institution_id' => $user->institution_id, 'branch_id' => $user->branch_id, 'user_id' => $user->id,
                'opened_at' => now(), 'opening_amount' => $amount,
                'after_journal_id' => (int) JournalEntry::withoutGlobalScopes()->max('id'),
            ]);
        });
    }

    /** Close the drawer. A shortage or surplus needs a reason and goes to the books at once. */
    public function close(TillSession $session, float $counted, ?string $note): TillSession
    {
        return DB::transaction(function () use ($session, $counted, $note): TillSession {
            $session = TillSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($session->closed_at) {
                throw new \DomainException('This till is already closed.');
            }

            $session->last_journal_id = (int) JournalEntry::withoutGlobalScopes()->max('id');
            $expected = $this->expected($session);
            $difference = round($counted - $expected, 2);
            if ($difference != 0 && blank($note)) {
                throw new \DomainException('The till should hold TZS '.number_format($expected).', so the count is '.($difference < 0 ? 'short' : 'over').' by TZS '.number_format(abs($difference)).'. Count again, or write the reason.');
            }

            $session->fill([
                'closed_at' => now(), 'expected_amount' => $expected, 'counted_amount' => $counted,
                'difference' => $difference, 'note' => $note,
            ])->save();
            $this->journals->post($this->journals->tillDifference($session));
            AuditLog::record('CLOSE', $session, $session->user->name, 'Till closed with TZS '.number_format($counted).($difference != 0 ? ', difference TZS '.number_format($difference) : ''));

            return $session;
        });
    }

    /**
     * More cash from the safe into an open drawer (above zero), or back to the safe (below zero).
     * Both are cash in hand of the branch, so the books do not change.
     */
    public function moveCash(TillSession $session, float $amount, ?string $note, User $by): TillMovement
    {
        return DB::transaction(function () use ($session, $amount, $note, $by): TillMovement {
            $session = TillSession::whereKey($session->id)->lockForUpdate()->firstOrFail();
            if ($session->closed_at) {
                throw new \DomainException('This till is already closed.');
            }
            if ($amount < 0 && -$amount > $this->expected($session)) {
                throw new \DomainException('The till holds only TZS '.number_format($this->expected($session)).'.');
            }
            $movement = $session->safeMovements()->create(['institution_id' => $session->institution_id, 'amount' => $amount, 'note' => $note, 'created_by' => $by->id]);
            AuditLog::record('UPDATE', $session, $session->user->name, 'TZS '.number_format(abs($amount)).($amount > 0 ? ' from the safe to the till' : ' from the till to the safe'));

            return $movement;
        });
    }

    public function expected(TillSession $session): float
    {
        $sum = $this->movements($session)->toBase()->selectRaw('COALESCE(SUM(debit), 0) - COALESCE(SUM(credit), 0) as cash')->value('cash');

        return round($session->opening_amount + (float) $sum + (float) $session->safeMovements()->sum('amount'), 2);
    }

    /** @return Builder<JournalEntryLine> Every line that put cash in or took it out. */
    public function movements(TillSession $session): Builder
    {
        return JournalEntryLine::query()->whereIn('coa_id', $this->cashAccounts($session->institution_id))
            ->whereHas('journal', fn (Builder $entry) => $entry->where('status', 'Posted')
                ->where(fn (Builder $by) => $this->madeBy($by, $session->user_id))
                ->where('id', '>', $session->after_journal_id)
                ->when($session->last_journal_id, fn (Builder $entry) => $entry->where('id', '<=', $session->last_journal_id)));
    }

    /** The user's own entries, and the reversals of them: whoever approves a reversal, the money leaves the drawer it came into. */
    private function madeBy(Builder $entry, int $userId): void
    {
        $entry->where(fn (Builder $own) => $own->where('journal_entries.created_by', $userId)
            ->where(fn (Builder $type) => $type->whereNull('journal_entries.reference_type')->orWhereNotIn('journal_entries.reference_type', array_keys(self::REVERSALS))));

        foreach (self::REVERSALS as $reversal => $originals) {
            $entry->orWhere(fn (Builder $undone) => $undone->where('journal_entries.reference_type', $reversal)
                ->whereExists(fn ($query) => $query->from('journal_entries as original')->whereColumn('original.reference_id', 'journal_entries.reference_id')
                    ->whereIn('original.reference_type', $originals)->where('original.created_by', $userId)));
        }
    }

    /** @return list<int> Cash in hand, and the cash accounts some products have of their own. */
    public function cashAccounts(int $institutionId): array
    {
        $own = LoanProduct::withoutGlobalScopes()->where('institution_id', $institutionId)->whereNotNull('coa_cash_account')->pluck('coa_cash_account')
            ->merge(SavingsProduct::withoutGlobalScopes()->where('institution_id', $institutionId)->whereNotNull('coa_cash_account')->pluck('coa_cash_account'));

        return Coa::withoutGlobalScopes()->where('institution_id', $institutionId)
            ->where(fn ($query) => $query->where('code', JournalPoster::CASH)->orWhereIn('id', $own))->pluck('id')->all();
    }
}

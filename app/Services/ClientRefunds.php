<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ClientRefund;
use App\Models\CollateralSale;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\SavingsAccount;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Money a borrower paid above what was owed, and what a sale of collateral left over. It is a debt of ours until it is given back. */
class ClientRefunds
{
    public function __construct(private readonly JournalPoster $journals) {}

    public function owed(Loan $loan): float
    {
        return $this->owedOn([$loan->id])[$loan->id] ?? 0.0;
    }

    /**
     * Loans on which we owe the borrower, largest first, then deposits and unused insurance of loans that are over.
     *
     * @return Collection<int, array{loan: Loan, owed: float, kind: string}>
     */
    public function waiting(): Collection
    {
        $over = 'loan_repayments.amount - loan_repayments.principal - loan_repayments.interest - loan_repayments.fees - loan_repayments.penalty';
        $ids = LoanRepayment::whereNull('reversed_at')->whereRaw("{$over} >= 1")->pluck('loan_id')
            ->merge(CollateralSale::whereNull('reversed_at')->where('surplus', '>', 0)->pluck('loan_id'))->unique()->values();
        $owed = collect($this->owedOn($ids->all()))->filter(fn (float $amount) => $amount > 0);

        return Loan::with('client')->whereKey($owed->keys())->get()->map(fn (Loan $loan): array => ['loan' => $loan, 'owed' => $owed[$loan->id], 'kind' => ''])->sortByDesc('owed')->values()->toBase()
            ->concat(Loan::with('client')->where('status', 'Paid')->where('security_deposit', '>', 0)->get()->map(fn (Loan $loan): array => ['loan' => $loan, 'owed' => $this->depositDue($loan), 'kind' => 'deposit'])->filter(fn (array $row) => $row['owed'] > 0))
            ->concat(Loan::with('client')->where('status', 'Paid')->where('insurance_choice', LoanCover::OURS)->where('insurance_fee', '>', 0)->whereColumn('closed_date', '<', 'maturity_date')->get()
                ->map(fn (Loan $loan): array => ['loan' => $loan, 'owed' => app(LoanCover::class)->unused($loan), 'kind' => 'insurance'])->filter(fn (array $row) => $row['owed'] > 0))->values();
    }

    /** The deposit goes back once the loan is over. */
    public function depositDue(Loan $loan): float
    {
        return $loan->status === 'Paid' ? app(LoanCare::class)->deposit($loan) : 0.0;
    }

    /**
     * @param  list<int>  $loanIds
     * @return array<int, float>
     */
    private function owedOn(array $loanIds): array
    {
        $over = 'amount - principal - interest - fees - penalty';
        // Less than a shilling is only the rounding of the last payment.
        $paid = LoanRepayment::withoutGlobalScopes()->whereIn('loan_id', $loanIds)->whereNull('reversed_at')->whereRaw("{$over} >= 1")->groupBy('loan_id')->selectRaw("loan_id, SUM({$over}) as total")->pluck('total', 'loan_id');
        $sold = CollateralSale::withoutGlobalScopes()->whereIn('loan_id', $loanIds)->whereNull('reversed_at')->groupBy('loan_id')->selectRaw('loan_id, SUM(surplus) as total')->pluck('total', 'loan_id');
        $back = ClientRefund::withoutGlobalScopes()->where('from_deposit', false)->where('from_insurance', false)->whereIn('loan_id', $loanIds)->whereNull('reversed_at')->groupBy('loan_id')->selectRaw('loan_id, SUM(amount) as total')->pluck('total', 'loan_id');

        return collect($loanIds)->mapWithKeys(fn (int $id) => [$id => round((float) ($paid[$id] ?? 0) + (float) ($sold[$id] ?? 0) - (float) ($back[$id] ?? 0), 2)])->all();
    }

    /** @param  array{amount: float|string, paid_on: string, payment_method: string, reference?: string|null, savings_account_id?: int|string|null}  $data */
    public function pay(Loan $loan, array $data, int $userId): ClientRefund
    {
        return DB::transaction(function () use ($loan, $data, $userId): ClientRefund {
            Loan::whereKey($loan->id)->lockForUpdate()->first();
            $amount = round((float) $data['amount'], 2);
            $fromDeposit = (bool) ($data['from_deposit'] ?? false);
            $fromInsurance = ! $fromDeposit && ($data['from_insurance'] ?? false);
            $owed = match (true) {
                $fromDeposit => $this->depositDue($loan), $fromInsurance => app(LoanCover::class)->unused($loan->refresh()), default => max(0, $this->owed($loan)),
            };
            if ($amount > $owed) {
                throw new \DomainException('Only TZS '.number_format($owed, 2).' belongs to the borrower.');
            }
            $savings = null;
            if ($data['payment_method'] === JournalPoster::FROM_SAVINGS) {
                $account = SavingsAccount::where('client_id', $loan->client_id)->where('status', 'Active')->find($data['savings_account_id'] ?? null) ?? throw new \DomainException('Choose a savings account of the borrower.');
                $savings = app(SavingsService::class)->addRefund($account, $amount, ($fromDeposit ? 'Deposit of loan ' : ($fromInsurance ? 'Unused insurance of loan ' : 'Paid above loan ')).$loan->loan_no, $userId);
            }
            $refund = ClientRefund::create([
                'institution_id' => $loan->institution_id, 'loan_id' => $loan->id, 'amount' => $amount, 'from_deposit' => $fromDeposit, 'from_insurance' => $fromInsurance,
                // The insurer gives up the same share of its premium.
                'premium_part' => $fromInsurance ? round($amount * (float) $loan->insurance_premium / (float) $loan->insurance_fee, 2) : 0,
                'paid_on' => $data['paid_on'], 'payment_method' => $data['payment_method'], 'reference' => $data['reference'] ?? null,
                'savings_transaction_id' => $savings?->id, 'created_by' => $userId,
            ]);
            $journal = $this->journals->post($this->journals->clientRefund($loan, $refund));
            $savings?->update(['journal_id' => $journal?->id]);
            AuditLog::record('REFUND', $loan, $loan->loan_no, 'Gave back TZS '.number_format($amount).' to the borrower');

            return $refund;
        });
    }

    public function reverse(ClientRefund $refund, string $reason, int $userId): void
    {
        DB::transaction(function () use ($refund, $reason, $userId): void {
            $refund = ClientRefund::whereKey($refund->id)->lockForUpdate()->firstOrFail();
            if ($refund->reversed_at) {
                throw new \DomainException('This has already been reversed.');
            }
            if ($refund->savingsTransaction) {
                app(SavingsService::class)->takeRefundBack($refund->savingsTransaction, $reason, $userId);
            }
            $refund->update(['reversed_at' => now(), 'reversal_reason' => $reason]);
            if ($journal = $this->journals->existing('client_refund', $refund->id)) {
                $this->journals->post($this->journals->reversal($journal, 'client_refund_reversal', $refund->id, $reason, $userId));
            }
            AuditLog::record('REVERSE', $refund->loan, $refund->loan->loan_no, 'Reversed the TZS '.number_format((float) $refund->amount).' given back: '.$reason);
        });
    }
}

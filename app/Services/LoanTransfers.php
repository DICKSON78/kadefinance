<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\FundingPartner;
use App\Models\Loan;
use App\Models\LoanAdjustment;
use App\Models\LoanTransfer;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Sells running loans to an investor and buys them back. The borrower notices nothing: they go on paying us,
 * and from the day of the sale the investor's part of each payment is owed to the investor. The idea is Apache Fineract's.
 *
 * The sale is an event of the loan like a payment is, so nothing recorded before it can be undone behind the
 * investor's back. The price goes to the investor's running account (see Partners).
 */
class LoanTransfers
{
    private const RUNNING = ['Disbursed', 'Active'];

    public function __construct(private readonly RepaymentService $repayments, private readonly JournalPoster $journals) {}

    /** @return Builder<Loan> Loans that are all ours, running, and not already promised to somebody. */
    public function sellable(): Builder
    {
        return Loan::query()->whereIn('status', self::RUNNING)->whereNull('funding_partner_id')->whereHas('schedules')
            ->whereDoesntHave('payouts', fn (Builder $query) => $query->whereNull('paid_on'))
            ->whereNotIn('id', LoanTransfer::withoutGlobalScopes()->where('status', LoanTransfer::WAITING)->select('loan_id'));
    }

    /** @param  array{share_percent: float|string, interest_percent: float|string, fee_percent: float|string, price_percent: float|string, sells_on: string}  $terms */
    public function sell(Loan $loan, FundingPartner $partner, array $terms, int $userId): LoanTransfer
    {
        return DB::transaction(function () use ($loan, $partner, $terms, $userId): LoanTransfer {
            $loan = Loan::whereKey($loan->id)->lockForUpdate()->firstOrFail();
            if ($problem = $this->problem($loan) ?? ($this->isPromised($loan) ? 'is already promised to an investor' : null)) {
                throw new \DomainException("Loan {$loan->loan_no} {$problem}.");
            }
            if (! $partner->is_active) {
                throw new \DomainException($partner->name.' is stopped, so nothing new can be sold to it.');
            }
            $transfer = LoanTransfer::create([...$terms, 'institution_id' => $loan->institution_id, 'loan_id' => $loan->id, 'funding_partner_id' => $partner->id, 'status' => LoanTransfer::WAITING, 'created_by' => $userId]);
            if ($transfer->sells_on->lte(today())) {
                $this->settleSale($transfer, $loan);
            } else {
                AuditLog::record('SELL', $loan, $loan->loan_no, 'To be sold to '.$partner->name.' on '.$transfer->sells_on->format('d M Y'));
            }

            return $transfer;
        });
    }

    /** Agrees that the loan comes back; today at once, else on its day. */
    public function buyBack(LoanTransfer $transfer, string $on, float $pricePercent, int $userId): void
    {
        DB::transaction(function () use ($transfer, $on, $pricePercent, $userId): void {
            [$transfer, $loan] = $this->lock($transfer);
            if ($transfer->status !== LoanTransfer::SOLD) {
                throw new \DomainException('Only a loan that is sold can be bought back.');
            }
            $this->ensureRunning($loan);
            $transfer->update(['status' => LoanTransfer::RETURNING, 'returns_on' => $on, 'return_price_percent' => $pricePercent, 'returned_by' => $userId, 'note' => null]);
            if ($transfer->returns_on->lte(today())) {
                $this->settleReturn($transfer, $loan);
            } else {
                AuditLog::record('BUY_BACK', $loan, $loan->loan_no, 'To be bought back from '.$transfer->partner->name.' on '.$transfer->returns_on->format('d M Y'));
            }
        });
    }

    /** Calls off what was agreed for a later day. */
    public function callOff(LoanTransfer $transfer): void
    {
        DB::transaction(function () use ($transfer): void {
            [$transfer, $loan] = $this->lock($transfer);
            $transfer->update(match ($transfer->status) {
                LoanTransfer::WAITING => ['status' => LoanTransfer::CANCELLED],
                LoanTransfer::RETURNING => ['status' => LoanTransfer::SOLD, 'returns_on' => null, 'return_price_percent' => null, 'returned_by' => null],
                default => throw new \DomainException('This was already carried out. A sold loan is bought back instead.'),
            });
            AuditLog::record('CALL_OFF', $loan, $loan->loan_no, ($transfer->status === LoanTransfer::SOLD ? 'The buy-back from ' : 'The sale to ').$transfer->partner->name.' was called off');
        });
    }

    /** @return Builder<LoanTransfer> Whose day has come. */
    public function due(\DateTimeInterface $on): Builder
    {
        $day = CarbonImmutable::instance($on)->toDateString();

        return LoanTransfer::withoutGlobalScopes()->where(fn (Builder $query) => $query
            ->where(fn (Builder $sale) => $sale->where('status', LoanTransfer::WAITING)->whereDate('sells_on', '<=', $day))
            ->orWhere(fn (Builder $return) => $return->where('status', LoanTransfer::RETURNING)->whereDate('returns_on', '<=', $day)));
    }

    /** Carries out what was agreed. When the loan ended meanwhile, it does not go through and says why. */
    public function carryOut(LoanTransfer $transfer): void
    {
        DB::transaction(function () use ($transfer): void {
            [$transfer, $loan] = $this->lock($transfer);
            if ($transfer->status === LoanTransfer::WAITING) {
                if ($problem = $this->problem($loan)) {
                    $transfer->update(['status' => LoanTransfer::FAILED, 'note' => 'The loan '.$problem]);
                    app(Alerts::class)->saleFailed($transfer);

                    return;
                }
                $this->settleSale($transfer, $loan);
            } elseif ($transfer->status === LoanTransfer::RETURNING) {
                if (! in_array($loan->status, self::RUNNING, true)) {
                    $transfer->update(['status' => LoanTransfer::SOLD, 'returns_on' => null, 'return_price_percent' => null, 'note' => 'It did not come back: the loan had ended']);
                    app(Alerts::class)->saleFailed($transfer);

                    return;
                }
                $this->settleReturn($transfer, $loan);
            }
        });
    }

    private function settleSale(LoanTransfer $transfer, Loan $loan): void
    {
        $partner = $transfer->partner;
        $change = $this->mark($loan, LoanAdjustment::SOLD, 'To '.$partner->name, (int) $transfer->created_by);
        $loan->refresh()->update(['funding_partner_id' => $partner->id, 'partner_share' => $transfer->share_percent, 'partner_interest_share' => $transfer->interest_percent, 'partner_fee_share' => $transfer->fee_percent]);
        $principal = $loan->partnerPrincipal((float) $loan->outstanding_principal);
        $transfer->update(['status' => LoanTransfer::SOLD, 'sells_on' => today()->toDateString(), 'principal' => $principal, 'price' => round($principal * $transfer->price_percent / 100, 2), 'sale_adjustment_id' => $change->id]);
        $this->journals->post($this->journals->loanSold($loan, $transfer));
        AuditLog::record('SELL', $loan, $loan->loan_no, $transfer->share_percent.'% sold to '.$partner->name.' for TZS '.number_format($transfer->price));
    }

    private function settleReturn(LoanTransfer $transfer, Loan $loan): void
    {
        $change = $this->mark($loan, LoanAdjustment::BOUGHT_BACK, 'From '.$transfer->partner->name, (int) $transfer->returned_by);
        $loan->refresh();
        $principal = $loan->partnerPrincipal((float) $loan->outstanding_principal);
        $transfer->update(['status' => LoanTransfer::RETURNED, 'returns_on' => today()->toDateString(), 'return_principal' => $principal, 'return_price' => round($principal * $transfer->return_price_percent / 100, 2), 'return_adjustment_id' => $change->id]);
        $loan->update(['funding_partner_id' => null, 'partner_share' => 0, 'partner_interest_share' => 0, 'partner_fee_share' => 0]);
        $this->journals->post($this->journals->loanBoughtBack($loan, $transfer));
        AuditLog::record('BUY_BACK', $loan, $loan->loan_no, 'Bought back from '.$transfer->partner->name.' for TZS '.number_format($transfer->return_price));
    }

    private function mark(Loan $loan, string $kind, string $reason, int $userId): LoanAdjustment
    {
        return $this->repayments->adjust($loan, new LoanAdjustment(['kind' => $kind, 'happened_on' => today()->toDateString(), 'amount' => 0, 'reason' => $reason]), $userId);
    }

    /** @return array{LoanTransfer, Loan} The loan first, as everything else that touches it does. */
    private function lock(LoanTransfer $transfer): array
    {
        $loan = Loan::withoutGlobalScopes()->whereKey($transfer->loan_id)->lockForUpdate()->firstOrFail();
        $transfer = LoanTransfer::withoutGlobalScopes()->whereKey($transfer->id)->lockForUpdate()->firstOrFail();

        return [$transfer->setRelation('partner', FundingPartner::withoutGlobalScopes()->findOrFail($transfer->funding_partner_id))->setRelation('loan', $loan), $loan];
    }

    private function ensureRunning(Loan $loan): void
    {
        if (! in_array($loan->status, self::RUNNING, true)) {
            throw new \DomainException("Loan {$loan->loan_no} is not running any more.");
        }
    }

    private function isPromised(Loan $loan): bool
    {
        return LoanTransfer::withoutGlobalScopes()->where('loan_id', $loan->id)->where('status', LoanTransfer::WAITING)->exists();
    }

    /** Why the loan cannot change hands; reads on after "The loan". */
    private function problem(Loan $loan): ?string
    {
        return match (true) {
            ! in_array($loan->status, self::RUNNING, true) => 'is not running',
            $loan->funding_partner_id !== null => 'already belongs in part to a partner',
            ! $loan->schedules()->exists() => 'has no installments',
            $loan->payouts()->withoutGlobalScopes()->whereNull('paid_on')->exists() => 'still has parts to pay out',
            default => null,
        };
    }
}

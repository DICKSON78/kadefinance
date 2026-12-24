<?php

namespace App\Services\Insurance;

use App\Models\Insurance\ClaimMovement;
use App\Models\Insurance\Closing;
use App\Models\Insurance\Receipt;
use App\Models\Insurance\Settlement;
use App\Models\Insurance\Transaction;
use App\Models\Insurance\Treaty;
use App\Services\JournalPoster;
use Illuminate\Support\Facades\Auth;

/** Writes the journals of an insurance company. Call it inside the transaction that records the movement. */
class Books
{
    public const PREMIUMS_RECEIVABLE = '1560';

    public const REINSURERS_CLAIMS = '1570';

    public const REINSURERS_UNEARNED = '1580';

    public const DEFERRED_COMMISSION = '1590';

    public const COMMISSION_PAYABLE = '2810';

    public const DUE_TO_REINSURERS = '2820';

    public const VAT_PAYABLE = '2830';

    public const LEVY_PAYABLE = '2840';

    public const UNEARNED_PREMIUM = '2850';

    public const OUTSTANDING_CLAIMS = '2860';

    public const IBNR = '2870';

    public const DEFERRED_CEDED_COMMISSION = '2880';

    public const WRITTEN_PREMIUM = '4800';

    public const CHANGE_IN_UNEARNED = '4810';

    public const PREMIUM_CEDED = '4820';

    public const CEDED_COMMISSION = '4830';

    public const CLAIMS_INCURRED = '7000';

    public const CLAIMS_REINSURED = '7010';

    public const RECOVERIES = '7020';

    public const CLAIMS_HANDLING = '7030';

    public const CHANGE_IN_IBNR = '7040';

    public const COMMISSION = '7100';

    public function __construct(private JournalPoster $poster) {}

    public function premium(Transaction $row): void
    {
        $label = "{$row->type}: {$row->policy->number()}, {$row->note_no}";
        $ceded = round((float) $row->cessions->sum('premium'), 2);
        $cededCommission = round((float) $row->cessions->sum('commission'), 2);

        $this->post('ins_premium', $row, $row->booked_on->toDateString(), $label, [
            [self::PREMIUMS_RECEIVABLE, $row->total, 'Premium charged to the insured'],
            [self::WRITTEN_PREMIUM, -$row->premium, 'Gross written premium'],
            [self::VAT_PAYABLE, -$row->vat, 'VAT on premium'],
            [self::LEVY_PAYABLE, -($row->levy + $row->stamp_duty), 'Levy and stamp duty'],
            [self::COMMISSION, $row->commission, 'Commission on premium'],
            [self::COMMISSION_PAYABLE, -$row->commission, 'Commission owed to the intermediary'],
            [self::PREMIUM_CEDED, $ceded, 'Premium handed to reinsurers'],
            [self::DUE_TO_REINSURERS, -($ceded - $cededCommission), 'Owed to reinsurers'],
            [self::CEDED_COMMISSION, -$cededCommission, 'Commission from reinsurers'],
        ]);
    }

    /** An excess of loss treaty is paid for once, not policy by policy. */
    public function treatyPremium(Treaty $treaty): void
    {
        $this->post('ins_treaty', $treaty, today()->toDateString(), "Excess of loss premium: {$treaty->name}", [
            [self::PREMIUM_CEDED, $treaty->premium, 'Premium of the treaty'],
            [self::DUE_TO_REINSURERS, -$treaty->premium, 'Owed to reinsurers'],
        ]);
    }

    public function receipt(Receipt $row): void
    {
        $this->post('ins_receipt', $row, $row->received_on->toDateString(), "Premium {$row->kind}: {$row->receipt_no}, {$row->policy->number()}", $this->receiptLines($row));
    }

    public function receiptReversal(Receipt $row): void
    {
        $lines = array_map(fn (array $line) => [$line[0], -$line[1], 'Reversed: '.$line[2]], $this->receiptLines($row));
        $this->post('ins_receipt_reversal', $row, today()->toDateString(), "Reversal of {$row->receipt_no}: {$row->reverse_reason}", $lines);
    }

    public function claim(ClaimMovement $row): void
    {
        $amount = (float) $row->amount;
        $lines = match ($row->type) {
            'Reserve' => [[self::CLAIMS_INCURRED, $amount, 'Money set aside for the claim'], [self::OUTSTANDING_CLAIMS, -$amount, 'Money set aside for the claim']],
            'Payment' => [[self::OUTSTANDING_CLAIMS, $amount, 'Claim paid'], [$this->cash($row->method), -$amount, 'Claim paid']],
            'Fee' => [[self::CLAIMS_HANDLING, $amount, 'Cost of handling the claim'], [$this->cash($row->method), -$amount, 'Cost of handling the claim']],
            'Recovery' => [[$this->cash($row->method), $amount, 'Salvage or recovery'], [self::RECOVERIES, -$amount, 'Salvage or recovery']],
        };
        $share = round((float) $row->cessions->sum('incurred'), 2);

        $this->post('ins_claim', $row, $row->moved_on->toDateString(), "Claim {$row->type}: {$row->claim->claim_no}", [
            ...$lines,
            [self::REINSURERS_CLAIMS, $share, "Reinsurers' part of the claim"],
            [self::CLAIMS_REINSURED, -$share, "Reinsurers' part of the claim"],
        ]);
    }

    public function settlement(Settlement $row): void
    {
        $amount = (float) $row->amount;
        $cash = $row->method ? $this->cash($row->method) : null;
        $who = $row->intermediary?->name ?? $row->reinsurer?->name;
        $lines = match ($row->type) {
            'Commission paid' => [
                [self::COMMISSION_PAYABLE, $amount, 'Commission paid'], [$cash, -($amount - $row->withholding), 'Commission paid'],
                [JournalPoster::TAX_PAYABLE, -$row->withholding, 'Tax held back from commission'],
            ],
            'Paid to reinsurer' => [[self::DUE_TO_REINSURERS, $amount, 'Paid to reinsurer'], [$cash, -$amount, 'Paid to reinsurer']],
            'Received from reinsurer' => [[$cash, $amount, 'Claims recovered'], [self::REINSURERS_CLAIMS, -$amount, 'Claims recovered']],
            'Set off' => [[self::DUE_TO_REINSURERS, $amount, 'Claims set off against premium'], [self::REINSURERS_CLAIMS, -$amount, 'Claims set off against premium']],
            'VAT paid' => [[self::VAT_PAYABLE, $amount, 'VAT paid'], [$cash, -$amount, 'VAT paid']],
            'Levy paid' => [[self::LEVY_PAYABLE, $amount, 'Levy and stamp duty paid'], [$cash, -$amount, 'Levy and stamp duty paid']],
        };

        $this->post('ins_settlement', $row, $row->settled_on->toDateString(), trim("{$row->type}: {$row->settlement_no} ".($who ?? '')), $lines);
    }

    /** Only the change since the last closing is posted. */
    public function closing(Closing $row, ?Closing $previous): void
    {
        $change = fn (string $column): float => round((float) $row->{$column} - (float) ($previous?->{$column} ?? 0), 2);
        $unearned = $change('unearned');
        $ceded = $change('ceded_unearned');
        $commission = $change('deferred_commission');
        $cededCommission = $change('deferred_ceded_commission');
        $ibnr = $change('ibnr');

        $this->post('ins_closing', $row, $row->closed_to->toDateString(), 'Insurance reserves at '.$row->closed_to->format('d M Y'), [
            [self::CHANGE_IN_UNEARNED, $unearned, 'Premium not earned yet'], [self::UNEARNED_PREMIUM, -$unearned, 'Premium not earned yet'],
            [self::REINSURERS_UNEARNED, $ceded, "Reinsurers' part of premium not earned"], [self::CHANGE_IN_UNEARNED, -$ceded, "Reinsurers' part of premium not earned"],
            [self::DEFERRED_COMMISSION, $commission, 'Commission for days ahead'], [self::COMMISSION, -$commission, 'Commission for days ahead'],
            [self::CEDED_COMMISSION, $cededCommission, 'Reinsurance commission for days ahead'], [self::DEFERRED_CEDED_COMMISSION, -$cededCommission, 'Reinsurance commission for days ahead'],
            [self::CHANGE_IN_IBNR, $ibnr, 'Losses not reported yet'], [self::IBNR, -$ibnr, 'Losses not reported yet'],
        ]);
    }

    /** @return list<array{string, float, string}> */
    private function receiptLines(Receipt $row): array
    {
        $amount = $row->signedAmount();
        $memo = $row->kind === 'Refund' ? 'Premium given back' : 'Premium received';

        return [[$this->cash($row->method), $amount, $memo], [self::PREMIUMS_RECEIVABLE, -$amount, $memo]];
    }

    private function cash(?string $method): string
    {
        return match ($method) {
            'Bank' => JournalPoster::BANK,
            'Mobile_Money' => JournalPoster::MOBILE_MONEY,
            default => JournalPoster::CASH,
        };
    }

    /**
     * @param  Transaction|Treaty|Receipt|ClaimMovement|Settlement|Closing  $row
     * @param  list<array{string, float|string, string}>  $lines  account, amount (debit above zero, credit below), memo
     */
    private function post(string $type, $row, string $date, string $description, array $lines): void
    {
        $this->poster->post([
            'type' => $type, 'id' => $row->id, 'institution_id' => $row->institution_id, 'branch_id' => $row->branch_id ?? null,
            'date' => $date, 'description' => $description, 'created_by' => Auth::id() ?? $row->created_by, 'loan_id' => null, 'client_id' => null,
            'lines' => array_map(fn (array $line) => [
                'account' => $line[0], 'debit' => round(max(0, (float) $line[1]), 2), 'credit' => round(max(0, -(float) $line[1]), 2), 'memo' => $line[2],
            ], $lines),
        ]);
    }
}

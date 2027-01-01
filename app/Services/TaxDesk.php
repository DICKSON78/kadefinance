<?php

namespace App\Services;

use App\Models\AccountingPeriod;
use App\Models\AuditLog;
use App\Models\Coa;
use App\Models\Institution;
use App\Models\JournalEntryLine;
use App\Models\TaxPayment;
use App\Models\WithheldTax;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** What is owed to the revenue authority month by month, when it is due, and what was handed over. */
class TaxDesk
{
    /** Tax => [name, account it waits in, day of the next month it is due]. */
    public const MONTHLY = [
        WithheldTax::INCOME => ['Withholding tax', JournalPoster::WITHHOLDING_TAX, 7],
        WithheldTax::VAT => ['VAT kept back from suppliers', JournalPoster::WITHHELD_VAT, 10],
        'vat' => ['VAT', JournalPoster::VAT_PAYABLE, 20],
        'excise' => ['Excise duty on fees', JournalPoster::EXCISE_PAYABLE, 25],
    ];

    public function __construct(private readonly JournalPoster $journals, private readonly Taxes $taxes, private readonly Statements $statements) {}

    public static function dueOn(string $tax, string $month): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('!Y-m', $month)->addMonth()->addDays(self::MONTHLY[$tax][2] - 1);
    }

    /** @return Collection<int, array{tax: string, name: string, month: string, amount: float, owed: float, output: float, due: CarbonImmutable}> The newest month first. */
    public function months(int $institutionId, string $tax): Collection
    {
        $rows = in_array($tax, [WithheldTax::INCOME, WithheldTax::VAT], true) ? $this->withheldMonths($institutionId, $tax) : $this->ledgerMonths($institutionId, $tax);

        return $rows->map(fn (array $row) => $row + ['tax' => $tax, 'name' => self::MONTHLY[$tax][0], 'due' => self::dueOn($tax, $row['month'])])->sortByDesc('month')->values();
    }

    /** @return Collection<int, array{month: string, amount: float, owed: float, output: float}> */
    private function withheldMonths(int $institutionId, string $tax): Collection
    {
        return WithheldTax::where('institution_id', $institutionId)->where('tax', $tax)->get(['withheld_on', 'amount', 'tax_payment_id'])->groupBy(fn (WithheldTax $row) => $row->withheld_on->format('Y-m'))
            ->map(fn (Collection $rows, string $month) => ['month' => $month, 'amount' => (float) $rows->sum('amount'), 'owed' => round((float) $rows->whereNull('tax_payment_id')->sum('amount'), 2), 'output' => 0.0])->values()->toBase();
    }

    /**
     * VAT in our fees less VAT that suppliers charged us. What is over in one month is taken into the next.
     *
     * @return Collection<int, array{month: string, amount: float, owed: float, output: float}>
     */
    private function ledgerMonths(int $institutionId, string $tax): Collection
    {
        $codes = [self::MONTHLY[$tax][1], ...($tax === 'vat' ? [JournalPoster::VAT_RECEIVABLE] : [])];
        $accounts = Coa::where('institution_id', $institutionId)->whereIn('code', $codes)->pluck('code', 'id');
        $lines = JournalEntryLine::withoutGlobalScopes()->toBase()->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_id')
            ->whereIn('coa_id', $accounts->keys())->where('journal_entries.status', 'Posted')->where(fn ($kind) => $kind->whereNull('reference_type')->orWhereNotIn('reference_type', ['tax_payment', 'tax_payment_reversal']))
            ->groupBy('journal_entries.entry_date', 'coa_id')->selectRaw('journal_entries.entry_date as day, coa_id, SUM(credit - debit) as amount')->get()->groupBy(fn ($line) => substr((string) $line->day, 0, 7))->sortKeys();
        $paid = TaxPayment::standing()->where('institution_id', $institutionId)->where('tax', $tax)->groupBy('period')->selectRaw('period, SUM(amount) as amount')->pluck('amount', 'period');

        $carried = 0.0;

        return $lines->map(function (Collection $same, string $month) use ($accounts, $codes, $paid, &$carried): array {
            $amount = round((float) $same->sum('amount'), 2);
            $left = round($amount + $carried - (float) ($paid[$month] ?? 0), 2);
            $carried = min(0.0, $left);

            return ['month' => $month, 'amount' => $amount, 'owed' => max(0.0, $left), 'output' => round((float) $same->filter(fn ($line) => $accounts[$line->coa_id] === $codes[0])->sum('amount'), 2)];
        })->values()->toBase();
    }

    /** @param  array{payment_method: string, reference?: ?string, paid_on: string}  $data */
    public function handOver(int $institutionId, string $tax, string $month, array $data, int $userId): TaxPayment
    {
        return DB::transaction(function () use ($institutionId, $tax, $month, $data, $userId): TaxPayment {
            Institution::whereKey($institutionId)->lockForUpdate()->first();
            $row = $this->months($institutionId, $tax)->firstWhere('month', $month);
            $rows = collect();
            $amount = $row['owed'] ?? 0.0;
            if (in_array($tax, [WithheldTax::INCOME, WithheldTax::VAT], true)) {
                $first = CarbonImmutable::createFromFormat('!Y-m', $month);
                // Tax given back in an earlier month was paid too much, so it is taken off here.
                $rows = WithheldTax::where('institution_id', $institutionId)->where('tax', $tax)->whereNull('tax_payment_id')->whereDate('withheld_on', '<=', $first->endOfMonth())
                    ->where(fn ($query) => $query->whereDate('withheld_on', '>=', $first)->orWhere('amount', '<', 0))->lockForUpdate()->get();
                $amount = round((float) $rows->sum('amount'), 2);
            }
            if ($amount <= 0) {
                throw new \DomainException('Nothing is owed for this month.');
            }
            $payment = TaxPayment::create([
                'institution_id' => $institutionId, 'tax' => $tax, 'period' => $month, 'amount' => $amount, 'input_used' => $tax === 'vat' ? round($row['output'] - $amount, 2) : 0,
                'payment_method' => $data['payment_method'], 'reference' => $data['reference'] ?? null, 'paid_on' => $data['paid_on'], 'created_by' => $userId,
            ]);
            WithheldTax::whereKey($rows->pluck('id'))->update(['tax_payment_id' => $payment->id]);
            $this->journals->post($this->journals->taxPayment($payment));
            AuditLog::record('PAY', $payment, $month, self::MONTHLY[$tax][0].' handed over: TZS '.number_format($payment->amount));

            return $payment;
        });
    }

    public function reverse(TaxPayment $payment, string $reason, int $userId): void
    {
        DB::transaction(function () use ($payment, $reason, $userId): void {
            $payment = TaxPayment::whereKey($payment->id)->lockForUpdate()->firstOrFail();
            abort_if($payment->reversed_at !== null, 409, 'This payment has already been reversed.');
            $this->journals->undo('tax_payment', $payment->id, $reason, $userId);
            WithheldTax::where('tax_payment_id', $payment->id)->update(['tax_payment_id' => null]);
            $payment->update(['reversed_at' => now(), 'reversal_reason' => $reason]);
            AuditLog::record('REVERSE', $payment, $payment->period, 'Tax payment of TZS '.number_format($payment->amount).' reversed: '.$reason);
        });
    }

    /** Fees are charged with VAT or excise duty inside them. That part of a month leaves income once the month has ended; a late change posts only the difference. */
    public function countFees(int $institutionId, string $month): float
    {
        $rules = $this->taxes->rules($institutionId);
        if ($rules['fee_tax'] === 'none' || ! $rules['fee_from'] || $month < $rules['fee_from']) {
            return 0.0;
        }

        return DB::transaction(function () use ($institutionId, $month, $rules): float {
            Institution::whereKey($institutionId)->lockForUpdate()->first();
            $first = CarbonImmutable::createFromFormat('!Y-m', $month);
            $accounts = $this->statements->movements($first->toDateString(), $first->endOfMonth()->toDateString(), null, ['fee_tax', ...YearEnd::TYPES])->where('type', 'Income')->whereIn('code', $rules['fee_codes'])->get();
            $posted = JournalEntryLine::withoutGlobalScopes()->toBase()->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_id')
                ->where('journal_entries.institution_id', $institutionId)->where('reference_type', 'fee_tax')->where('reference_id', (int) str_replace('-', '', $month))->where('journal_entries.status', 'Posted')
                ->groupBy('coa_id')->selectRaw('coa_id, SUM(debit - credit) as amount')->pluck('amount', 'coa_id');
            $change = $accounts->mapWithKeys(fn (Coa $account) => [$account->id => round(((float) $account->credits - (float) $account->debits) * $rules['fee_rate'] / (100 + $rules['fee_rate']) - (float) ($posted[$account->id] ?? 0), 2)])->filter()->all();
            if ($change !== []) {
                $day = min($first->endOfMonth(), CarbonImmutable::today());
                $this->journals->post($this->journals->feeTax($institutionId, $rules['fee_tax'], $month, $change, AccountingPeriod::openDay($institutionId, $day)), again: true);
            }

            return round(array_sum($change), 2);
        });
    }
}

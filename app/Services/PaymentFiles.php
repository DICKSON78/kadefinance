<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\PaymentFile;
use App\Support\Csv;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/** Records the payments of a whole file, or none of them. Every line becomes a payment like any other, with its own receipt and journal. */
class PaymentFiles
{
    public const COLUMNS = ['loan_no' => true, 'amount' => true, 'paid_on' => true, 'method' => true, 'reference' => false, 'note' => false];

    public const MAX_ROWS = 2000;

    public function __construct(private readonly RepaymentService $repayments) {}

    /** @return array{file: PaymentFile|null, problems: array<int, list<string>>} Problems by line of the file. */
    public function record(string $path, string $name, int $institutionId, int $userId): array
    {
        $rows = Csv::read($path, self::COLUMNS, self::MAX_ROWS);
        // The same number in small letters is the same number.
        $rows = array_map(fn (array $row) => ['reference' => $row['reference'] === null ? null : mb_strtoupper($row['reference'])] + $row, $rows);
        $loans = Loan::whereIn('loan_no', array_filter(array_column($rows, 'loan_no')))->get()->keyBy(fn (Loan $loan) => strtoupper($loan->loan_no));
        $known = LoanRepayment::whereIn('reference', array_filter(array_column($rows, 'reference')))->pluck('payment_no', 'reference');
        $problems = $seen = $asked = [];
        foreach ($rows as $line => &$row) {
            $row['method'] = ['cash' => 'Cash', 'bank' => 'Bank', 'mobile money' => 'Mobile_Money', 'mobile_money' => 'Mobile_Money'][strtolower((string) $row['method'])] ?? $row['method'];
            $row['amount'] = str_replace([',', ' '], '', (string) $row['amount']);
            $found = Validator::make($row, ['loan_no' => ['required'], 'amount' => ['required', 'numeric', 'min:1'], 'paid_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'method' => ['required', 'in:Cash,Bank,Mobile_Money'], 'reference' => ['nullable', 'string', 'max:100'], 'note' => ['nullable', 'string', 'max:255']],
                ['method.in' => 'The method must be Cash, Bank or Mobile Money.'])->errors()->all();
            $loan = $loans->get(strtoupper((string) $row['loan_no']));
            $reference = (string) $row['reference'];
            if ($row['loan_no'] && ! $loan) {
                $found[] = "There is no loan {$row['loan_no']}.";
            } elseif ($loan && ! in_array($loan->status, ['Disbursed', 'Active'], true)) {
                $found[] = "Loan {$loan->loan_no} is not running.";
            } elseif ($loan && $found === []) {
                $asked[$loan->id] = ($asked[$loan->id] ?? 0) + (float) $row['amount'];
                if ($loan->disbursement_date?->gt($row['paid_on'])) {
                    $found[] = 'The payment is dated before the loan was paid out.';
                } elseif ($asked[$loan->id] > $payoff = $this->repayments->payoffAmount($loan, today())) {
                    $found[] = 'That is more than the TZS '.number_format($payoff).' still owed on the loan.';
                }
            }
            if ($reference !== '' && isset($known[$reference])) {
                $found[] = "Reference {$row['reference']} is already on {$known[$reference]}.";
            } elseif ($reference !== '' && isset($seen[$reference])) {
                $found[] = "Reference {$row['reference']} is also on line {$seen[$reference]}.";
            }
            $seen[$reference] = $line;
            if ($found) {
                $problems[$line] = $found;
            }
        }
        unset($row);
        if ($problems) {
            return ['file' => null, 'problems' => $problems];
        }

        $line = 0;
        try {
            $file = DB::transaction(function () use ($rows, $loans, $name, $institutionId, $userId, &$line): PaymentFile {
                $file = PaymentFile::create(['institution_id' => $institutionId, 'name' => mb_substr($name, 0, 255), 'payments' => count($rows), 'total' => array_sum(array_column($rows, 'amount')), 'created_by' => $userId]);
                // The oldest first, as if they had been typed in on their days.
                foreach (collect($rows)->sortBy('paid_on') as $line => $row) {
                    $this->repayments->record($loans[strtoupper($row['loan_no'])], (float) $row['amount'], $row['paid_on'], $row['method'], $row['note'], $userId, links: ['payment_file_id' => $file->id, 'reference' => $row['reference']]);
                }
                AuditLog::record('IMPORT', $file, $file->name, number_format($file->payments).' payments of TZS '.number_format($file->total));

                return $file;
            });
        } catch (\DomainException|\InvalidArgumentException $problem) {
            return ['file' => null, 'problems' => [$line => [$problem->getMessage()]]];
        }

        return ['file' => $file, 'problems' => []];
    }
}

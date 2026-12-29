<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Institution;
use App\Models\Letter;
use App\Models\LetterTemplate;
use App\Models\Loan;
use Dompdf\Dompdf;

/** Letters that an institution writes again and again, filled in from the file of a client or a loan. */
class Letters
{
    /** What can stand in a letter, between braces. */
    public const CLIENT = ['date' => 'Today', 'institution' => 'Your institution', 'name' => 'Name of the client', 'client_no' => 'Client number', 'address' => 'Address', 'phone' => 'Phone', 'id_number' => 'ID number', 'branch' => 'Branch'];

    public const LOAN = [
        'loan_no' => 'Loan number', 'product' => 'Loan product', 'amount' => 'Amount of the loan', 'installments' => 'Number of installments', 'installment' => 'Largest installment', 'rate' => 'Interest rate', 'fees' => 'Fees kept at the payout',
        'total' => 'To repay in all', 'paid_out_on' => 'Day of the payout', 'ends_on' => 'Last due date', 'next_due' => 'Next due date', 'owed' => 'Needed to clear it today', 'late_amount' => 'Late amount', 'days_late' => 'Days late', 'closed_on' => 'Day it was cleared',
        'guarantors' => 'Guarantors', 'refusal' => 'Reason of the refusal',
    ];

    public const EXAMPLES = [
        ['name' => 'Loan approved', 'about' => 'loan', 'subject' => 'Your loan application {loan_no}', 'body' => "Dear {name},\n\nWe are pleased to tell you that your loan of TZS {amount} was approved.\n\nInterest: {rate}\nInstallments: {installments}\nLargest installment: TZS {installment}\nTo repay in all: TZS {total}\nFees kept at the payout: TZS {fees}\n\nCome to our {branch} office with your ID to sign the agreement.\n\nYours faithfully,\n{institution}"],
        ['name' => 'Loan refused', 'about' => 'loan', 'subject' => 'Your loan application {loan_no}', 'body' => "Dear {name},\n\nThank you for asking us for a loan of TZS {amount}. We are sorry that we cannot give it now.\n\nReason: {refusal}\n\nYou may ask us to look at it again, or apply once this has changed.\n\nYours faithfully,\n{institution}"],
        ['name' => 'Late payment', 'about' => 'loan', 'subject' => 'Late payment on loan {loan_no}', 'body' => "Dear {name},\n\nYour loan {loan_no} is {days_late} days late. TZS {late_amount} should have been paid by now.\n\nPlease pay it within seven days, or come to our {branch} office so that we agree what to do.\n\nYours faithfully,\n{institution}"],
        ['name' => 'Loan cleared', 'about' => 'loan', 'subject' => 'Loan {loan_no} is cleared', 'body' => "To whom it may concern,\n\nWe confirm that {name}, {client_no}, repaid loan {loan_no} of TZS {amount} in full on {closed_on}. Nothing is owed on it.\n\nYours faithfully,\n{institution}"],
    ];

    public function __construct(private readonly RepaymentService $repayments) {}

    /** @return array<string, string> */
    public static function fields(string $about): array
    {
        return $about === 'loan' ? self::CLIENT + self::LOAN : self::CLIENT;
    }

    /**
     * Names between braces that no letter of this kind knows.
     *
     * @return list<string>
     */
    public static function unknown(string $text, string $about): array
    {
        preg_match_all('/\{([a-z_]+)\}/', $text, $found);

        return array_values(array_unique(array_diff($found[1], array_keys(self::fields($about)))));
    }

    public function fill(string $text, Client $client, ?Loan $loan): string
    {
        $values = $this->values($client, $loan);

        return (string) preg_replace_callback('/\{([a-z_]+)\}/', fn (array $match) => $values[$match[1]] ?? $match[0], $text);
    }

    public function write(LetterTemplate $template, Client $client, ?Loan $loan, string $subject, string $body, int $userId): Letter
    {
        $letter = Letter::create([
            'institution_id' => $client->institution_id, 'letter_no' => 'LTR-'.str_pad((string) ((Letter::withoutGlobalScopes()->max('id') ?? 0) + 1), 6, '0', STR_PAD_LEFT), 'letter_template_id' => $template->id,
            'client_id' => $client->id, 'loan_id' => $loan?->id, 'subject' => $subject, 'body' => $body, 'written_on' => today()->toDateString(), 'created_by' => $userId,
        ]);
        AuditLog::record('LETTER', $loan ?? $client, $loan->loan_no ?? $client->client_no, "{$letter->letter_no}: {$subject}");

        return $letter;
    }

    public function pdf(Letter $letter): string
    {
        $dompdf = new Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'dejavu sans']);
        $dompdf->loadHtml(view('letters.pdf', ['letter' => $letter->loadMissing('client.branch', 'institution', 'author')])->render());
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        return (string) $dompdf->output();
    }

    /** @return array<string, string> */
    private function values(Client $client, ?Loan $loan): array
    {
        $money = fn (mixed $amount): string => number_format((float) $amount);
        $day = fn (mixed $date): string => $date?->format('d M Y') ?? '-';
        $values = [
            'date' => $day(today()), 'institution' => (string) Institution::find($client->institution_id)?->name, 'name' => $client->full_name, 'client_no' => (string) $client->client_no, 'address' => $client->address ?: '-', 'phone' => $client->phone ?: '-', 'id_number' => $client->id_number ?: '-', 'branch' => $client->branch?->name ?? '',
        ];
        if (! $loan) {
            return $values;
        }
        $schedules = $loan->schedules;
        $late = $schedules->filter(fn ($row) => $row->balance > 0 && $row->due_date?->lt(today()));
        $isRunning = in_array($loan->status, ['Disbursed', 'Active'], true);

        return $values + [
            'loan_no' => $loan->loan_no, 'product' => (string) $loan->product?->name, 'amount' => $money($loan->disbursed_amount ?? $loan->approved_amount ?? $loan->applied_amount), 'installments' => (string) $loan->tenor, 'installment' => $money($schedules->max('total')),
            'rate' => $loan->rate_description, 'fees' => $money($loan->deductions()), 'total' => $money($schedules->sum('total')), 'paid_out_on' => $day($loan->disbursement_date), 'ends_on' => $day($loan->maturity_date),
            'next_due' => $isRunning ? $day($schedules->where('balance', '>', 0)->sortBy('due_date')->first()?->due_date) : '-', 'owed' => $isRunning ? $money($this->repayments->payoffAmount($loan, today())) : '0', 'late_amount' => $isRunning ? $money($late->sum('balance')) : '0', 'days_late' => $isRunning ? (string) $loan->daysOverdue() : '0',
            'closed_on' => $day($loan->closed_date), 'guarantors' => collect([$loan->guarantor1, $loan->guarantor2])->filter()->pluck('full_name')->implode(', ') ?: '-', 'refusal' => Loan::REFUSALS[$loan->refusal_reason] ?? '-',
        ];
    }
}

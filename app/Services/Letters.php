<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Institution;
use App\Models\Letter;
use App\Models\LetterTemplate;
use App\Models\Loan;
use App\Models\User;
use App\Support\SafeHtml;
use App\Support\Tenant;
use Dompdf\Dompdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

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
        ['name' => 'Loan approved', 'about' => 'loan', 'subject' => 'Your loan application {loan_no}', 'body' => "Dear {name},\n\nWe are pleased to tell you that your loan of TZS {amount} was approved.\n\nInterest: {rate}\nInstallments: {installments}\nLargest installment: TZS {installment}\nTo repay in all: TZS {total}\nFees kept at the payout: TZS {fees}\n\nCome to our {branch} office with your ID to sign the agreement."],
        ['name' => 'Loan refused', 'about' => 'loan', 'subject' => 'Your loan application {loan_no}', 'body' => "Dear {name},\n\nThank you for asking us for a loan of TZS {amount}. We are sorry that we cannot give it now.\n\nReason: {refusal}\n\nYou may ask us to look at it again, or apply once this has changed."],
        ['name' => 'Late payment', 'about' => 'loan', 'subject' => 'Late payment on loan {loan_no}', 'body' => "Dear {name},\n\nYour loan {loan_no} is {days_late} days late. TZS {late_amount} should have been paid by now.\n\nPlease pay it within seven days, or come to our {branch} office so that we agree what to do."],
        ['name' => 'Loan cleared', 'about' => 'loan', 'subject' => 'Loan {loan_no} is cleared', 'body' => "To whom it may concern,\n\nWe confirm that {name}, {client_no}, repaid loan {loan_no} of TZS {amount} in full on {closed_on}. Nothing is owed on it."],
        ['name' => 'Introduction of a borrower', 'about' => 'client', 'subject' => 'Introduction of {name}', 'body' => "To whom it may concern,\n\nWe confirm that {name}, ID number {id_number}, of {address}, is a client of ours since they registered at our {branch} office under number {client_no}.\n\nPlease give them the help they need. For any question, call us on the number above."],
        ['name' => 'Notice before action', 'about' => 'loan', 'subject' => 'Final notice on loan {loan_no}', 'body' => "Dear {name},\n\nWe wrote and called about your loan {loan_no}, which is {days_late} days late. TZS {late_amount} is still not paid. To clear the loan in full today, TZS {owed} is needed.\n\nThis is our final notice. If we receive nothing within fourteen days of this letter, we shall use the security you gave and call your guarantors: {guarantors}.\n\nIf something stops you from paying, come to our {branch} office before that day."],
        ['name' => 'Official letter', 'about' => 'anyone', 'subject' => 'Your request', 'body' => "Dear Sir or Madam,\n\nWe refer to your letter.\n\n"],
    ];

    public function __construct(private readonly RepaymentService $repayments, private readonly Stamp $stamp) {}

    /** @return array<string, string> */
    public static function fields(string $about): array
    {
        return match ($about) {
            'loan' => self::CLIENT + self::LOAN, 'client' => self::CLIENT, default => array_intersect_key(self::CLIENT, array_flip(['date', 'institution', 'name', 'address']))
        };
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

    /** @param  array{name?: ?string, address?: ?string}  $other  Who gets it, when that is no client. */
    public function fill(string $text, ?Client $client, ?Loan $loan, bool $isHtml = false, array $other = []): string
    {
        $values = $client ? $this->values($client, $loan) : ['date' => today()->format('d M Y'), 'institution' => (string) Tenant::institution()?->name] + array_filter($other);

        return (string) preg_replace_callback('/\{([a-z_]+)\}/', fn (array $match) => isset($values[$match[1]]) ? ($isHtml ? e($values[$match[1]]) : $values[$match[1]]) : $match[0], $text);
    }

    /** @param  array<string, mixed>  $values */
    public function write(User $author, ?LetterTemplate $template, ?Client $client, ?Loan $loan, array $values): Letter
    {
        $letter = DB::transaction(function () use ($author, $template, $client, $loan, $values): Letter {
            $last = (int) Str::after((string) Letter::withoutGlobalScopes()->where('letter_no', 'like', 'LTR-%')->lockForUpdate()->max('letter_no'), 'LTR-');

            return Letter::create($values + [
                'institution_id' => $client->institution_id ?? Tenant::require(), 'letter_no' => 'LTR-'.str_pad((string) ($last + 1), 6, '0', STR_PAD_LEFT), 'letter_template_id' => $template?->id, 'branch_id' => $client->branch_id ?? $author->branch_id,
                'client_id' => $client?->id, 'loan_id' => $loan?->id, 'to_name' => $client?->full_name, 'to_address' => $client?->address, 'written_on' => today()->toDateString(), 'created_by' => $author->id,
            ]);
        });
        AuditLog::record('LETTER', $loan ?? $client ?? $letter, $loan->loan_no ?? $client->client_no ?? $letter->letter_no, "{$letter->letter_no}: {$letter->subject}");

        return $letter;
    }

    /** Asks somebody to sign it. When they agreed before that this kind is signed at once, and nobody changed its words, it is. */
    public function ask(Letter $letter, User $signer): void
    {
        $this->ensureOpen($letter);
        if ($signer->institution_id !== $letter->institution_id || ! $signer->is_active || ! $signer->can('letters.sign')) {
            throw new \DomainException($signer->name.' may not sign letters.');
        }
        $letter->update(['status' => Letter::WAITING, 'signer_id' => $signer->id, 'note' => null]);
        if ($this->signsItself($letter, $signer)) {
            $this->sign($letter, $signer, true);

            return;
        }
        app(Alerts::class)->letterWaits($letter);
    }

    /** @param  ?string  $seen  Fingerprint of what the signer had before their eyes; other words are not signed. */
    public function sign(Letter $letter, User $signer, bool $isByAgreement = false, ?string $seen = null): void
    {
        DB::transaction(function () use ($letter, $signer, $isByAgreement, $seen): void {
            $letter->setRawAttributes(Letter::whereKey($letter->id)->lockForUpdate()->firstOrFail()->getAttributes(), true);
            $this->ensureOpen($letter);
            if ($seen !== null && ! hash_equals($letter->fingerprint(), $seen)) {
                throw new \DomainException('The letter was changed after you opened it. Read it again, then sign.');
            }
            if (blank($signer->signature_path)) {
                throw new \DomainException('Put your signature in first, under My signature.');
            }
            preg_match_all('/\{([a-z_]+)\}/', $letter->subject.' '.$letter->body, $left);
            if ($left[1] !== []) {
                throw new \DomainException('This is not filled in yet: {'.implode('}, {', array_unique($left[1])).'}.');
            }
            $now = now()->startOfSecond();
            $letter->fill([
                'status' => Letter::SIGNED, 'signer_id' => $signer->id, 'signer_name' => $signer->name, 'signer_title' => $signer->signature_title ?: $signer->roles->first()?->name, 'signature_path' => $signer->signature_path,
                'stamp_path' => $this->stamp->path($letter->institution, $now), 'written_on' => $now->toDateString(), 'signed_at' => $now, 'note' => null, 'check_code' => Str::upper(Str::random(12)),
            ]);
            $letter->fill(['seal' => $letter->fingerprint()])->save();
            AuditLog::record('SIGN', $letter, $letter->letter_no, "Signed by {$signer->name}".($isByAgreement ? ', by standing agreement for '.$letter->template?->name : ''));
        });
        app(Alerts::class)->letterDecided($letter);
    }

    public function giveBack(Letter $letter, User $signer, string $note): void
    {
        if ($letter->status !== Letter::WAITING) {
            throw new \DomainException('This letter does not wait for a signature.');
        }
        $letter->update(['status' => Letter::DRAFT, 'note' => $note]);
        AuditLog::record('REJECT', $letter, $letter->letter_no, "Sent back by {$signer->name}: {$note}");
        app(Alerts::class)->letterDecided($letter);
    }

    public function cancel(Letter $letter, string $note): void
    {
        if (! $letter->isSigned()) {
            throw new \DomainException('Only a signed letter is cancelled. A draft can be deleted.');
        }
        $letter->update(['status' => Letter::CANCELLED, 'note' => $note]);
        AuditLog::record('CANCEL', $letter, $letter->letter_no, 'Cancelled: '.$note);
    }

    private function ensureOpen(Letter $letter): void
    {
        if (! $letter->isOpen()) {
            throw new \DomainException('This letter is '.mb_strtolower($letter->status).' already. It does not change any more.');
        }
    }

    private function signsItself(Letter $letter, User $signer): bool
    {
        $template = $letter->template;
        if (! $template?->signs_itself || $template->signer_id !== $signer->id || blank($signer->signature_path)) {
            return false;
        }
        $other = $letter->client ? [] : ['name' => $letter->to_name, 'address' => $letter->to_address];
        $same = fn (string $text): string => (string) preg_replace('/\s+/', ' ', SafeHtml::text($text));

        return $letter->subject === $this->fill($template->subject, $letter->client, $letter->loan, false, $other)
            && $same($letter->words()) === $same($template->is_html ? $this->fill($template->words(), $letter->client, $letter->loan, true, $other) : nl2br(e($this->fill($template->body, $letter->client, $letter->loan, false, $other))));
    }

    public function pdf(Letter $letter): string
    {
        $dompdf = new Dompdf(['isRemoteEnabled' => false, 'defaultFont' => 'dejavu serif']);
        $dompdf->loadHtml(view('letters.pdf', ['letter' => $letter->loadMissing('client.branch', 'institution', 'author', 'signer')])->render());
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

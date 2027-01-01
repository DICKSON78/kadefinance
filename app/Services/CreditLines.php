<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\CreditLine;
use App\Models\Loan;
use App\Models\LoanDecision;
use App\Models\LoanProduct;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** A limit agreed once. Each amount taken under it is a loan of its own, with its own installments and books. */
class CreditLines
{
    public function __construct(private readonly LoanApplications $applications, private readonly LendingLimits $limits) {}

    /** @param  array{limit_amount: float|string, starts_on: string, ends_on: string, is_revolving: bool, purpose?: string|null}  $data */
    public function ask(Client $client, LoanProduct $product, array $data, int $userId): CreditLine
    {
        if (CreditLine::where('client_id', $client->id)->where('product_id', $product->id)->whereIn('status', [CreditLine::WAITING, CreditLine::OPEN])->exists()) {
            throw new \DomainException($client->full_name.' already has a line on '.$product->name.'. Change its limit instead.');
        }

        return DB::transaction(function () use ($client, $product, $data, $userId): CreditLine {
            $line = CreditLine::create($data + ['institution_id' => $client->institution_id, 'branch_id' => $client->branch_id, 'client_id' => $client->id, 'product_id' => $product->id, 'created_by' => $userId,
                'line_no' => 'CL-'.str_pad((string) ((CreditLine::withoutGlobalScopes()->max('id') ?? 0) + 1), 6, '0', STR_PAD_LEFT), 'status' => CreditLine::WAITING]);
            AuditLog::record('CREATE', $line, $line->line_no, $client->full_name.' asks for a limit of TZS '.number_format($line->limit_amount));

            return $line;
        });
    }

    public function decide(CreditLine $line, bool $agreed, ?string $note, User $user): void
    {
        if ($line->status !== CreditLine::WAITING) {
            throw new \DomainException('This line was already decided.');
        }
        if ($agreed) {
            $this->ensureMayAllow($line, $line->limit_amount, $user);
        }
        $line->update(['status' => $agreed ? CreditLine::OPEN : CreditLine::REFUSED, 'decided_by' => $user->id, 'decided_on' => today()->toDateString()]);
        AuditLog::record($agreed ? 'APPROVE' : 'REJECT', $line, $line->line_no, ($agreed ? 'Limit of TZS '.number_format($line->limit_amount).' approved' : 'Refused').(filled($note) ? ': '.$note : ''));
    }

    public function change(CreditLine $line, float $limit, string $endsOn, string $reason, User $user): void
    {
        if ($line->status !== CreditLine::OPEN) {
            throw new \DomainException('Only an open line can change.');
        }
        if ($limit > $line->limit_amount) {
            $this->ensureMayAllow($line, $limit, $user);
        }
        DB::transaction(function () use ($line, $limit, $endsOn, $reason, $user): void {
            $line->changes()->create(['limit_before' => $line->limit_amount, 'limit_after' => $limit, 'ends_on' => $endsOn, 'reason' => $reason, 'created_by' => $user->id]);
            AuditLog::record('UPDATE', $line, $line->line_no, 'Limit TZS '.number_format($line->limit_amount).' to TZS '.number_format($limit).': '.$reason);
            $line->update(['limit_amount' => $limit, 'ends_on' => $endsOn]);
        });
    }

    public function close(CreditLine $line, string $reason): void
    {
        if ($line->loans()->whereIn('status', ['Pending', 'Approved'])->exists()) {
            throw new \DomainException('An amount was taken that is not paid out yet. Pay it out or reject it first.');
        }
        $line->update(['status' => CreditLine::CLOSED]);
        AuditLog::record('CLOSE', $line, $line->line_no, 'Closed: '.$reason.'. What is owed is still repaid as agreed.');
    }

    /** Take a part of the limit. It was approved with the line, so it goes straight to the payout, unless every loan is signed. */
    public function draw(CreditLine $line, float $amount, int $tenor, ?string $purpose, User $user): Loan
    {
        return DB::transaction(function () use ($line, $amount, $tenor, $purpose, $user): Loan {
            $line = CreditLine::whereKey($line->id)->lockForUpdate()->firstOrFail();
            if ($problem = $this->whyNotDraw($line, $amount)) {
                throw new \DomainException($problem);
            }
            $this->applications->ensureWithinProduct($line->product, $amount, $tenor);
            if ($problem = app(ClientProfile::class)->whyNot($line->client)) {
                throw new \DomainException($problem);
            }
            $loan = $this->applications->open($line->product, $line->client, $amount, $tenor, ['credit_line_id' => $line->id, 'purpose' => $purpose ?? $line->purpose, 'client_type' => 'individual', 'branch_id' => $line->branch_id, 'loan_officer_id' => $user->id], $user->id);

            // What the borrower put up for the line stands behind every part of it.
            $line->loans()->where('id', '!=', $loan->id)->with('collaterals')->get()->flatMap->collaterals->where('status', 'Active')->each(fn ($item) => $item->otherLoans()->syncWithoutDetaching([$loan->id]));

            $loan->load(['client', 'product']);
            if ($problems = $this->limits->problems($loan, $amount)) {
                throw new \DomainException(implode(' ', $problems));
            }
            if (app(Signings::class)->isOn('loan')) {
                AuditLog::record('CREATE', $loan, $loan->loan_no, 'TZS '.number_format($amount).' asked for under '.$line->line_no.', to be signed');
                app(Alerts::class)->applicationSubmitted($loan);

                return $loan;
            }
            $loan->update(['status' => 'Approved', 'approval_date' => today()->toDateString(), 'approved_by' => $line->decided_by]);
            AuditLog::record('APPROVE', $loan, $loan->loan_no, 'TZS '.number_format($amount).' taken under '.$line->line_no);
            app(DecisionRecords::class)->keep($loan, LoanDecision::APPROVED, User::find($line->decided_by), "Taken under line {$line->line_no}, which was approved before.");

            return $loan;
        });
    }

    /** Asked when an amount is taken, and again before it is paid out. */
    public function whyNotDraw(CreditLine $line, float $amount, ?Loan $loan = null): ?string
    {
        $late = $line->loans->first(fn (Loan $one) => $one->isActive() && $one->daysOverdue() > 0);

        return match (true) {
            $line->status !== CreditLine::OPEN => "Line {$line->line_no} is not open.",
            $line->starts_on->isFuture() => 'The line starts on '.$line->starts_on->format('d M Y').'.',
            $line->ends_on->lt(today()) => 'The line ended on '.$line->ends_on->format('d M Y').'.',
            $line->loans->contains('status', 'Written_Off') => 'An amount taken under this line was written off.',
            $late !== null => "{$late->loan_no}, taken under this line, is late.",
            $amount > $line->left($loan) => 'TZS '.number_format($line->left($loan)).' is left of the limit.',
            default => null,
        };
    }

    private function ensureMayAllow(CreditLine $line, float $limit, User $user): void
    {
        if (! $user->isAdministrator() && $line->created_by === $user->id) {
            throw new \DomainException('Somebody else must agree to a line you prepared.');
        }
        if ($user->approval_limit !== null && $limit > $user->approval_limit) {
            throw new \DomainException('You may approve up to TZS '.number_format((float) $user->approval_limit).'. Ask someone with a higher limit.');
        }
        $most = $this->limits->limitOf($line->client);
        if ($most !== null && $limit > $most) {
            throw new \DomainException('This borrower may owe TZS '.number_format($most).' at most.');
        }
    }
}

<?php

namespace App\Console\Commands;

use App\Exceptions\ClosedPeriodException;
use App\Models\AccountingPeriod;
use App\Models\FixedDeposit;
use App\Models\Institution;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\SavingsTransaction;
use App\Services\JournalPoster;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Posts journals for money movements recorded before journals were automatic.
 * Safe to run again: movements that already have a journal are skipped.
 */
class BackfillJournals extends Command
{
    protected $signature = 'accounting:backfill-journals
        {--institution= : Only this institution id}
        {--commit : Write the journals (without it, only report what would be posted)}';

    protected $description = 'Post missing journals for past loans, repayments, savings and fixed deposits';

    public function handle(JournalPoster $journals): int
    {
        $commit = (bool) $this->option('commit');
        $institutions = Institution::query()
            ->when($this->option('institution'), fn ($q, $id) => $q->whereKey($id))
            ->orderBy('id')
            ->get();

        if ($institutions->isEmpty()) {
            $this->error('No matching institution.');

            return self::FAILURE;
        }

        foreach ($institutions as $institution) {
            $this->newLine();
            $this->info("{$institution->name} (#{$institution->id})");
            $this->warnAboutOtherJournals($institution);

            $summary = [];
            $skipped = [];
            $closed = [];

            // One institution is posted completely or not at all.
            DB::transaction(function () use ($institution, $journals, $commit, &$summary, &$skipped, &$closed) {
                foreach ($this->drafts($institution, $journals) as $draft) {
                    if ($journals->existing($draft['type'], $draft['id'])) {
                        continue;
                    }

                    if (! $journals->isBalanced($draft)) {
                        $skipped[] = [$draft['type'], $draft['id'], $draft['description']];

                        continue;
                    }

                    try {
                        AccountingPeriod::assertOpen($draft['institution_id'], Carbon::parse($draft['date']));
                    } catch (ClosedPeriodException) {
                        $closed[] = [$draft['type'], $draft['id'], $draft['date']];

                        continue;
                    }

                    if ($commit && ! $journals->post($draft)) {
                        continue; // nothing to post (zero amount)
                    }

                    $summary[$draft['type']]['count'] = ($summary[$draft['type']]['count'] ?? 0) + 1;
                    $summary[$draft['type']]['total'] = ($summary[$draft['type']]['total'] ?? 0) + array_sum(array_column($draft['lines'], 'debit'));
                }
            });

            $this->table(
                ['Type', $commit ? 'Posted' : 'To post', 'Total (TZS)'],
                collect($summary)->map(fn ($row, $type) => [$type, $row['count'], number_format($row['total'], 2)])->values()->all(),
            );

            if ($skipped !== []) {
                $this->warn('Not posted: the recorded parts do not add up to the amount. Review these by hand.');
                $this->table(['Type', 'Id', 'Description'], $skipped);
            }

            if ($closed !== []) {
                $this->warn('Not posted: these fall in closed accounting periods. Reopen the periods first to include them.');
                $this->table(['Type', 'Id', 'Date'], $closed);
            }
        }

        if (! $commit) {
            $this->newLine();
            $this->comment('Dry run: nothing was written. Run again with --commit to post.');
        }

        return self::SUCCESS;
    }

    /** @return \Generator<int, array<string, mixed>> */
    private function drafts(Institution $institution, JournalPoster $journals): \Generator
    {
        $loans = fn () => Loan::withoutGlobalScopes()->where('institution_id', $institution->id);

        foreach ($loans()->whereIn('status', ['Disbursed', 'Active', 'Paid', 'Written_Off'])->whereNotNull('disbursement_date')->with('product')->lazyById() as $loan) {
            // A loan brought over from another system was paid out before these books began.
            if ($journals->existing('opening_loan', $loan->id)) {
                continue;
            }
            yield $journals->disbursement($loan);
        }

        // Found through the loan: old rows may not carry an institution themselves.
        foreach (LoanRepayment::withoutGlobalScopes()->whereNull('reversed_at')->whereIn('loan_id', $loans()->select('id'))->with('loan.product')->lazyById() as $repayment) {
            yield $journals->repayment($repayment->loan, $repayment);
        }

        foreach ($loans()->where('status', 'Written_Off')->with('product')->lazyById() as $loan) {
            yield $journals->writeOff($loan, $loan->outstandingPrincipal, $loan->written_off_by);
        }

        $savings = SavingsTransaction::withoutGlobalScopes()
            ->whereIn('type', ['Deposit', 'Withdrawal'])
            ->whereHas('account', fn ($q) => $q->withoutGlobalScopes()->where('institution_id', $institution->id))
            ->with('account.product');
        foreach ($savings->lazyById() as $transaction) {
            yield $journals->savings($transaction);
        }

        foreach (FixedDeposit::withoutGlobalScopes()->where('institution_id', $institution->id)->lazyById() as $deposit) {
            if (! $deposit->renewed_from_id) { // a renewal brought in no new cash
                yield $journals->fixedDepositOpened($deposit);
            }

            if ($deposit->status === 'Closed') {
                yield $journals->fixedDepositClosed($deposit);
            }
        }
    }

    /** Totals entered by hand may already cover the same movements. */
    private function warnAboutOtherJournals(Institution $institution): void
    {
        $count = JournalEntry::withoutGlobalScopes()
            ->where('status', 'Posted')
            ->where(fn ($q) => $q->where('institution_id', $institution->id)->orWhereNull('institution_id'))
            ->where(fn ($q) => $q->whereNull('reference_type')->orWhereNotIn('reference_type', JournalPoster::AUTOMATIC_TYPES))
            ->whereHas('lines.coa', fn ($q) => $q->withoutGlobalScopes()->whereIn('code', [
                JournalPoster::LOANS_PORTFOLIO, JournalPoster::CLIENT_SAVINGS, JournalPoster::FIXED_DEPOSITS,
            ]))
            ->count();

        if ($count > 0) {
            $this->warn("{$count} journal(s) already touch the loan or deposit accounts. If they summarise past activity, posting these would count it twice.");
        }
    }
}

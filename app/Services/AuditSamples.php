<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Support\ReportPeriod;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * Picks records for an auditor to compare with the papers: the largest ones, and others by chance.
 * The same number always picks the same records, so another auditor can repeat the work.
 */
class AuditSamples
{
    public const KINDS = ['payouts' => 'Loans paid out', 'payments' => 'Payments received', 'expenses' => 'Expenses', 'journals' => 'Journals'];

    /** @return array{rows: Collection<int, array{why: string, what: string, detail: string, on: string, amount: float, link: string}>, all: int, total: float} */
    public function pick(string $kind, ReportPeriod $period, int $size, int $seed): array
    {
        [$query, $day, $amount] = match ($kind) {
            'payouts' => [Loan::whereIn('status', ['Disbursed', 'Active', 'Paid', 'Written_Off']), 'disbursement_date', 'disbursed_amount'],
            'payments' => [LoanRepayment::whereNull('reversed_at'), 'payment_date', 'amount'],
            'expenses' => [Expense::whereNull('reversed_at'), 'expense_date', 'amount'],
            'journals' => [JournalEntry::where('status', 'Posted')->withSum('lines as total', 'debit'), 'entry_date', 'total'],
        };
        $all = $query->whereDate($day, '>=', $period->start)->whereDate($day, '<=', $period->end)->toBase()->get(['id', ...($amount === 'total' ? [] : [$amount])])->mapWithKeys(fn ($row) => [(int) $row->id => (float) $row->{$amount}]);
        // A third are the largest; the others are left to chance.
        $large = $all->sortDesc()->keys()->take((int) ceil($size / 3));
        $chance = $all->keys()->diff($large)->sortBy(fn (int $id) => hash('sha256', $seed.'|'.$kind.'|'.$id))->take($size - $large->count());

        return ['rows' => $large->map(fn (int $id) => [$id, 'Largest'])->concat($chance->map(fn (int $id) => [$id, 'By chance']))->pipe(fn (Collection $picked) => $this->describe($kind, $picked, $all)), 'all' => $all->count(), 'total' => round($all->sum(), 2)];
    }

    /**
     * @param  Collection<int, array{int, string}>  $picked
     * @param  Collection<int, float>  $amounts
     */
    private function describe(string $kind, Collection $picked, Collection $amounts): Collection
    {
        $with = fn (Builder $query): Collection => $query->findMany($picked->pluck(0))->toBase()->keyBy('id');
        $records = match ($kind) {
            'payouts' => $with(Loan::with('client')), 'payments' => $with(LoanRepayment::with('loan.client')), 'expenses' => $with(Expense::query()), 'journals' => $with(JournalEntry::query()),
        };

        return $picked->map(function (array $one) use ($kind, $records, $amounts): array {
            $record = $records[$one[0]];
            [$what, $detail, $on, $link] = $this->words($kind, $record);

            return ['why' => $one[1], 'what' => $what, 'detail' => $detail, 'on' => $on->toDateString(), 'amount' => $amounts[$one[0]], 'link' => $link];
        });
    }

    /** @return array{string, string, \DateTimeInterface, string} */
    private function words(string $kind, Model $record): array
    {
        return match ($kind) {
            'payouts' => [$record->loan_no, 'Agreement, papers and proof that '.($record->client?->full_name ?? 'the client').' received it', $record->disbursement_date, route('loans.show', $record->id)],
            'payments' => [(string) $record->payment_no, 'Receipt of '.($record->loan?->client?->full_name ?? 'the client').($record->reference ? ', reference '.$record->reference : '').', '.str_replace('_', ' ', $record->payment_method), $record->payment_date, route('loans.show', $record->loan_id)],
            'expenses' => [$record->payee ?: 'Expense '.$record->id, 'Invoice and receipt: '.$record->description, Carbon::parse($record->expense_date), $record->journal_id ? route('accounting.journals.show', $record->journal_id) : route('accounting.expenses')],
            'journals' => [$record->journal_no, 'Paper behind: '.$record->description, $record->entry_date, route('accounting.journals.show', $record->id)],
        };
    }
}

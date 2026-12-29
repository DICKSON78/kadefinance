<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Coa;
use App\Models\Institution;
use App\Models\JournalEntry;
use App\Models\JournalEntryLine;
use App\Models\YearClosing;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Closes a calendar year: income and expenses go back to zero and the difference becomes kept earnings.
 * Reports of the year still show what was earned, for they leave the closing journal out.
 */
class YearEnd
{
    /** Journals that only move a result; they are neither income nor expense. */
    public const TYPES = ['year_close', 'year_close_reversal'];

    public function __construct(private readonly JournalPoster $journals) {}

    /** @return Collection<int, array{year: int, profit: float, closing: YearClosing|null}> Every year with a journal, the latest first. */
    public function years(int $institutionId): Collection
    {
        $first = JournalEntry::withoutGlobalScopes()->where('institution_id', $institutionId)->where('status', 'Posted')->min('entry_date');
        $closings = YearClosing::where('institution_id', $institutionId)->whereNull('reopened_at')->with('author')->get()->keyBy('year');
        $from = $first ? CarbonImmutable::parse($first)->year : today()->year;

        return collect(range(today()->year, $from))->map(fn (int $year): array => ['year' => $year, 'profit' => $this->profit($institutionId, $year), 'closing' => $closings->get($year)]);
    }

    /** Income less expenses of one year. */
    public function profit(int $institutionId, int $year): float
    {
        return round((float) $this->lines($institutionId, $year)->whereYear('journal_entries.entry_date', $year)->whereNotIn(DB::raw("coalesce(journal_entries.reference_type, '')"), self::TYPES)->sum(DB::raw('journal_entry_lines.credit - journal_entry_lines.debit')), 2);
    }

    public function close(Institution $institution, int $year, float $reservePercent, int $userId): YearClosing
    {
        return DB::transaction(function () use ($institution, $year, $reservePercent, $userId): YearClosing {
            Institution::whereKey($institution->id)->lockForUpdate()->first();
            $end = CarbonImmutable::create($year, 12, 31);
            $standing = YearClosing::where('institution_id', $institution->id)->whereNull('reopened_at');
            $problem = match (true) {
                $end->gte(today()) => "{$year} is not over yet.",
                (clone $standing)->where('year', '>=', $year)->exists() => "{$year}, or a year after it, is already closed.",
                JournalEntry::withoutGlobalScopes()->where('institution_id', $institution->id)->whereNotIn('status', ['Posted', 'Void', 'Voided'])->whereDate('entry_date', '<=', $end)->exists() => "Some journals up to the end of {$year} are not posted yet. Post or cancel them first.",
                default => null,
            };
            if ($problem) {
                throw new \DomainException($problem);
            }

            // Counted from the beginning, so years that were never closed are taken along.
            $balances = $this->lines($institution->id, $year)->groupBy('journal_entry_lines.coa_id')->selectRaw('journal_entry_lines.coa_id as id, sum(journal_entry_lines.credit - journal_entry_lines.debit) as net')->pluck('net', 'id')->map(fn ($net) => round((float) $net, 2))->filter();
            if ($balances->isEmpty()) {
                throw new \DomainException("There is no income and no expense to close in {$year}.");
            }
            $profit = round($balances->sum(), 2);
            $reserve = $profit > 0 ? round($profit * $reservePercent / 100, 2) : 0.0;
            $closing = YearClosing::create(['institution_id' => $institution->id, 'year' => $year, 'profit' => $profit, 'to_reserve' => $reserve, 'created_by' => $userId]);
            $this->journals->post($this->journals->yearClose($closing, $balances, $end->toDateString()));
            AuditLog::record('CLOSE', $closing, (string) $year, "Closed {$year}: ".($profit >= 0 ? 'profit' : 'loss').' of TZS '.number_format(abs($profit)).($reserve > 0 ? ', TZS '.number_format($reserve).' to the reserve' : ''));

            return $closing;
        });
    }

    /** Opens the last closed year again. */
    public function reopen(YearClosing $closing, string $reason, int $userId): void
    {
        DB::transaction(function () use ($closing, $reason, $userId): void {
            $closing = YearClosing::whereKey($closing->id)->lockForUpdate()->firstOrFail();
            if ($closing->reopened_at || YearClosing::where('institution_id', $closing->institution_id)->whereNull('reopened_at')->where('year', '>', $closing->year)->exists()) {
                throw new \DomainException('Only the last closed year can be opened again.');
            }
            // Dated on the last day of that year, or the balance sheet of that day would not be right.
            $journal = $this->journals->existing('year_close', $closing->id);
            $this->journals->post(['date' => $journal->entry_date->toDateString()] + $this->journals->reversal($journal, 'year_close_reversal', $closing->id, $reason, $userId));
            $closing->update(['reopened_at' => now(), 'reopen_reason' => $reason]);
            AuditLog::record('REOPEN', $closing, (string) $closing->year, "Opened {$closing->year} again: {$reason}");
        });
    }

    private function lines(int $institutionId, int $year): Builder
    {
        return JournalEntryLine::withoutGlobalScopes()->toBase()->join('journal_entries', 'journal_entries.id', '=', 'journal_entry_lines.journal_id')
            ->where('journal_entries.institution_id', $institutionId)->where('journal_entries.status', 'Posted')->whereDate('journal_entries.entry_date', '<=', "{$year}-12-31")
            ->whereIn('journal_entry_lines.coa_id', Coa::withoutGlobalScopes()->where('institution_id', $institutionId)->whereIn('type', ['Income', 'Expense'])->select('id'));
    }
}

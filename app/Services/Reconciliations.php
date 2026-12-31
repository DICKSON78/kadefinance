<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BankMatch;
use App\Models\BankReconciliation;
use App\Models\BankStatementLine;
use App\Models\JournalEntryLine;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Agrees the books of an account with what the bank says it holds. Each one starts from where the last one ended, and
 * whatever the bank had not seen by then waits in the next one until it does, so nothing can drop out between two months.
 */
class Reconciliations
{
    public function __construct(private readonly MoneyAccounts $accounts) {}

    /** The last finished one of an account that ended before a day. */
    public function before(int $coaId, string $day, ?BankReconciliation $except = null): ?BankReconciliation
    {
        return BankReconciliation::where('coa_id', $coaId)->where('reconciled', true)->whereDate('ended_at', '<', $day)->when($except, fn (Builder $query) => $query->whereKeyNot($except->id))->orderByDesc('ended_at')->orderByDesc('id')->first();
    }

    public function opening(int $coaId, string $startedAt, ?BankReconciliation $except = null): float
    {
        return $this->before($coaId, $startedAt, $except)?->closing_balance
            ?? ($this->accounts->{app(Currencies::class)->ofAccount($coaId) ? 'foreign' : 'balances'}([$coaId], date('Y-m-d', strtotime($startedAt.' -1 day')))[$coaId] ?? 0.0);
    }

    /** @return Collection<int, JournalEntryLine> What the bank may have seen by the last day and no finished reconciliation counted yet. */
    public function items(int $coaId, string $startedAt, string $endedAt, ?BankReconciliation $except = null): Collection
    {
        $done = BankReconciliation::where('coa_id', $coaId)->where('reconciled', true)->when($except, fn (Builder $query) => $query->whereKeyNot($except->id))->orderBy('started_at')->get();
        // Everything before the very first one was inside its opening balance.
        $from = $this->before($coaId, $startedAt, $except) ? min($startedAt, $done->first()->started_at->toDateString()) : $startedAt;
        $counted = $done->flatMap(fn (BankReconciliation $one) => $one->transactions ?? [])->flip();

        return JournalEntryLine::with(['journal', 'coa'])->where('coa_id', $coaId)
            ->whereHas('journal', fn (Builder $query) => $query->where('status', 'Posted')->whereDate('entry_date', '>=', $from)->whereDate('entry_date', '<=', $endedAt))
            ->where(fn (Builder $query) => $query->whereNull('fx_amount')->orWhere('fx_amount', '!=', 0))->get()
            ->reject(fn (JournalEntryLine $line) => $counted->has($line->id))->sortBy(fn (JournalEntryLine $line) => [$line->journal->entry_date, $line->id])->values();
    }

    /**
     * @param  Collection<int, JournalEntryLine>  $items
     * @return list<int> Those joined to a line of the statement.
     */
    public function matched(Collection $items): array
    {
        return BankMatch::whereIn('journal_entry_line_id', $items->pluck('id'))->pluck('journal_entry_line_id')->map(fn ($id) => (int) $id)->all();
    }

    /** Lines of the bank up to a day that nothing in the books explains. */
    public function unexplained(int $coaId, string $endedAt): int
    {
        return BankStatementLine::where('coa_id', $coaId)->whereDate('happened_on', '<=', $endedAt)->whereDoesntHave('matches')->count();
    }

    /** @param  array{coa_id: int|string, started_at: string, ended_at: string, closing_balance: float|string, cleared?: list<int|string>}  $data */
    public function save(array $data, User $by, ?BankReconciliation $recon = null): BankReconciliation
    {
        return DB::transaction(function () use ($data, $by, $recon): BankReconciliation {
            $coaId = (int) $data['coa_id'];
            if ($recon) {
                $this->ensureOpen($recon);
            }
            $last = BankReconciliation::where('coa_id', $coaId)->where('reconciled', true)->when($recon, fn (Builder $query) => $query->whereKeyNot($recon->id))->orderByDesc('ended_at')->first();
            if ($last && $last->ended_at->toDateString() >= $data['started_at']) {
                throw new \DomainException('This account already agrees with the bank up to '.$last->ended_at->format('d M Y').'. Start after that day.');
            }
            $items = $this->items($coaId, $data['started_at'], $data['ended_at'], $recon);
            $ticked = collect($data['cleared'] ?? [])->map(fn ($id) => (int) $id)->merge($this->matched($items))->unique();
            $cleared = $items->whereIn('id', $ticked);
            $sum = fn (Collection $lines): float => round((float) $lines->sum(fn (JournalEntryLine $line) => $line->moved()), 2);
            $opening = round($this->opening($coaId, $data['started_at'], $recon), 2);
            $difference = round($data['closing_balance'] - $opening - $sum($cleared), 2);
            $facts = [
                'coa_id' => $coaId, 'started_at' => $data['started_at'], 'ended_at' => $data['ended_at'], 'opening_balance' => $opening, 'cleared_amount' => $sum($cleared), 'closing_balance' => $data['closing_balance'],
                'difference' => $difference, 'waiting_amount' => $sum($items->diff($cleared)), 'transactions' => $cleared->pluck('id')->values()->all(),
                // Only equal figures count as reconciled, whoever prepares them, and only when every line of the bank is explained.
                'reconciled' => abs($difference) < 0.01 && $this->unexplained($coaId, $data['ended_at']) === 0,
            ];
            $recon ? $recon->update($facts) : $recon = BankReconciliation::create([...$facts, 'prepared_by' => $by->id]);
            AuditLog::record('RECONCILE', $recon, $recon->coa->code, $recon->coa->name.' up to '.$recon->ended_at->format('d M Y').': '.($recon->reconciled ? 'agrees with the bank' : 'difference of TZS '.number_format($difference, 2)));

            return $recon;
        });
    }

    /** Somebody who did not prepare it looks at the statement too. From then on it is closed. */
    public function check(BankReconciliation $recon, User $by): void
    {
        if (! $recon->reconciled) {
            throw new \DomainException('It does not agree with the bank yet.');
        }
        if ($recon->prepared_by === $by->id) {
            throw new \DomainException('You prepared this yourself. Somebody else has to check it.');
        }
        if ($recon->checked_at) {
            throw new \DomainException('This was already checked.');
        }
        $recon->update(['checked_by' => $by->id, 'checked_at' => now()]);
        AuditLog::record('APPROVE', $recon, $recon->coa->code, 'Checked against the statement: '.$recon->coa->name.' up to '.$recon->ended_at->format('d M Y'));
    }

    public function delete(BankReconciliation $recon): void
    {
        DB::transaction(function () use ($recon): void {
            $this->ensureOpen($recon);
            AuditLog::record('DELETE', $recon, $recon->coa?->code, 'Reconciliation of '.$recon->coa?->name.' up to '.$recon->ended_at->format('d M Y').' deleted');
            $recon->delete();
        });
    }

    private function ensureOpen(BankReconciliation $recon): void
    {
        if ($recon->checked_at) {
            throw new \DomainException('A second person checked this one. It can no longer change.');
        }
        if ($recon->reconciled && BankReconciliation::where('coa_id', $recon->coa_id)->where('reconciled', true)->whereDate('ended_at', '>', $recon->ended_at)->exists()) {
            throw new \DomainException('A later reconciliation starts from this one. Delete that one first.');
        }
    }
}

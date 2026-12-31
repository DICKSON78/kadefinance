<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\AuditSeal;
use App\Models\Institution;
use App\Models\JournalEntry;
use App\Support\Tenant;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Seals the journals and the audit trail in a chain. Each seal is made from the records in it and the seal before it,
 * so a record that is changed, removed or slipped in afterwards, even straight in the database, breaks the chain from there on.
 * An auditor who keeps the last code outside the system can prove later that nothing before it was touched.
 */
class AuditSeals
{
    public const KINDS = ['journals' => 'Journals', 'trail' => 'Audit trail'];

    private const MOST = 500;

    /** @return int How many records were sealed. */
    public function seal(int $institutionId): int
    {
        return array_sum(array_map(fn (string $kind) => $this->sealKind($institutionId, $kind), array_keys(self::KINDS)));
    }

    private function sealKind(int $institutionId, string $kind): int
    {
        $done = 0;
        do {
            $sealed = DB::transaction(function () use ($institutionId, $kind): int {
                Institution::whereKey($institutionId)->lockForUpdate()->first();
                $last = AuditSeal::withoutGlobalScopes()->where('institution_id', $institutionId)->where('kind', $kind)->orderByDesc('id')->first();
                // What is being written at this moment waits for the next seal.
                $ids = $this->table($kind)->where('institution_id', $institutionId)->where('id', '>', $last?->to_id ?? 0)->where('created_at', '<', now()->subMinutes(5))->orderBy('id')->limit(self::MOST)->pluck('id');
                $drafts = $kind === 'journals' ? $this->drafts($ids) : [];
                $late = $kind === 'journals' ? $this->postedSince($institutionId) : [];
                // Older drafts that were posted since wait until something new gives the seal a place of its own.
                if ($ids->isEmpty()) {
                    return 0;
                }
                $seal = new AuditSeal(['institution_id' => $institutionId, 'kind' => $kind, 'from_id' => ($last?->to_id ?? 0) + 1, 'to_id' => $ids->last(), 'left_out' => $drafts ?: null, 'came_later' => $late ?: null]);
                [$seal->seal, $seal->records] = $this->codeOf($seal, $last?->seal, (string) config('app.key'));
                $seal->save();

                return $ids->count();
            });
            $done += $sealed;
        } while ($sealed === self::MOST);

        return $done;
    }

    /**
     * Makes every seal again from the records as they are now, and keeps the answer for the page of seals.
     *
     * @return array{at: string, whole: bool, kinds: array<string, array{name: string, seals: int, records: int, whole: bool, broken: ?string, code: ?string, waiting: int}>}
     */
    public function verify(int $institutionId): array
    {
        $keys = [(string) config('app.key'), ...config('app.previous_keys', [])];

        $kinds = collect(self::KINDS)->map(function (string $name, string $kind) use ($institutionId, $keys): array {
            $before = null;
            $broken = $last = null;
            $seals = $records = 0;
            foreach (AuditSeal::where('institution_id', $institutionId)->where('kind', $kind)->orderBy('id')->lazy(200) as $seal) {
                $good = ($last === null || $seal->from_id > $last->to_id) && collect($keys)->contains(fn (string $key) => hash_equals($seal->seal, $this->codeOf($seal, $before, $key)[0]));
                if (! $good) {
                    $broken ??= $seal;
                }
                $before = $seal->seal;
                $last = $seal;
                $seals++;
                $records += $seal->records;
            }

            return ['name' => $name, 'seals' => $seals, 'records' => $records, 'whole' => $broken === null, 'code' => $last?->seal,
                'broken' => $broken ? 'Between records '.$broken->from_id.' and '.$broken->to_id.', sealed on '.$broken->created_at->format('d M Y H:i') : null,
                'waiting' => $this->table($kind)->where('institution_id', $institutionId)->where('id', '>', $last?->to_id ?? 0)->count()];
        })->all();
        $answer = ['at' => now()->toDateTimeString(), 'whole' => ! in_array(false, array_column($kinds, 'whole'), true), 'kinds' => $kinds];
        Cache::forever("audit-seals:{$institutionId}", $answer);

        return $answer;
    }

    /** @return array{at: string, whole: bool, kinds: array<string, array<string, mixed>>}|null What the last look found. */
    public function lastLook(int $institutionId): ?array
    {
        return Cache::get("audit-seals:{$institutionId}");
    }

    /** Little by little through the day, so that a record is open to change for an hour at most. */
    public function sealAll(): void
    {
        Institution::where('is_active', true)->pluck('id')->each(fn (int $id) => $this->seal($id));
    }

    /** Every night: new records are sealed, and the whole chain is gone through again. */
    public function nightly(): void
    {
        foreach (Institution::where('is_active', true)->pluck('id') as $id) {
            Tenant::runAs($id, function () use ($id): void {
                $this->seal($id);
                if (! $this->verify($id)['whole']) {
                    logger()->critical('The audit chain of an institution is broken.', ['institution' => $id]);
                }
            });
        }
    }

    /** A code the auditor wrote down earlier: the seal it belongs to, when it is still in the chain. */
    public function find(string $code): ?AuditSeal
    {
        $code = strtolower(preg_replace('/[^0-9a-f]/i', '', $code));

        return strlen($code) >= 16 ? AuditSeal::where('seal', 'like', substr($code, 0, 64).'%')->first() : null;
    }

    private function table(string $kind): Builder
    {
        return DB::table($kind === 'journals' ? 'journal_entries' : 'audit_logs');
    }

    /**
     * @param  Collection<int, int>  $ids
     * @return list<int>
     */
    private function drafts(Collection $ids): array
    {
        return DB::table('journal_entries')->whereIn('id', $ids)->where('status', 'Draft')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return list<int> Journals that were drafts when their turn came, and are posted now. */
    private function postedSince(int $institutionId): array
    {
        $seals = AuditSeal::withoutGlobalScopes()->where('institution_id', $institutionId)->where('kind', 'journals')->where(fn ($query) => $query->whereNotNull('left_out')->orWhereNotNull('came_later'))->get(['left_out', 'came_later']);
        $open = $seals->pluck('left_out')->flatten()->filter()->diff($seals->pluck('came_later')->flatten()->filter());

        return $open->isEmpty() ? [] : DB::table('journal_entries')->whereIn('id', $open)->where('status', '!=', 'Draft')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /** @return array{string, int} The code of a seal, and how many records are in it. */
    private function codeOf(AuditSeal $seal, ?string $before, string $key): array
    {
        $hash = hash_init('sha256', HASH_HMAC, $key);
        hash_update($hash, json_encode([$seal->institution_id, $seal->kind, (int) $seal->from_id, (int) $seal->to_id, $seal->left_out ?? [], $seal->came_later ?? [], $before]));
        $count = 0;
        $query = $seal->kind === 'journals'
            ? JournalEntry::withoutGlobalScopes()->where('institution_id', $seal->institution_id)->with(['lines' => fn ($lines) => $lines->withoutGlobalScopes()->orderBy('id')])
                ->where(fn ($rows) => $rows->where(fn ($range) => $range->whereBetween('id', [$seal->from_id, $seal->to_id])->whereNotIn('id', $seal->left_out ?? []))->orWhereIn('id', $seal->came_later ?? []))
            : AuditLog::withoutGlobalScopes()->where('institution_id', $seal->institution_id)->whereBetween('id', [$seal->from_id, $seal->to_id]);
        foreach ($query->orderBy('id')->get() as $record) {
            hash_update($hash, json_encode($seal->kind === 'journals' ? $this->journal($record) : $this->log($record), JSON_INVALID_UTF8_SUBSTITUTE));
            $count++;
        }

        return [hash_final($hash), $count];
    }

    /** @return list<mixed> What may never change in a journal. Its status may: a void is written in the audit trail. */
    private function journal(JournalEntry $journal): array
    {
        return [$journal->id, $journal->journal_no, $journal->entry_date->toDateString(), (string) $journal->description, $journal->reference_type, $journal->reference_id === null ? null : (int) $journal->reference_id, $journal->created_by === null ? null : (int) $journal->created_by, (string) $journal->created_at,
            $journal->lines->map(fn ($line) => [$line->id, (int) $line->coa_id, number_format((float) $line->debit, 2, '.', ''), number_format((float) $line->credit, 2, '.', ''), $line->loan_id === null ? null : (int) $line->loan_id, (string) $line->memo])->all()];
    }

    /** @return list<mixed> */
    private function log(AuditLog $log): array
    {
        return [$log->id, $log->username, $log->action, $log->entity_type, $log->entity_id === null ? null : (int) $log->entity_id, $log->entity_code, $log->summary, $log->ip_address, (string) $log->created_at];
    }
}

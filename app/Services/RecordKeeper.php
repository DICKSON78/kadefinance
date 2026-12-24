<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use App\Support\Records;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Changes and deletes the records of App\Support\Records. A record that anything
 * else points to is never deleted, because its history would go or lose its owner.
 */
class RecordKeeper
{
    public function mayTouch(User $user, string $kind, Model $record): bool
    {
        $rule = Records::get($kind);

        return $user->can($rule['ability']) || (isset($rule['own']) && $rule['own']($user, $record));
    }

    /** Why the record cannot be changed now, or null when it can. */
    public function lockedBecause(string $kind, Model $record): ?string
    {
        return isset(Records::get($kind)['locked']) ? Records::get($kind)['locked']($record) : null;
    }

    /** Why the record can never be deleted in its present state, before looking at where it is used. */
    public function keptBecause(string $kind, Model $record): ?string
    {
        return isset(Records::get($kind)['kept']) ? Records::get($kind)['kept']($record) : null;
    }

    public function delete(string $kind, Model $record): void
    {
        $rule = Records::get($kind);

        DB::transaction(function () use ($kind, $rule, $record): void {
            // Locked so that nobody starts to use the record while it is being deleted.
            $record = $record->newQueryWithoutScopes()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if ($why = $this->keptBecause($kind, $record)) {
                throw ValidationException::withMessages(['general' => $why]);
            }
            if ($used = $this->usedIn($rule['used'], $record)) {
                throw ValidationException::withMessages(['general' => $rule['title']($record).' has '.implode(', ', $used).', so it is kept. '.($rule['instead'] ?? '')]);
            }

            $title = $rule['title']($record);
            if (method_exists($record, 'documents')) {
                // One by one, so that each file is removed from the disk too.
                $record->documents()->withoutGlobalScopes()->get()->each->delete();
            }
            if (isset($rule['before'])) {
                $rule['before']($record);
            }
            $record->delete();
            $this->audit('DELETE', $kind, $record, ucfirst($rule['name'])." deleted: {$title}", $record->getOriginal(), null);
        });
    }

    /** @param  array<string, mixed>  $data */
    public function update(string $kind, Model $record, array $data): void
    {
        $rule = Records::get($kind);

        DB::transaction(function () use ($kind, $rule, $record, $data): void {
            $record = $record->newQueryWithoutScopes()->whereKey($record->getKey())->lockForUpdate()->firstOrFail();

            if ($why = $this->lockedBecause($kind, $record)) {
                throw ValidationException::withMessages(['general' => $why]);
            }

            $record->fill(isset($rule['saving']) ? $rule['saving']($record, $data) : $data);
            $changed = array_keys($record->getDirty());
            if ($changed === []) {
                return;
            }
            $before = Arr::only($record->getOriginal(), $changed);
            $record->save();
            $this->audit('UPDATE', $kind, $record, ucfirst($rule['name']).' changed: '.$rule['title']($record), $before, Arr::only($record->getAttributes(), $changed));
        });
    }

    /**
     * @param  array<string, string>  $places  "table.column" => what people call those rows
     * @return list<string>
     */
    private function usedIn(array $places, Model $record): array
    {
        // Read from the tables themselves: a closed or hidden row still needs its owner.
        return array_values(array_unique(array_filter($places, function (string $place) use ($record): bool {
            [$table, $column] = explode('.', $place);

            return DB::table($table)->where($column, $record->getKey())->exists();
        }, ARRAY_FILTER_USE_KEY)));
    }

    private function audit(string $action, string $kind, Model $record, string $summary, ?array $old, ?array $new): void
    {
        AuditLog::create([
            'user_id' => Auth::id(),
            'username' => Auth::user()?->username ?? 'system',
            'action' => $action,
            'entity_type' => class_basename($record),
            'entity_id' => $record->getKey(),
            'summary' => mb_substr($summary, 0, 255),
            'old_values' => $old === null ? null : Arr::except($old, ['password', 'remember_token', 'two_factor_secret', 'two_factor_recovery_codes']),
            'new_values' => $new,
            'ip_address' => request()->ip(),
            // A deleted institution can no longer be pointed to.
            'institution_id' => $kind === 'institution' ? null : ($record->getAttribute('institution_id') ?? Tenant::currentId()),
        ]);
    }
}

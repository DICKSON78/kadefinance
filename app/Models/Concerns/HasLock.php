<?php

namespace App\Models\Concerns;

use App\Models\OfficeCabinet;
use App\Models\OfficeFile;
use App\Models\User;
use App\Services\OfficeLocks;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Something of the office that a code number closes: without the number not even its name is read. */
trait HasLock
{
    public const HIDDEN_NAME = 'Locked with a code';

    public function initializeHasLock(): void
    {
        $this->mergeHidden(['lock_code']);
    }

    /** @return BelongsTo<User, $this> */
    public function locker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'locked_by');
    }

    /** What the code is on: itself, or the cabinet it stands in. */
    public function lockHolder(): ?self
    {
        return $this->lock_code ? $this : null;
    }

    public function isLocked(): bool
    {
        return $this->lockHolder() !== null;
    }

    /** Whether whoever looks now has not written the code yet. */
    public function isClosedNow(): bool
    {
        $holder = $this->lockHolder();

        return $holder !== null && ! app(OfficeLocks::class)->isOpen($holder);
    }

    /** Its name for a page: hidden until the code is written. */
    public function shownName(): string
    {
        return $this->isClosedNow() ? self::HIDDEN_NAME : $this->plainName();
    }

    /** Its name for a message or the audit trail, which others read: hidden as long as there is a code. */
    public function publicName(): string
    {
        return $this->isLocked() ? self::HIDDEN_NAME : $this->plainName();
    }

    /**
     * What the window that asks for the code has to know (data-code on a link).
     *
     * @return array{kind: string, name: string, by: ?string, open: string, set: string, go: string}
     */
    public function codeAsk(string $go): array
    {
        $holder = $this->lockHolder();
        $kind = match (true) {
            $holder instanceof OfficeCabinet => 'cabinet', $holder instanceof OfficeFile => 'file', default => 'paper'
        };

        return [
            'kind' => $kind, 'name' => (string) ($this->number ?? $this->name), 'by' => $holder?->locker?->name,
            'open' => route('files.locks.open', [$kind, $holder?->id]), 'set' => route('files.locks.set', [$kind, $holder?->id]), 'go' => $go,
        ];
    }

    public function plainName(): string
    {
        return (string) ($this->title ?? $this->name);
    }
}

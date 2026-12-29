<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;

/** Remembers which forms were already sent, so that a double click or a resent page is not saved twice. */
class SaveOnce
{
    /** The page gives every form a number of its own (resources/js/app.js). */
    public const FIELD = '_once';

    public function take(string $form, int $userId): bool
    {
        return Cache::add($this->key($form, $userId), true, now()->addDay());
    }

    /** Nothing was saved, so the same form may be sent again. */
    public function release(string $form, int $userId): void
    {
        Cache::forget($this->key($form, $userId));
    }

    private function key(string $form, int $userId): string
    {
        return "form-sent:{$userId}:".sha1($form);
    }
}

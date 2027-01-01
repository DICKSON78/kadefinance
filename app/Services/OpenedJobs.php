<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Which of the jobs behind the bell its owner has opened. The number on the bell falls when a job is opened or done, whichever comes first. */
class OpenedJobs
{
    private const TABLE = 'opened_jobs';

    /**
     * @param  list<array{icon: string, loans: list<string>}>  $waiting
     */
    public function countNew(User $user, array $waiting): int
    {
        return $this->keys($waiting)->diff(DB::table(self::TABLE)->where('user_id', $user->id)->pluck('job'))->count();
    }

    /**
     * Somebody stands on this page: every alert that leads here is read, and every job here is opened, however they came.
     *
     * @param  list<array{icon: string, url: string, loans: list<string>}>  $waiting
     */
    public function visited(User $user, string $page, array $waiting): void
    {
        $read = $user->unreadNotifications()->where(Alerts::notSupport(...))->get(['id', 'data'])->filter(fn ($alert): bool => $this->isOn($page, (string) ($alert->data['url'] ?? '')))->pluck('id');
        $read->isNotEmpty() && $user->unreadNotifications()->whereKey($read)->update(['read_at' => now()]);

        // A list shows all of its jobs at once.
        $this->remember($user, array_map(fn (array $item): array => $this->isOn($page, $item['url']) ? $item : [...$item, 'loans' => array_filter($item['loans'], fn (string $url): bool => $this->isOn($page, $url))], $waiting));
    }

    /** @param  list<array{icon: string, loans: list<string>}>  $waiting */
    public function remember(User $user, array $waiting): void
    {
        $keys = $this->keys($waiting);
        $keys->isNotEmpty() && DB::table(self::TABLE)->insertOrIgnore($keys->map(fn (string $key): array => ['user_id' => $user->id, 'job' => $key, 'opened_at' => now()])->all());
    }

    /**
     * A job that is done is forgotten, so that the same one counts again if it ever comes back.
     *
     * @param  list<array{icon: string, loans: list<string>}>  $waiting
     */
    public function forgetDone(User $user, array $waiting): void
    {
        DB::table(self::TABLE)->where('user_id', $user->id)->whereNotIn('job', $this->keys($waiting))->delete();
    }

    /** One loan can wait for a decision first and for its money later: the icon tells the two apart. */
    private function keys(array $waiting): Collection
    {
        return collect($waiting)->flatMap(fn (array $item): array => array_map(fn (string $url): string => sha1($item['icon'].'|'.$url), $item['loans']))->unique()->values();
    }

    /** The same page, with at least what the address of the job asks for. */
    private function isOn(string $page, string $url): bool
    {
        [$here, $there] = [parse_url($page), parse_url($url)];
        if (! is_array($here) || ! is_array($there) || ($there['path'] ?? '') === '' || rtrim($here['path'] ?? '', '/') !== rtrim($there['path'], '/')) {
            return false;
        }
        parse_str($here['query'] ?? '', $has);
        parse_str($there['query'] ?? '', $needs);

        return array_diff_assoc(array_map(strval(...), array_filter($needs, is_scalar(...))), array_map(strval(...), array_filter($has, is_scalar(...)))) === [];
    }
}

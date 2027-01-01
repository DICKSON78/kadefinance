<?php

namespace App\Services;

use App\Http\Controllers\SupportController;
use App\Models\Institution;
use App\Models\SupportMessage;
use App\Models\SupportRequest;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/** A talk with the platform that both sides follow while it goes on. The words themselves are kept by SupportDesk. */
class SupportChat
{
    private const HERE = 'support.here';

    /** Seconds after which somebody who no longer asks for news is not looking any more. */
    private const LOOKS = 25;

    public function __construct(private readonly SupportDesk $desk) {}

    /** Somebody of the platform is at work now. */
    public function here(): void
    {
        Cache::put(self::HERE, true, 90);
    }

    public function isHere(): bool
    {
        return Cache::has(self::HERE);
    }

    /** The chat this person is in. One that was closed stays in sight for a while, and writing opens it again. */
    public function of(User $user): ?SupportRequest
    {
        return SupportRequest::where('institution_id', $user->institution_id)->where('created_by', $user->id)->where('kind', SupportRequest::CHAT)
            ->where(fn ($query) => $query->open()->orWhere('closed_at', '>', now()->subHours(12)))->latest('id')->first();
    }

    /** @return array{body: string, page: ?string} */
    public static function words(Request $request): array
    {
        $data = $request->validate(['body' => ['required_without:file', 'nullable', 'string', 'max:4000'], 'page' => ['nullable', 'string', 'max:255'], 'file' => SupportController::FILE], [], ['body' => 'message']);

        return ['body' => trim((string) ($data['body'] ?? '')) ?: 'File', 'page' => $data['page'] ?? null];
    }

    public function write(User $user, Request $request): SupportRequest
    {
        $words = self::words($request);
        $talk = $this->of($user);
        if ($talk) {
            $this->desk->answer($talk, $user, $words['body'], false, $request->file('file'));

            return $talk;
        }

        return $this->desk->ask(Institution::findOrFail($user->institution_id), $user, ['kind' => SupportRequest::CHAT, 'subject' => Str::limit(Str::squish($words['body']), 80), ...$words], $request->file('file'));
    }

    /**
     * What came since the browser last asked. Whoever has the talk open has read it.
     *
     * @return array<string, mixed>
     */
    public function news(SupportRequest $talk, User $user, bool $isPlatform, Request $request): array
    {
        $after = $request->integer('after');
        $last = (int) $talk->messages()->max('id');
        $isOpen = $request->boolean('open');
        // A director who reads the talk of a colleague is not the one who is waited for.
        if ($isOpen && ($isPlatform || $talk->created_by === $user->id)) {
            // The alert is written a moment after the words, so it is looked for each time.
            $this->desk->read($talk, $user);
            Cache::put(self::key($talk, $isPlatform), ['at' => now()->timestamp, 'types' => $request->boolean('types'), 'seen' => $last], now()->addDay());
        }
        $other = self::side($talk, ! $isPlatform);

        return [
            'id' => $talk->id, 'number' => $talk->number, 'isClosed' => ! $talk->isOpen(), 'types' => ($other['types'] ?? false) && self::looks($talk, ! $isPlatform), 'seen' => $other['seen'] ?? 0,
            'here' => $isPlatform ? self::looks($talk, false) : $this->isHere(),
            'unread' => $isOpen ? 0 : $talk->messages()->where('from_platform', ! $isPlatform)->where('id', '>', self::side($talk, $isPlatform)['seen'] ?? 0)->count(),
            'messages' => $last > $after ? $talk->messages()->with('user:id,name')->where('id', '>', $after)->orderByDesc('id')->limit(100)->get()->reverse()->map(fn (SupportMessage $one): array => [
                'id' => $one->id, 'mine' => $one->from_platform === $isPlatform, 'who' => $one->from_platform ? 'FedhaDesk' : ($one->user?->name ?? 'Somebody who left'), 'body' => $one->body,
                'time' => $one->created_at->isToday() ? $one->created_at->format('H:i') : $one->created_at->format('d M, H:i'), 'file' => $one->file_path ? ['url' => route('support.file', $one, absolute: false), 'name' => $one->file_name] : null,
            ])->values()->all() : [],
        ];
    }

    /** That side has the talk on the screen now, so it needs no alert. */
    public static function looks(SupportRequest $talk, bool $isPlatform): bool
    {
        return (self::side($talk, $isPlatform)['at'] ?? 0) > now()->timestamp - self::LOOKS;
    }

    /** @return array{at?: int, types?: bool, seen?: int} */
    private static function side(SupportRequest $talk, bool $isPlatform): array
    {
        return Cache::get(self::key($talk, $isPlatform), []);
    }

    private static function key(SupportRequest $talk, bool $isPlatform): string
    {
        return "support.chat.{$talk->id}.".($isPlatform ? 'platform' : 'office');
    }
}

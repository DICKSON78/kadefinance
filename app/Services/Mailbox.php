<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\CollectionCase;
use App\Models\Letter;
use App\Models\MailDraft;
use App\Models\Mailing;
use App\Models\NotificationLog;
use App\Models\OutgoingMessage;
use App\Models\RepaymentSchedule;
use App\Models\User;
use App\Support\MessageText;
use App\Support\Tenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** What the institution sent, by email and SMS, laid out like a mailbox, and messages written by hand. */
class Mailbox
{
    /** Folder => name and icon. */
    public const FOLDERS = ['inbox' => ['Inbox', 'ph-tray'], 'sent' => ['Sent', 'ph-paper-plane-tilt'], 'starred' => ['Starred', 'ph-star'], 'scheduled' => ['Scheduled', 'ph-clock'], 'drafts' => ['Drafts', 'ph-file'], 'sms' => ['SMS', 'ph-chat-circle-text'], 'failed' => ['Not delivered', 'ph-warning-circle'], 'archive' => ['Archive', 'ph-archive']];

    /** Label => name, colour, and the records such a message is about. */
    public const LABELS = [
        'personal' => ['Written by hand', '#8FC1E3', [Client::class, User::class]], 'statements' => ['Statements', '#6E72A8', [Mailing::class]], 'letters' => ['Letters', '#FCC077', [Letter::class]],
        'reminders' => ['Reminders', '#F69872', [RepaymentSchedule::class, CollectionCase::class]], 'campaigns' => ['Campaigns', '#2F5D5B', [OutgoingMessage::class]],
    ];

    public const MOST = 20;

    public function __construct(private readonly Messenger $messenger, private readonly SmsService $sms) {}

    /**
     * @param  array<string, mixed>  $filter  Any of from, to, subject, words, without, since, until, files and unread.
     * @return Builder<NotificationLog> A folder is a key of FOLDERS or LABELS, or label-7 for a label of their own.
     */
    public function messages(int $institutionId, User $user, string $folder, ?string $search, array $filter = []): Builder
    {
        $has = fn (string $key): bool => filled($filter[$key] ?? null);
        $like = fn (string $key): string => '%'.$filter[$key].'%';

        return NotificationLog::where('institution_id', $institutionId)
            ->when($has('from'), fn ($query) => $query->where(fn ($any) => $any->where('from_email', 'like', $like('from'))->orWhere('from_name', 'like', $like('from'))))
            ->when($has('to'), fn ($query) => $query->where(fn ($any) => $any->where('recipient', 'like', $like('to'))->orWhere('people', 'like', $like('to'))
                ->orWhereIn('recipient', Client::where('email', '!=', '')->where(fn ($name) => $name->where('first_name', 'like', $like('to'))->orWhere('last_name', 'like', $like('to')))->select('email'))))
            ->when($has('subject'), fn ($query) => $query->where('subject', 'like', $like('subject')))
            ->when($has('words'), fn ($query) => $query->where('content', 'like', $like('words')))
            ->when($has('without'), fn ($query) => $query->where('content', 'not like', $like('without'))->where(fn ($none) => $none->whereNull('subject')->orWhere('subject', 'not like', $like('without'))))
            ->when($has('since'), fn ($query) => $query->whereDate('sent_at', '>=', $filter['since']))
            ->when($has('until'), fn ($query) => $query->whereDate('sent_at', '<=', $filter['until']))
            ->when($has('files'), fn ($query) => $query->whereNotNull('files'))
            ->when($has('unread'), fn ($query) => $query->where('direction', 'in')->whereNull('read_at'))
            ->when($folder === 'inbox', fn ($query) => $query->where('direction', 'in')->whereNull('archived_at'))
            ->when($folder === 'archive', fn ($query) => $query->where('direction', 'in')->whereNotNull('archived_at'))
            ->when(str_starts_with($folder, 'label-'), fn ($query) => $query->where('mail_label_id', (int) substr($folder, 6)))
            ->when($folder === 'sent', fn ($query) => $query->where('channel', 'email')->where('status', 'Sent'))
            ->when($folder === 'sms', fn ($query) => $query->where('channel', 'sms'))
            ->when($folder === 'failed', fn ($query) => $query->where('direction', 'out')->where('status', '!=', 'Sent'))
            ->when($folder === 'starred', fn ($query) => $query->whereIn('id', DB::table('mail_stars')->where('user_id', $user->id)->select('notification_log_id')))
            ->when(isset(self::LABELS[$folder]), fn ($query) => $query->where('direction', 'out')->where(fn ($about) => $about->whereIn('related_type', self::LABELS[$folder][2] ?? [])->when($folder === 'personal', fn ($about) => $about->orWhereNull('related_type'))))
            ->when($search, fn ($query) => $query->where(fn ($any) => $any->where('recipient', 'like', "%{$search}%")->orWhere('subject', 'like', "%{$search}%")->orWhere('content', 'like', "%{$search}%")->orWhere('from_email', 'like', "%{$search}%")->orWhere('from_name', 'like', "%{$search}%")
                ->orWhereIn('recipient', Client::where('email', '!=', '')->where(fn ($name) => $name->where('first_name', 'like', "%{$search}%")->orWhere('last_name', 'like', "%{$search}%"))->select('email'))));
    }

    public static function labelOf(NotificationLog $message): string
    {
        foreach (self::LABELS as $key => [, , $types]) {
            if (in_array($message->related_type, $types, true)) {
                return $key;
            }
        }

        return 'personal';
    }

    /**
     * Who the messages went to, by address or phone.
     *
     * @param  iterable<NotificationLog>  $messages
     * @return array<string, Client> By the last nine figures of a phone, or by email.
     */
    public function people(iterable $messages): array
    {
        $addresses = collect($messages)->map(fn (NotificationLog $message) => self::other($message))->filter()->unique();
        $emails = $addresses->filter(fn (string $to) => str_contains($to, '@'));
        $phones = $addresses->reject(fn (string $to) => str_contains($to, '@'));
        $people = Client::whereIn('email', $emails)->get()->keyBy(fn (Client $client) => mb_strtolower($client->email))->all();
        foreach ($phones as $phone) {
            if ($client = Client::withPhone($phone)->first()) {
                $people[self::key($phone)] = $client;
            }
        }

        return $people;
    }

    /** The one on the other side: who wrote it, or who got it. */
    public static function other(NotificationLog $message): string
    {
        return (string) ($message->isIncoming() ? $message->from_email : $message->recipient);
    }

    public static function key(string $address): string
    {
        return str_contains($address, '@') ? mb_strtolower($address) : substr((string) preg_replace('/\D/', '', $address), -9);
    }

    /**
     * Sends what was written and lets go of the draft. People get it one by one, so nobody sees who else got it,
     * unless the writer sends it to all together.
     *
     * @return array{sent: int, failed: int}
     */
    public function send(MailDraft $draft): array
    {
        $isSms = $draft->channel === 'sms';
        $to = $this->reached($draft->recipients ?? []);
        $files = [];
        foreach ($draft->attached()->where('is_inline', false)->get() as $file) {
            $files[isset($files[$file->name]) ? $file->id.'-'.$file->name : $file->name] = $file->contents();
        }
        $copies = fn (?array $people): array => array_values(array_column($this->reached($people ?? []), 'address'));
        $more = ['cc' => $copies($draft->cc), 'bcc' => $copies($draft->bcc), 'answers' => $draft->answer_to ? NotificationLog::where('institution_id', $draft->institution_id)->find($draft->answer_to) : null, 'label' => $draft->mail_label_id, 'author' => $draft->user_id];
        $isTogether = ! $isSms && $to !== [] && ($draft->is_together || $more['cc'] || $more['bcc']);
        $done = ['sent' => 0, 'failed' => 0];

        foreach ($isTogether ? [$to] : array_map(fn (array $one) => [$one], $to) as $group) {
            $clients = array_values(array_filter(array_column($group, 'client')));
            $client = count($clients) === 1 ? $clients[0] : null;
            $fill = fn (string $text, bool $isHtml = false): string => $client ? MessageText::fill($text, $client, isHtml: $isHtml) : $text;
            $isSent = $isSms
                ? $this->sms->send((string) $client?->phone, $fill((string) $draft->body), $draft->institution_id, $client)->status === 'Sent'
                : $this->messenger->email(array_column($group, 'address'), $fill((string) $draft->subject), $fill((string) $draft->body), $draft->institution_id, $client, $files, ['html' => $draft->html === null ? null : $fill($draft->html, true)] + $more);
            $done[$isSent ? 'sent' : 'failed'] += count($group);
            foreach ($clients as $one) {
                AuditLog::record('SEND', $one, $one->client_no, ($isSms ? 'SMS' : 'Email: '.$draft->subject).($isSent ? '' : ', not delivered'));
            }
        }
        // Pictures inside the text stay: the kept message shows them.
        $draft->attached()->where('is_inline', true)->update(['mail_draft_id' => null, 'notification_log_id' => NotificationLog::where('institution_id', $draft->institution_id)->where('created_by', $draft->user_id)->where('direction', 'out')->latest('id')->value('id')]);
        $this->discard($draft);

        return $done;
    }

    /** Messages whose time has come. */
    public function sendDue(): int
    {
        $sent = 0;
        foreach (MailDraft::whereNotNull('send_at')->where('send_at', '<=', now())->whereNull('sending_at')->orderBy('send_at')->limit(50)->get() as $draft) {
            // Two workers never send the same one.
            if (MailDraft::whereKey($draft->id)->whereNull('sending_at')->update(['sending_at' => now()]) === 0) {
                continue;
            }
            Tenant::set($draft->institution_id);
            try {
                $sent += $this->send($draft)['sent'];
            } catch (\Throwable $e) {
                report($e);
                // Back among the drafts, where the writer sees that it did not go.
                MailDraft::whereKey($draft->id)->update(['send_at' => null, 'sending_at' => null]);
            } finally {
                Tenant::clear();
            }
        }

        return $sent;
    }

    public function discard(MailDraft $draft): void
    {
        $draft->attached()->get()->each->delete();
        $draft->delete();
    }

    /**
     * @param  list<array{value: string, name: string}>  $people
     * @return list<array{address: string, client: ?Client}>
     */
    private function reached(array $people): array
    {
        $values = array_unique(array_column($people, 'value'));
        $clients = Client::whereKey(collect($values)->filter(fn (string $one) => str_starts_with($one, 'client:'))->map(fn (string $one) => (int) substr($one, 7)))->get()->keyBy('id');

        return array_values(array_filter(array_map(function (string $one) use ($clients): ?array {
            $client = str_starts_with($one, 'client:') ? $clients->get((int) substr($one, 7)) : null;

            return $client || ! str_starts_with($one, 'client:') ? ['address' => (string) ($client->email ?? $one), 'client' => $client] : null;
        }, $values)));
    }

    /** @return array<string, int> What each folder that asks for attention holds. */
    public function counts(int $institutionId, User $user): array
    {
        $own = fn () => MailDraft::where('institution_id', $institutionId)->where('user_id', $user->id);

        return ['inbox' => $this->messages($institutionId, $user, 'inbox', null)->whereNull('read_at')->count(), 'failed' => $this->messages($institutionId, $user, 'failed', null)->where('sent_at', '>=', now()->subDays(30))->count(), 'scheduled' => Mailing::where('is_active', true)->count() + $own()->whereNotNull('send_at')->count(), 'drafts' => $own()->whereNull('send_at')->count()];
    }
}

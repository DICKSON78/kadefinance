<?php

namespace App\Services\Mail;

use App\Models\Client;
use App\Models\InstitutionSetting;
use App\Models\MailAccount;
use App\Models\MailFile;
use App\Models\NotificationLog;
use App\Services\Alerts;
use App\Support\SafeHtml;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Brings the mail of each institution in from its own mail server. */
class Inbox
{
    private const FIRST_DAYS = 30;

    private const AT_ONCE = 60;

    private const LARGEST = 26_214_400;

    public function __construct(private readonly ImapClient $server, private readonly MimeReader $reader, private readonly Alerts $alerts) {}

    /** @return array{host: string, port: int, user: string, password: string, isTls: bool}|null Never the account of the platform: each institution reads only its own mail. */
    public static function account(int $institutionId): ?array
    {
        $own = InstitutionSetting::where('institution_id', $institutionId)->whereIn('setting_key', ['imap_host', 'imap_port', 'imap_security', 'imap_username', 'imap_password', 'smtp_username', 'smtp_password'])->pluck('setting_value', 'setting_key');
        if (blank($own->get('imap_host'))) {
            return null;
        }
        $isTls = $own->get('imap_security') !== 'starttls';

        return ['host' => $own['imap_host'], 'port' => (int) ($own->get('imap_port') ?: ($isTls ? 993 : 143)), 'isTls' => $isTls, 'user' => (string) ($own->get('imap_username') ?: $own->get('smtp_username')), 'password' => (string) ($own->get('imap_password') ?: $own->get('smtp_password'))];
    }

    public function fetchAll(): int
    {
        return InstitutionSetting::where('setting_key', 'imap_host')->where('setting_value', '!=', '')->pluck('institution_id')->sum(fn (int $id) => $this->fetch($id));
    }

    /** @return int How many new messages came. What went wrong is kept with the account. */
    public function fetch(int $institutionId): int
    {
        $account = self::account($institutionId);
        $lock = Cache::lock("mail-inbox-{$institutionId}", 300);
        if (! $account || ! $lock->get()) {
            return 0;
        }
        $state = MailAccount::firstOrCreate(['institution_id' => $institutionId]);
        $new = 0;
        $unread = 0;
        $problem = null;
        try {
            $this->server->open($account['host'], $account['port'], $account['user'], $account['password'], $account['isTls']);
            $inbox = $this->server->inbox();
            // The server numbered its messages anew, or this is the first time.
            $isFresh = $state->uid_validity !== null && (int) $state->uid_validity === $inbox['validity'] ? false : (bool) $state->fill(['uid_validity' => $inbox['validity'], 'last_uid' => 0]);
            $uids = $isFresh ? $this->server->since(now()->subDays(self::FIRST_DAYS)) : $this->server->after((int) $state->last_uid);
            foreach (array_slice($uids, 0, self::AT_ONCE) as $uid) {
                $message = $this->server->message($uid, self::LARGEST);
                try {
                    $kept = $this->keep($institutionId, $uid, $message);
                } catch (\Throwable $e) {
                    // One broken message must not hold back all that come after it.
                    report($e);
                    $kept = NotificationLog::create(['institution_id' => $institutionId, 'channel' => 'email', 'direction' => 'in', 'status' => 'Received', 'recipient' => '', 'subject' => 'A message that could not be read', 'content' => 'Open it in your mail account.', 'sent_at' => now(), 'imap_uid' => $uid]);
                }
                if ($kept) {
                    $new++;
                    $unread += $kept->read_at === null ? 1 : 0;
                }
                $state->fill(['last_uid' => $uid])->save();
            }
            $this->markRead($institutionId, $state);
        } catch (\Throwable $e) {
            report($e);
            $problem = Str::limit($e instanceof \RuntimeException && $e::class === \RuntimeException::class ? $e->getMessage() : 'The mail could not be brought in.', 180);
        } finally {
            $this->server->close();
            $state->fill(['checked_at' => now(), 'problem' => $problem])->save();
            $lock->release();
        }
        if ($unread) {
            $this->alerts->mailCame($institutionId, $unread);
        }

        return $new;
    }

    /** Opens the inbox and closes it again. Throws a \RuntimeException that says what is wrong. */
    public function check(int $institutionId): int
    {
        $account = self::account($institutionId) ?? throw new \RuntimeException('Write the server of the incoming mail first.');
        try {
            $this->server->open($account['host'], $account['port'], $account['user'], $account['password'], $account['isTls']);

            return $this->server->inbox()['count'];
        } finally {
            $this->server->close();
        }
    }

    /** @param  array{raw: string, isSeen: bool, size: int}  $message */
    private function keep(int $institutionId, int $uid, array $message): ?NotificationLog
    {
        $mail = $this->reader->read($message['raw']);
        $isKnown = $mail['message_id'] && NotificationLog::where('institution_id', $institutionId)->where('direction', 'in')->where('message_id', Str::limit($mail['message_id'], 191, ''))->exists();
        if ($isKnown) {
            return null;
        }
        $client = $mail['from']['email'] === '' ? null : Client::withoutGlobalScopes()->where('institution_id', $institutionId)->where('email', $mail['from']['email'])->first();
        $before = $mail['refers'] === [] ? null : NotificationLog::where('institution_id', $institutionId)->whereIn('message_id', $mail['refers'])->latest('id')->first();

        return DB::transaction(function () use ($institutionId, $uid, $message, $mail, $client, $before): NotificationLog {
            $text = $mail['text'] !== '' ? $mail['text'] : SafeHtml::text($mail['html']);
            $kept = NotificationLog::create([
                'institution_id' => $institutionId, 'channel' => 'email', 'direction' => 'in', 'status' => 'Received', 'recipient' => Str::limit($mail['to'][0] ?? '', 191, ''), 'people' => ['to' => $mail['to'], 'cc' => $mail['cc'], 'reply_to' => $mail['reply_to']],
                'from_name' => Str::limit($mail['from']['name'], 188, ''), 'from_email' => Str::limit($mail['from']['email'], 191, ''), 'subject' => Str::limit($mail['subject'], 250, ''),
                'content' => Str::limit($message['size'] > self::LARGEST ? 'This message is larger than 25 MB. Open it in your mail account.' : $text, 15000), 'sent_at' => $mail['date'] && $mail['date']->isPast() ? $mail['date'] : now(), 'read_at' => $message['isSeen'] ? now() : null,
                'message_id' => $mail['message_id'] ? Str::limit($mail['message_id'], 191, '') : null, 'thread_id' => $before ? ($before->thread_id ?? $before->id) : null, 'imap_uid' => $uid, 'related_type' => $client ? Client::class : null, 'related_id' => $client?->id,
            ]);
            $html = $mail['html'];
            foreach ($mail['files'] as $file) {
                $isInline = $file['cid'] !== null && str_contains($html, 'cid:'.$file['cid']);
                $stored = MailFile::keep($institutionId, $file['name'], $file['contents'], ['notification_log_id' => $kept->id, 'is_inline' => $isInline]);
                if ($isInline) {
                    $html = str_replace('cid:'.$file['cid'], $stored->url(), $html);
                }
            }
            $names = $kept->attached()->where('is_inline', false)->pluck('name')->all();
            $kept->update(['html' => $html !== '' ? $html : null, 'files' => $names ?: null]);

            return $kept;
        });
    }

    /** What was read here is marked as read on the server too. */
    private function markRead(int $institutionId, MailAccount $state): void
    {
        $uids = NotificationLog::where('institution_id', $institutionId)->where('direction', 'in')->whereNotNull('imap_uid')->where('imap_uid', '<=', $state->last_uid)
            ->where('read_at', '>=', $state->checked_at?->subMinute() ?? now()->subMinute())->pluck('imap_uid')->all();
        if ($uids !== []) {
            $this->server->markSeen($uids);
        }
    }
}

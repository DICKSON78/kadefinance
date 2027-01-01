<?php

namespace App\Services;

use App\Mail\PlainMessage;
use App\Models\Client;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\MailFile;
use App\Models\NotificationLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/** Sends SMS and email in the name of an institution, and keeps what was sent. */
class Messenger
{
    /** @var array<string, mixed>|null */
    private ?array $platformMail = null;

    /** The institution whose mail account is in use now; false before the first. */
    private int|false|null $mailOf = false;

    public function __construct(private SmsService $sms) {}

    /**
     * @param  string  $channel  sms, email or both.
     * @param  array<string, string>  $files  Go with the email: file name => contents.
     * @return int How many messages left without a problem.
     */
    public function toClient(Client $client, string $channel, string $subject, string $text, ?Model $about = null, array $files = []): int
    {
        $sent = 0;
        if ($channel !== 'email' && filled($client->phone)) {
            $sent += $this->sms->send($client->phone, $text, $client->institution_id, $about)->status === 'Sent' ? 1 : 0;
        }
        if ($channel !== 'sms' && filled($client->email)) {
            $sent += $this->email($client->email, $subject, $text, $client->institution_id, $about, $files) ? 1 : 0;
        }

        return $sent;
    }

    /**
     * @param  string|list<string>  $to  Several people get one message together and see each other.
     * @param  array<string, string>  $files  File name => contents.
     * @param  array{html?: ?string, cc?: list<string>, bcc?: list<string>, answers?: ?NotificationLog, label?: ?int, author?: ?int, kept?: string}  $more  With kept, only those words stay in the list of messages and no file does.
     */
    public function email(string|array $to, string $subject, string $text, ?int $institutionId, ?Model $about = null, array $files = [], array $more = []): bool
    {
        $to = array_values((array) $to);
        $html = $more['html'] ?? null;
        $answers = $more['answers'] ?? null;
        $problem = null;
        $number = null;
        try {
            $this->useMailOf($institutionId);
            $number = Str::uuid().'@'.(Str::after((string) config('mail.from.address'), '@') ?: 'localhost');
            [$dressed, $pictures] = $this->pictures($html, $institutionId);
            Mail::to($to)->cc($more['cc'] ?? [])->bcc($more['bcc'] ?? [])->send(new PlainMessage($subject, $text, (string) (Institution::withoutGlobalScopes()->find($institutionId)?->name ?? config('app.name')), $files, $dressed, $pictures, $number, $answers?->message_id));
        } catch (\Throwable $e) {
            report($e);
            $problem = $e->getMessage();
        }
        $kept = NotificationLog::create([
            'institution_id' => $institutionId, 'channel' => 'email', 'recipient' => $to[0], 'subject' => $subject, 'content' => $more['kept'] ?? $text, 'status' => $problem === null ? 'Sent' : 'Failed',
            'error' => $problem, 'related_type' => $about ? $about::class : null, 'related_id' => $about?->getKey(), 'sent_at' => now(),
            'files' => $files === [] ? null : array_map('strval', array_keys($files)), 'created_by' => $more['author'] ?? Auth::id(), 'html' => $html, 'message_id' => $number, 'mail_label_id' => $more['label'] ?? null,
            'people' => count($to) > 1 || ($more['cc'] ?? []) || ($more['bcc'] ?? []) ? ['to' => $to, 'cc' => $more['cc'] ?? [], 'bcc' => $more['bcc'] ?? []] : null, 'thread_id' => $answers ? ($answers->thread_id ?? $answers->id) : null,
        ]);
        foreach (isset($more['kept']) ? [] : $files as $name => $contents) {
            MailFile::keep($institutionId, (string) $name, $contents, ['notification_log_id' => $kept->id]);
        }

        return $problem === null;
    }

    /**
     * Pictures inside the text are kept here; an email has to carry them along.
     *
     * @return array{?string, array<string, array{contents: string, mime: string}>}
     */
    private function pictures(?string $html, ?int $institutionId): array
    {
        $pictures = [];
        $dressed = $html === null ? null : preg_replace_callback('#src="(?:https?://[^/"]+)?/campaigns/mailings/files/(\d+)"#', function (array $found) use (&$pictures, $institutionId): string {
            $file = MailFile::withoutGlobalScopes()->where('institution_id', $institutionId)->find((int) $found[1]);
            if (! $file || $file->look() !== 'picture') {
                return 'src=""';
            }
            $pictures["picture{$file->id}"] = ['contents' => $file->contents(), 'mime' => $file->mime];

            return "src=\"cid:picture{$file->id}\"";
        }, $html);

        return [$dressed, $pictures];
    }

    /**
     * Send as the institution when it saved its own SMTP account, else as the
     * platform. Starts from the original configuration every time so one
     * institution's credentials are never reused for the next.
     */
    public function useMailOf(?int $institutionId): void
    {
        if ($this->mailOf === $institutionId) {
            return;
        }
        $this->mailOf = $institutionId;
        $this->platformMail ??= config('mail');
        $settings = InstitutionSetting::group($institutionId, 'smtp_host', ['smtp_port', 'smtp_username', 'smtp_password', 'smtp_from_address', 'smtp_from_name']);
        config(['mail' => $this->platformMail]);

        if (filled($settings['smtp_host'])) {
            config([
                'mail.default' => 'smtp',
                'mail.mailers.smtp.host' => $settings['smtp_host'],
                'mail.mailers.smtp.port' => (int) ($settings['smtp_port'] ?: 587),
                'mail.mailers.smtp.timeout' => 20,
                'mail.mailers.smtp.username' => (string) $settings['smtp_username'],
                'mail.mailers.smtp.password' => (string) $settings['smtp_password'],
                'mail.from.address' => $settings['smtp_from_address'] ?: (filter_var($settings['smtp_username'], FILTER_VALIDATE_EMAIL) ?: config('mail.from.address')),
                'mail.from.name' => $settings['smtp_from_name'] ?: config('mail.from.name'),
            ]);
        }

        Mail::forgetMailers();
    }
}

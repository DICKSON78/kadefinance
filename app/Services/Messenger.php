<?php

namespace App\Services;

use App\Mail\PlainMessage;
use App\Models\Client;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\NotificationLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Mail;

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
     * @return int How many messages left without a problem.
     */
    public function toClient(Client $client, string $channel, string $subject, string $text, ?Model $about = null): int
    {
        $sent = 0;
        if ($channel !== 'email' && filled($client->phone)) {
            $sent += $this->sms->send($client->phone, $text, $client->institution_id, $about)->status === 'Sent' ? 1 : 0;
        }
        if ($channel !== 'sms' && filled($client->email)) {
            $sent += $this->email($client->email, $subject, $text, $client->institution_id, $about) ? 1 : 0;
        }

        return $sent;
    }

    /** @param  array<string, string>  $files  File name => contents. */
    public function email(string $to, string $subject, string $text, ?int $institutionId, ?Model $about = null, array $files = []): bool
    {
        $problem = null;
        try {
            $this->useMailOf($institutionId);
            Mail::to($to)->send(new PlainMessage($subject, $text, (string) (Institution::withoutGlobalScopes()->find($institutionId)?->name ?? config('app.name')), $files));
        } catch (\Throwable $e) {
            report($e);
            $problem = $e->getMessage();
        }
        NotificationLog::create([
            'institution_id' => $institutionId, 'channel' => 'email', 'recipient' => $to, 'subject' => $subject, 'content' => $text, 'status' => $problem === null ? 'Sent' : 'Failed',
            'error' => $problem, 'related_type' => $about ? $about::class : null, 'related_id' => $about?->getKey(), 'sent_at' => now(),
        ]);

        return $problem === null;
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
                'mail.mailers.smtp.username' => (string) $settings['smtp_username'],
                'mail.mailers.smtp.password' => (string) $settings['smtp_password'],
                'mail.from.address' => $settings['smtp_from_address'] ?: config('mail.from.address'),
                'mail.from.name' => $settings['smtp_from_name'] ?: config('mail.from.name'),
            ]);
        }

        Mail::forgetMailers();
    }
}

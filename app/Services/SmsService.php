<?php

namespace App\Services;

use App\Models\InstitutionSetting;
use App\Models\NotificationLog;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * SMS notification service.
 *
 * Gateway is chosen by the institution's sms_gateway setting, falling back to
 * the platform's:
 *   - log             – record the message locally (default; no real send)
 *   - africastalking  – POST to the Africa's Talking HTTP API
 *   - twilio          – POST to the Twilio Programmable SMS API
 * A test phone whitelist (sms_phone_whitelist) can restrict real delivery.
 */
class SmsService
{
    public function send(string $phone, string $message, ?int $institutionId = null, $related = null): NotificationLog
    {
        $recipient = preg_replace('/[^0-9+]/', '', $phone) ?: $phone;

        $settings = InstitutionSetting::group($institutionId, 'sms_gateway', ['sms_username', 'sms_api_key', 'sms_sender_id', 'sms_phone_whitelist']);
        $gateway = $settings['sms_gateway'] ?: 'log';
        $whitelist = $this->whitelist($settings['sms_phone_whitelist']);

        if ($whitelist !== null && ! in_array($this->e164($recipient), $whitelist, true)) {
            return $this->log($recipient, $message, $institutionId, $related, 'Skipped', 'Phone not in SMS whitelist');
        }

        if ($gateway !== 'log' && (blank($settings['sms_username']) || blank($settings['sms_api_key']))) {
            return $this->log($recipient, $message, $institutionId, $related, 'Failed', 'The SMS username or API key is missing in Settings.');
        }

        $status = 'Sent';
        $error = null;

        try {
            $this->dispatch($gateway, $recipient, $message, $settings);
        } catch (\Throwable $e) {
            $status = 'Failed';
            $error = $e->getMessage();
            Log::error('SMS send failed', ['to' => $recipient, 'gateway' => $gateway, 'error' => $error]);
        }

        return $this->log($recipient, $message, $institutionId, $related, $status, $error);
    }

    /** @param  array<string, ?string>  $settings */
    protected function dispatch(string $gateway, string $recipient, string $message, array $settings): void
    {
        switch ($gateway) {
            case 'africastalking':
                $username = (string) $settings['sms_username'];
                $response = Http::timeout(15)->asForm()->acceptJson()->withHeaders(['apiKey' => (string) $settings['sms_api_key']])
                    ->post('https://api.'.($username === 'sandbox' ? 'sandbox.' : '').'africastalking.com/version1/messaging', array_filter([
                        'username' => $username,
                        'to' => $this->e164($recipient),
                        'message' => $message,
                        'from' => $settings['sms_sender_id'],
                    ]))->throw();

                // The request can succeed while the message itself is refused (no credit, bad number).
                $answer = $response->json('SMSMessageData.Recipients.0.status') ?? $response->json('SMSMessageData.Message') ?? 'No answer';
                if ($answer !== 'Success') {
                    throw new \RuntimeException("Africa's Talking: {$answer}");
                }
                break;

            case 'twilio':
                $sid = (string) $settings['sms_username'];
                Http::timeout(15)->asForm()->withBasicAuth($sid, (string) $settings['sms_api_key'])
                    ->post('https://api.twilio.com/2010-04-01/Accounts/'.$sid.'/Messages.json', [
                        'From' => $settings['sms_sender_id'],
                        'To' => $this->e164($recipient),
                        'Body' => $message,
                    ])->throw();
                break;

            case 'log':
            default:
                Log::info('SMS notification', [
                    'to' => $recipient,
                    'message' => $message,
                    'gateway' => 'log',
                ]);
        }
    }

    protected function whitelist(?string $value): ?array
    {
        $raw = trim((string) $value);

        if ($raw === '') {
            return null;
        }

        return array_map(
            fn ($p) => $this->e164(trim($p)),
            array_filter(array_map('trim', explode(',', $raw)))
        );
    }

    protected function e164(string $phone): string
    {
        $digits = ltrim(preg_replace('/[^0-9]/', '', $phone), '0');

        if (strlen($digits) === 9) {
            $digits = '255'.$digits;
        }

        return '+'.$digits;
    }

    protected function log(string $recipient, string $message, ?int $institutionId, $related, string $status, ?string $error): NotificationLog
    {
        return NotificationLog::create([
            'institution_id' => $institutionId,
            'channel' => 'sms',
            'recipient' => $recipient,
            'subject' => 'SMS',
            'content' => $message,
            'status' => $status,
            'error' => $error,
            'related_type' => $related ? get_class($related) : null,
            'related_id' => $related?->id,
            'sent_at' => now(),
        ]);
    }
}

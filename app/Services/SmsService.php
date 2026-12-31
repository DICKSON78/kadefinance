<?php

namespace App\Services;

use App\Models\InstitutionSetting;
use App\Models\NotificationLog;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * SMS notification service.
 *
 * Gateway is chosen by the institution's sms_gateway setting, falling back to
 * the platform's:
 *   - log             – record the message locally (default; no real send)
 *   - africastalking  – POST to the Africa's Talking HTTP API
 *   - macksms         – POST to the MackSMS API (Tanzania); the username is the secret key, the API key is the secret code
 *   - twilio          – POST to the Twilio Programmable SMS API
 * A test phone whitelist (sms_phone_whitelist) can restrict real delivery.
 */
class SmsService
{
    /** What the gateway calls the message it just took, so that we can ask later what became of it. */
    protected ?string $reference = null;

    public function send(string $phone, string $message, ?int $institutionId = null, $related = null, ?string $kept = null): NotificationLog
    {
        // A secret, such as a code, is sent but not kept where staff can read it.
        $kept ??= $message;
        $recipient = preg_replace('/[^0-9+]/', '', $phone) ?: $phone;

        $settings = InstitutionSetting::group($institutionId, 'sms_gateway', ['sms_username', 'sms_api_key', 'sms_sender_id', 'sms_phone_whitelist']);
        $gateway = $settings['sms_gateway'] ?: 'log';
        $whitelist = $this->whitelist($settings['sms_phone_whitelist']);

        if ($whitelist !== null && ! in_array($this->e164($recipient), $whitelist, true)) {
            return $this->log($recipient, $kept, $institutionId, $related, 'Skipped', 'Phone not in SMS whitelist');
        }

        if ($gateway !== 'log' && (blank($settings['sms_username']) || blank($settings['sms_api_key']))) {
            return $this->log($recipient, $kept, $institutionId, $related, 'Failed', 'The SMS username or API key is missing in Settings.');
        }

        $status = 'Sent';
        $error = null;
        $this->reference = null;

        try {
            $this->dispatch($gateway, $recipient, $message, $settings);
        } catch (\Throwable $e) {
            $status = 'Failed';
            $error = $e->getMessage();
            Log::error('SMS send failed', ['to' => $recipient, 'gateway' => $gateway, 'error' => $error]);
        }

        $log = $this->log($recipient, $kept, $institutionId, $related, $status, $error);
        if ($status === 'Sent' && $this->reference !== null) {
            $log->update(['gateway' => $gateway, 'gateway_ref' => $this->reference, 'delivery' => SmsDelivery::WAITING]);
        }

        return $log;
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

            case 'macksms':
                // Error codes are not in their manual, so whatever is not plainly accepted counts as failed.
                $answer = $this->mackSms($settings)->post('text', [
                    'request_type' => 'single_sms', 'sender_id' => (string) $settings['sms_sender_id'], 'phone' => ltrim($this->e164($recipient), '+'), 'message' => $message,
                ]);
                $row = $answer->json('sms_data.0');
                if (! $answer->successful() || $answer->json('success') !== true || ($row['action_status'] ?? false) !== true) {
                    throw new \RuntimeException('MackSMS: '.($row['description'] ?? $row['status'] ?? $answer->json('message') ?: 'error '.$answer->status()));
                }
                $this->reference = filled($row['messageID'] ?? null) ? (string) $row['messageID'] : null;
                break;

            case 'twilio':
                $sid = (string) $settings['sms_username'];
                $answer = Http::timeout(15)->asForm()->withBasicAuth($sid, (string) $settings['sms_api_key'])
                    ->post('https://api.twilio.com/2010-04-01/Accounts/'.$sid.'/Messages.json', [
                        'From' => $settings['sms_sender_id'],
                        'To' => $this->e164($recipient),
                        'Body' => $message,
                    ])->throw();
                $this->reference = $answer->json('sid');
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

    /**
     * What is left on the MackSMS account, and the names it may send as. Null when another gateway is in use.
     *
     * @return array{balance: float, senders: list<string>}|null
     *
     * @throws \RuntimeException when the account cannot be read
     */
    public function account(?int $institutionId): ?array
    {
        $settings = InstitutionSetting::group($institutionId, 'sms_gateway', ['sms_username', 'sms_api_key']);
        if ($settings['sms_gateway'] !== 'macksms') {
            return null;
        }
        [$balance, $senders] = [$this->mackSms($settings)->get('balance'), $this->mackSms($settings)->get('senders')];
        foreach ([$balance, $senders] as $answer) {
            if ($answer->json('success') !== true) {
                throw new \RuntimeException('MackSMS: '.($answer->json('message') ?: 'error '.$answer->status()));
            }
        }

        return ['balance' => (float) $balance->json('sms_balance'), 'senders' => array_values(array_filter(array_column($senders->json('senderids') ?? [], 'sender_id')))];
    }

    /** @param  array<string, ?string>  $settings */
    private function mackSms(array $settings): PendingRequest
    {
        return Http::baseUrl('https://macksms.co.tz/portal/api')->timeout(15)->withoutRedirecting()->acceptJson()->asJson()->withBasicAuth((string) $settings['sms_username'], (string) $settings['sms_api_key']);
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
            'created_by' => Auth::id(),
        ]);
    }
}

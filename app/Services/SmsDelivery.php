<?php

namespace App\Services;

use App\Models\InstitutionSetting;
use App\Models\NotificationLog;
use Illuminate\Support\Facades\Http;

/**
 * Asks the gateway what became of each SMS. We ask instead of being told, so no address is open to
 * whoever wants to report a message as delivered. Africa's Talking has no such question, only a callback.
 */
class SmsDelivery
{
    public const WAITING = 'Waiting';

    public const DELIVERED = 'Delivered';

    public const LOST = 'Lost';

    /** After this long nobody knows any more. */
    private const DAYS = 3;

    private const AT_ONCE = 100;

    public function check(): int
    {
        NotificationLog::withoutGlobalScopes()->where('delivery', self::WAITING)->where('sent_at', '<', now()->subDays(self::DAYS))
            ->update(['delivery' => null, 'delivery_note' => 'The gateway never said what became of it']);

        $settled = 0;
        // A gateway that is down is not asked for the other messages too.
        $down = [];
        $waiting = NotificationLog::withoutGlobalScopes()->where('delivery', self::WAITING)->where('sent_at', '<', now()->subMinute())->orderBy('updated_at')->limit(self::AT_ONCE)->get();
        foreach ($waiting as $log) {
            $who = $log->institution_id.'|'.$log->gateway;
            if (isset($down[$who])) {
                continue;
            }
            try {
                $found = $this->ask($log);
            } catch (\Throwable $e) {
                report($e);
                $down[$who] = true;

                continue;
            }
            // Asked now, so that the others have their turn first.
            $log->forceFill(['updated_at' => now(), ...($found ?? [])])->save();
            $settled += $found ? 1 : 0;
        }

        return $settled;
    }

    /** @return array{delivery: string, delivery_note: ?string, delivered_at: mixed}|null Null while it is still on its way. */
    private function ask(NotificationLog $log): ?array
    {
        $settings = InstitutionSetting::group($log->institution_id, 'sms_gateway', ['sms_username', 'sms_api_key']);
        if ($settings['sms_gateway'] !== $log->gateway) {
            return ['delivery' => self::LOST, 'delivery_note' => 'Unknown: the SMS account was changed since', 'delivered_at' => null];
        }
        [$user, $key] = [(string) $settings['sms_username'], (string) $settings['sms_api_key']];

        if ($log->gateway === 'twilio') {
            $answer = Http::timeout(10)->acceptJson()->withBasicAuth($user, $key)->get("https://api.twilio.com/2010-04-01/Accounts/{$user}/Messages/{$log->gateway_ref}.json")->throw();

            return match ($answer->json('status')) {
                'delivered', 'read' => $this->delivered(),
                'undelivered', 'failed', 'canceled' => $this->lost($answer->json('error_message') ?: 'Twilio error '.$answer->json('error_code')),
                default => null,
            };
        }

        $answer = Http::baseUrl('https://macksms.co.tz/portal/api')->timeout(10)->withoutRedirecting()->acceptJson()->withBasicAuth($user, $key)->get('sms_details', ['messageId' => $log->gateway_ref])->throw();
        // Their numbers are used twice for different things, so only the names count.
        $name = strtoupper((string) $answer->json('details.delivery_status.name'));
        $group = strtoupper((string) $answer->json('details.delivery_status.groupName'));

        return match (true) {
            in_array($name, ['DELIVERED', 'READ'], true) || ($name === '' && $group === 'DELIVERED') => $this->delivered(),
            in_array($name, ['EXPIRED', 'DELETED', 'UNDELIVERABLE', 'SKIPPED', 'MISSING_TO'], true) || str_starts_with($name, 'REJECTED') || str_starts_with($name, 'FAILED') || in_array($group, ['REJECTED', 'FAILED'], true) => $this->lost((string) ($answer->json('details.delivery_status.description') ?: $name)),
            default => null,
        };
    }

    /** @return array{delivery: string, delivery_note: ?string, delivered_at: mixed} */
    private function delivered(): array
    {
        return ['delivery' => self::DELIVERED, 'delivery_note' => null, 'delivered_at' => now()];
    }

    /** @return array{delivery: string, delivery_note: ?string, delivered_at: mixed} */
    private function lost(string $why): array
    {
        return ['delivery' => self::LOST, 'delivery_note' => str($why)->limit(200)->toString(), 'delivered_at' => null];
    }
}

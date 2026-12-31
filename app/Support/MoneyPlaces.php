<?php

namespace App\Support;

use Illuminate\Validation\Rule;

/** The banks and mobile money networks that money is sent through (config/money_places.php). */
class MoneyPlaces
{
    public const METHODS = ['Cash' => 'Cash', 'Bank' => 'Bank', 'Mobile_Money' => 'Mobile Money'];

    /** @return array<string, array<string, string>> Kind of bank => code => name. */
    public static function banks(): array
    {
        return config('money_places.banks');
    }

    /** @return array<string, string> */
    public static function networks(): array
    {
        return array_map(fn (array $network): string => $network['name'], config('money_places.networks'));
    }

    /** @return array<string, string> Code => name, of the banks or of the networks. */
    public static function of(string $method): array
    {
        return match ($method) {
            'Bank' => array_merge(...array_values(self::banks())),
            'Mobile_Money' => self::networks(),
            default => [],
        };
    }

    public static function name(?string $method, ?string $code): string
    {
        return self::of((string) $method)[$code] ?? ($method === 'Cash' ? 'Cash in hand' : 'Not written');
    }

    /** The bank somebody meant with a name typed in by hand, when it is clear. */
    public static function bankCalled(?string $name): ?string
    {
        $plain = fn (string $text): string => trim(preg_replace('/\b(bank|plc|limited|ltd|tanzania|tz|the|of|t|public|company)\b|[^a-z0-9]+/i', ' ', $text));
        $asked = strtolower(preg_replace('/\s+/', ' ', $plain((string) $name)));
        if ($asked === '') {
            return null;
        }
        foreach (self::of('Bank') as $code => $bank) {
            if ($asked === $code || $asked === strtolower(preg_replace('/\s+/', ' ', $plain(preg_replace('/\(.*\)/', '', $bank))))) {
                return $code;
            }
        }

        return null;
    }

    /** The network a phone number was first given to. The owner may have moved since. */
    public static function networkOf(?string $phone): ?string
    {
        $digits = self::phone($phone);
        foreach (config('money_places.networks') as $code => $network) {
            if ($digits && in_array(substr($digits, 3, 2), $network['starts'], true)) {
                return $code;
            }
        }

        return null;
    }

    /** @return string|null The number as 255xxxxxxxxx, or null when it is not a Tanzanian mobile number. */
    public static function phone(?string $phone): ?string
    {
        $digits = preg_replace('/^(00)?(255|0)?/', '', preg_replace('/\D/', '', (string) $phone));

        return preg_match('/^[67]\d{8}$/', $digits) ? '255'.$digits : null;
    }

    /** One way of writing an account, so that the same account is recognised however it was typed. */
    public static function account(string $method, ?string $account): string
    {
        return $method === 'Mobile_Money' ? (self::phone($account) ?? preg_replace('/\D/', '', (string) $account)) : strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $account));
    }

    /** The end of an account is enough to recognise it. */
    public static function hidden(?string $account): string
    {
        return strlen((string) $account) > 4 ? '•••• '.substr((string) $account, -4) : (string) $account;
    }

    /**
     * Rules for where a borrower receives money.
     *
     * @param  string  $method  Name of the field that says cash, bank or phone.
     * @return array<string, list<mixed>>
     */
    public static function rules(string $method, ?string $chosen): array
    {
        $phone = $chosen === 'Mobile_Money';

        return [
            'payout_provider' => ['nullable', "required_if:{$method},Bank,Mobile_Money", Rule::in(array_keys(self::of((string) $chosen)))],
            'payout_account' => ['nullable', "required_if:{$method},Bank,Mobile_Money", 'string', 'max:40', function (string $attribute, mixed $value, \Closure $fail) use ($phone, $chosen): void {
                if ($phone && ! self::phone($value)) {
                    $fail('Write the phone number in full, for example 0754 123 456.');
                }
                if ($chosen === 'Bank' && ! preg_match('/^(?=.*\d)[A-Za-z0-9 \-\/]{5,40}$/', (string) $value)) {
                    $fail('Write only the account number. The bank is chosen beside it.');
                }
            }],
            'payout_name' => ['nullable', "required_if:{$method},Bank,Mobile_Money", 'string', 'max:120'],
        ];
    }

    /** @return array<string, string> */
    public static function labels(): array
    {
        return ['payout_provider' => 'bank or network', 'payout_account' => 'account or phone number', 'payout_name' => 'name on the account', 'payout_reference' => 'reference number'];
    }
}

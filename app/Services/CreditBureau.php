<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\BureauReport;
use App\Models\Client;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * Asks a credit bureau about a client. Every bureau gives its members its own address and names its own
 * fields, so the institution writes down those; nothing here is made for one bureau alone.
 */
class CreditBureau
{
    public const SETTING = 'credit_bureau';

    /** What can be sent about a client. */
    public const ASKED = ['id_number' => 'ID number', 'id_type' => 'Kind of ID', 'first_name' => 'First name', 'last_name' => 'Last name', 'phone' => 'Phone', 'date_of_birth' => 'Date of birth'];

    public function __construct(private readonly Webhooks $addresses) {}

    /** @return array{name: string, url: string, header: string, token: string|null, ask: array<string, string>, answer: array<string, string>} */
    public static function settings(int $institutionId): array
    {
        $own = json_decode((string) InstitutionSetting::getValue($institutionId, self::SETTING), true) ?: [];

        return [...['name' => '', 'url' => '', 'header' => 'Authorization', 'token' => null, 'ask' => ['id_number' => 'id_number'], 'answer' => []], ...$own];
    }

    public static function isConnected(int $institutionId): bool
    {
        $settings = self::settings($institutionId);

        return filled($settings['url']) && filled($settings['token']) && array_filter($settings['answer']) !== [];
    }

    /** @param  array{name: string|null, url: string|null, header: string|null, token?: string|null, ask: array<string, string>, answer: array<string, string>}  $data */
    public function connect(Institution $institution, array $data): void
    {
        if (filled($data['url'] ?? null) && $this->addresses->publicAddress($data['url']) === null) {
            throw new \DomainException('The address must be https and open to the internet.');
        }
        $before = self::settings($institution->id);
        // The key belongs to the address it was given for: a new address needs it again.
        $keep = ($data['url'] ?? '') === $before['url'] ? $before['token'] : null;
        $data['token'] = filled($data['token'] ?? null) ? Crypt::encryptString($data['token']) : $keep;
        InstitutionSetting::setValue($institution->id, self::SETTING, json_encode([...$before, ...$data]));
        AuditLog::record('UPDATE', $institution, 'BUREAU', 'Changed the connection to the credit bureau');
    }

    public function fetch(Client $client, int $userId): BureauReport
    {
        $this->ensureAgreed($client);
        $settings = self::settings((int) $client->institution_id);
        if (! self::isConnected((int) $client->institution_id)) {
            throw new \DomainException('The credit bureau is not connected.');
        }
        $asked = collect(array_filter($settings['ask']))->mapWithKeys(fn (string $theirs, string $ours) => [$theirs => $ours === 'date_of_birth' ? $client->date_of_birth?->toDateString() : $client->$ours])->filter(fn ($value) => filled($value));
        if (! empty($settings['ask']['id_number']) && blank($client->id_number)) {
            throw new \DomainException('Write the ID number of the client first.');
        }
        $address = $this->addresses->publicAddress($settings['url']);
        if ($address === null) {
            throw new \DomainException('The address must be https and open to the internet.');
        }
        [$host, $port, $ip] = $address;
        try {
            $token = Crypt::decryptString((string) $settings['token']);
            $answer = Http::timeout(30)->connectTimeout(5)->withoutRedirecting()->acceptJson()->withOptions(['curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"]]])
                ->withHeaders([$settings['header'] ?: 'Authorization' => $token, 'User-Agent' => 'FedhaDesk'])->post($settings['url'], $asked->all());
        } catch (ConnectionException|DecryptException) {
            throw new \DomainException('The credit bureau could not be reached.');
        }
        if (! $answer->successful()) {
            throw new \DomainException("The credit bureau answered {$answer->status()}.");
        }
        $body = $answer->json();
        $figures = collect(BureauReport::FIGURES)->map(function (string $label, string $field) use ($settings, $body): ?float {
            $found = filled($settings['answer'][$field] ?? null) ? data_get($body, $settings['answer'][$field]) : null;

            return is_numeric($found) && $found >= 0 && $found < 10 ** 15 ? (float) $found : null;
        });
        if ($figures->filter(fn ($value) => $value !== null)->isEmpty()) {
            throw new \DomainException('The answer of the credit bureau has none of the fields it was set up with. Look at the names of the fields.');
        }
        $reference = filled($settings['answer']['reference'] ?? null) ? data_get($body, $settings['answer']['reference']) : null;

        return $this->keep($client, $figures->map(fn (?float $value, string $field) => $value === null ? null : (in_array($field, ['total_debt', 'late_amount'], true) ? $value : min(65535, (int) $value)))->all()
            + ['bureau' => $settings['name'] ?: 'Credit bureau', 'reported_on' => today()->toDateString(), 'reference' => is_scalar($reference) ? mb_substr((string) $reference, 0, 100) : null, 'is_fetched' => true], $userId);
    }

    /** @param  array<string, mixed>  $data */
    public function keep(Client $client, array $data, int $userId): BureauReport
    {
        $this->ensureAgreed($client);
        $report = BureauReport::create($data + ['institution_id' => $client->institution_id, 'client_id' => $client->id, 'created_by' => $userId]);
        AuditLog::record('BUREAU', $client, $client->client_no, 'Report of '.$report->bureau.' of '.$report->reported_on->format('d M Y').' kept');

        return $report;
    }

    private function ensureAgreed(Client $client): void
    {
        if (! $client->consent_shared) {
            throw new \DomainException($client->full_name.' has not agreed that credit information is shared. Record their consent on the client page first.');
        }
    }
}

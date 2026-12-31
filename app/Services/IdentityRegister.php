<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\IdentityLookup;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Support\Identity;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Asks a register whose identity number this is, and compares the answer with the client. An institution reaches NIDA
 * through a provider (Prembly), or at the address it was given under its own contract with NIDA. NIDA shows its
 * technical papers only to those who sign, so names of fields are written down by the institution, never guessed at.
 */
class IdentityRegister
{
    public const SETTING = 'identity_register';

    public const WAYS = ['off' => 'Not connected', 'prembly' => 'Through Prembly', 'own' => 'Our own contract with NIDA'];

    public const PREMBLY = 'https://api.prembly.com/api/v1/verification/api/tanzania_id_verification/';

    /** What we write on a client => how Prembly calls that kind of ID. */
    private const KINDS = ['nida' => 'NATIONAL_ID', 'national' => 'NATIONAL_ID', 'voter' => 'VOTERS_CARD', 'driv' => 'DRIVERS_LICENSE', 'zan' => 'ZANZIBAR_RESIDENT', 'tin' => 'TIN'];

    /** What the answer can hold => the names that are tried when the institution wrote none. */
    public const ANSWER = [
        'first_name' => ['First name', ['first_name', 'firstname', 'firstName', 'FIRSTNAME']],
        'middle_name' => ['Middle name', ['middle_name', 'middlename', 'middleName', 'MIDDLENAME', 'other_names']],
        'last_name' => ['Last name', ['last_name', 'lastname', 'lastName', 'surname', 'LASTNAME', 'SURNAME']],
        'full_name' => ['Full name', ['full_name', 'fullname', 'fullName', 'name']],
        'date_of_birth' => ['Date of birth', ['date_of_birth', 'dateOfBirth', 'dob', 'birthdate', 'birth_date', 'DATEOFBIRTH']],
        'gender' => ['Sex', ['gender', 'sex', 'SEX']],
    ];

    /** What can be sent about a client at an address of their own. */
    public const ASKED = ['id_number' => 'ID number', 'first_name' => 'First name', 'last_name' => 'Last name', 'date_of_birth' => 'Date of birth'];

    public function __construct(private readonly Webhooks $addresses) {}

    /** @return array{way: string, url: string, header: string, token: ?string, ask: array<string, string>, answer: array<string, string>, needed: bool} */
    public static function settings(int $institutionId): array
    {
        $own = json_decode((string) InstitutionSetting::getValue($institutionId, self::SETTING), true) ?: [];

        return [...['way' => 'off', 'url' => '', 'header' => 'Authorization', 'token' => null, 'ask' => ['id_number' => 'nin'], 'answer' => [], 'needed' => false], ...$own];
    }

    public static function isConnected(int $institutionId): bool
    {
        $settings = self::settings($institutionId);

        return $settings['way'] !== 'off' && filled($settings['token']) && ($settings['way'] === 'prembly' || filled($settings['url']));
    }

    /** @param  array<string, mixed>  $data */
    public function connect(Institution $institution, array $data): void
    {
        if ($data['way'] === 'own' && $this->addresses->publicAddress((string) ($data['url'] ?? '')) === null) {
            throw new \DomainException('The address must be https and open to the internet.');
        }
        $before = self::settings($institution->id);
        // The key belongs to the address it was given for: another way or address needs it again.
        $keep = $data['way'] === $before['way'] && ($data['way'] === 'prembly' || ($data['url'] ?? '') === $before['url']) ? $before['token'] : null;
        $data['token'] = filled($data['token'] ?? null) ? Crypt::encryptString($data['token']) : $keep;
        InstitutionSetting::setValue($institution->id, self::SETTING, json_encode([...$before, ...$data]));
        AuditLog::record('UPDATE', $institution, 'NIDA', 'Identity numbers: '.self::WAYS[$data['way']].(($data['needed'] ?? false) ? ', and a client passes only after the register agrees' : ''));
    }

    public function look(Client $client, bool $agreed, int $userId): IdentityLookup
    {
        $settings = self::settings((int) $client->institution_id);
        if (! self::isConnected((int) $client->institution_id)) {
            throw new \DomainException('The register of identities is not connected.');
        }
        if (! $agreed) {
            throw new \DomainException('Ask the client first. Their details may be looked up only when they agree.');
        }
        if (blank($client->id_number)) {
            throw new \DomainException('Write the ID number of the client first.');
        }
        if ($problem = self::problemWithNumber($client)) {
            throw new \DomainException($problem);
        }

        $body = $this->ask($settings, $client);
        $found = $this->read($settings, $body);
        $missing = data_get($body, 'status') === false || in_array(strtolower((string) data_get($body, 'verification.status')), ['failed', 'not_found'], true);
        if ($found === [] && ! $missing) {
            $keys = implode(', ', array_slice(array_filter(array_keys(Arr::dot(is_array($body) ? $body : [])), is_string(...)), 0, 25));

            throw new \DomainException('The register answered, but none of the fields is known. Write their names under Decision rules. The answer has: '.($keys ?: 'nothing').'.');
        }

        $compared = $found === [] ? [] : $this->compare($client, $found);
        $lookup = IdentityLookup::create([
            'institution_id' => $client->institution_id, 'client_id' => $client->id, 'source' => $settings['way'] === 'prembly' ? 'NIDA, through Prembly' : 'NIDA', 'id_type' => $client->id_type, 'number_seal' => self::seal($client),
            'outcome' => $found === [] ? IdentityLookup::NOT_FOUND : $this->outcome($compared), 'found' => $found ?: null, 'compared' => $compared ?: null,
            'reference' => is_scalar($reference = data_get($body, 'reference_id') ?? data_get($body, 'reference') ?? data_get($body, 'verification.reference')) ? mb_substr((string) $reference, 0, 100) : null, 'agreed_at' => now(), 'created_by' => $userId,
        ]);
        AuditLog::record('CHECK', $client, $client->client_no, 'Identity number looked up: '.IdentityLookup::OUTCOMES[$lookup->outcome][0]);

        return $lookup;
    }

    /** The last answer about the number the client has now. */
    public static function last(Client $client): ?IdentityLookup
    {
        return blank($client->id_number) ? null : IdentityLookup::where('client_id', $client->id)->where('number_seal', self::seal($client))->latest('id')->first();
    }

    /** Whether this answer is about the number the client has now. */
    public static function isAbout(IdentityLookup $lookup, Client $client): bool
    {
        return filled($client->id_number) && hash_equals($lookup->number_seal, self::seal($client));
    }

    /** What the number itself says is wrong: a NIDA number has twenty figures and begins with the day of birth. */
    public static function problemWithNumber(Client $client): ?string
    {
        if (blank($client->id_number) || self::kind($client->id_type) !== 'NATIONAL_ID') {
            return null;
        }
        $number = Identity::number($client->id_number);
        if (! preg_match('/^\d{20}$/', $number)) {
            return 'A NIDA number has 20 figures. This one has '.strlen($number).'.';
        }
        [$year, $month, $day] = [(int) substr($number, 0, 4), (int) substr($number, 4, 2), (int) substr($number, 6, 2)];
        if (! checkdate($month, $day, max(1, $year)) || $year < 1900 || $year > (int) date('Y')) {
            return 'A NIDA number begins with the day of birth. This one begins with '.substr($number, 0, 8).', which is no such day.';
        }
        $born = CarbonImmutable::create($year, $month, $day);

        return $client->date_of_birth && ! $client->date_of_birth->isSameDay($born) ? 'The NIDA number says the client was born on '.$born->format('d M Y').', and the form says '.$client->date_of_birth->format('d M Y').'.' : null;
    }

    private static function kind(?string $written): string
    {
        foreach (self::KINDS as $part => $kind) {
            if (str_contains(strtolower((string) $written), $part)) {
                return $kind;
            }
        }

        return 'OTHER';
    }

    private static function seal(Client $client): string
    {
        return hash_hmac('sha256', Identity::number($client->id_number), (string) config('app.key'));
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return mixed The answer as it came.
     */
    private function ask(array $settings, Client $client): mixed
    {
        $isPrembly = $settings['way'] === 'prembly';
        $url = $isPrembly ? self::PREMBLY : $settings['url'];
        $kind = self::kind($client->id_type);
        if ($isPrembly && $kind === 'OTHER') {
            throw new \DomainException('Only NIDA numbers, TINs, driving licences, voter cards and Zanzibar resident cards can be looked up. Correct the kind of ID first.');
        }
        $send = $isPrembly ? ['id_type' => $kind, 'id_number' => Identity::number($client->id_number)]
            : collect(array_filter($settings['ask']))->mapWithKeys(fn (string $theirs, string $ours) => [$theirs => $ours === 'date_of_birth' ? $client->date_of_birth?->toDateString() : ($ours === 'id_number' ? Identity::number($client->id_number) : $client->$ours)])->filter(fn ($value) => filled($value))->all();
        $address = $this->addresses->publicAddress($url) ?? throw new \DomainException('The register could not be reached.');
        [$host, $port, $ip] = $address;
        try {
            $answer = Http::timeout(30)->connectTimeout(5)->withoutRedirecting()->acceptJson()->withOptions(['curl' => [CURLOPT_RESOLVE => ["{$host}:{$port}:{$ip}"]]])
                ->withHeaders([$isPrembly ? 'X-API-Key' : ($settings['header'] ?: 'Authorization') => Crypt::decryptString((string) $settings['token']), 'User-Agent' => 'FedhaDesk'])->post($url, $send);
        } catch (ConnectionException|DecryptException) {
            throw new \DomainException('The register could not be reached.');
        }
        // A number that is not there is an answer too.
        if (! $answer->successful() && $answer->status() !== 404) {
            throw new \DomainException('The register answered '.$answer->status().(is_string($said = $answer->json('message') ?? $answer->json('detail')) ? ': '.mb_substr($said, 0, 200) : '.'));
        }

        return $answer->status() === 404 ? ['status' => false] : $answer->json();
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, string>
     */
    private function read(array $settings, mixed $body): array
    {
        $flat = Arr::dot(is_array($body) ? $body : []);
        $found = [];
        foreach (self::ANSWER as $field => [$label, $usual]) {
            $value = filled($settings['answer'][$field] ?? null) ? data_get($body, $settings['answer'][$field]) : null;
            foreach ($value === null && blank($settings['answer'][$field] ?? null) ? $usual : [] as $name) {
                // Only among what was found about the person, so that the name of a service is not taken for theirs.
                $value ??= collect($flat)->first(fn ($one, $path) => Str::afterLast((string) $path, '.') === $name && preg_match('/(^|\.)(data|person|result|response)(\.|$)/i', (string) $path));
            }
            if (is_scalar($value) && filled((string) $value)) {
                $found[$field] = mb_substr(trim((string) $value), 0, 150);
            }
        }

        return $found;
    }

    /**
     * @param  array<string, string>  $found
     * @return array<string, bool>
     */
    private function compare(Client $client, array $found): array
    {
        $plain = fn (?string $text): string => strtoupper(preg_replace('/[^A-Za-z]/', '', Str::ascii((string) $text)));
        $all = array_map($plain, preg_split('/\s+/', trim(implode(' ', Arr::only($found, ['first_name', 'middle_name', 'last_name', 'full_name'])))) ?: []);
        $compared = [];
        if (array_filter($all)) {
            // In whatever order the register writes the names.
            $compared['first_name'] = in_array($plain($client->first_name), $all, true);
            $compared['last_name'] = in_array($plain($client->last_name), $all, true);
        }
        if (isset($found['date_of_birth']) && $client->date_of_birth) {
            $compared['date_of_birth'] = $this->day($found['date_of_birth']) === $client->date_of_birth->toDateString();
        }
        if (isset($found['gender']) && $client->gender) {
            $sex = strtoupper($found['gender'][0]);
            $compared['gender'] = in_array($sex, $client->gender === 'Male' ? ['M', '1'] : ['F', '2'], true);
        }

        return $compared;
    }

    private function day(string $written): ?string
    {
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'Ymd', 'd M Y', 'd.m.Y'] as $format) {
            $day = \DateTimeImmutable::createFromFormat('!'.$format, substr($written, 0, $format === 'Y-m-d' ? 10 : 20));
            if ($day && $day->format($format) === substr($written, 0, strlen($day->format($format)))) {
                return $day->format('Y-m-d');
            }
        }

        return null;
    }

    /** @param  array<string, bool>  $compared */
    private function outcome(array $compared): string
    {
        $names = array_intersect_key($compared, ['first_name' => 1, 'last_name' => 1]);

        return match (true) {
            $names === [] || ! in_array(true, $names, true) || ($compared['date_of_birth'] ?? true) === false => IdentityLookup::DIFFERENT,
            in_array(false, $compared, true) || ! isset($compared['date_of_birth']) => IdentityLookup::PARTLY,
            default => IdentityLookup::SAME,
        };
    }
}

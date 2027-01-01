<?php

namespace App\Services;

use App\Models\Client;
use App\Models\Document;
use App\Models\InstitutionSetting;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** How much of what a lender must know about a borrower is on file, and how much is enough for a loan. */
class ClientProfile
{
    public const SETTING = 'client_profile_min';

    /** Percent a client must reach before a loan, until the institution chooses its own. */
    public const START = 80;

    private const ID_PICTURES = ['ID card, front', 'Identity card'];

    public static function needed(int $institutionId): int
    {
        return (int) InstitutionSetting::getValue($institutionId, self::SETTING, self::START);
    }

    /**
     * The essential things, each worth the same. `given` is what comes with the form that is being sent.
     *
     * @param  Collection<int, Document>|null  $documents  The client's documents, when they were read already.
     * @param  array{photo?: bool, id_picture?: bool, income?: bool, work?: bool}  $given
     * @return array<string, array{label: string, done: bool}>
     */
    public function parts(Client $client, ?Collection $documents = null, array $given = []): array
    {
        $documents ??= $client->documents;
        $hasPicture = $documents->contains(fn (Document $document): bool => in_array($document->type, self::ID_PICTURES, true) && $document->counts());

        $parts = [
            'name' => ['Full name and gender', filled($client->first_name) && filled($client->last_name) && filled($client->gender)],
            'born' => ['Date of birth', $client->date_of_birth !== null],
            'phone' => ['Phone number', filled($client->phone)],
            'id_number' => ['ID type and number', filled($client->id_type) && filled($client->id_number)],
            'home' => ['Region, district and address', $client->region_id && $client->district_id && filled($client->address)],
            'work' => ['Occupation or sector of work', filled($client->occupation) || $client->sector_id],
            'income' => ['Monthly income', (float) $client->monthly_income > 0],
            'kin' => ['Next of kin with a phone number', filled($client->next_of_kin_name) && filled($client->next_of_kin_phone)],
            'photo' => ['Passport photo', $client->photoUrl() !== null],
            'id_picture' => ['Picture of the ID card', $hasPicture],
        ];

        foreach ($parts as $key => [$label, $done]) {
            $parts[$key] = ['label' => $label, 'done' => $done || ($given[$key] ?? false)];
        }

        return $parts;
    }

    /**
     * @param  array{photo?: bool, id_picture?: bool, income?: bool, work?: bool}  $given
     * @return array{percent: int, needed: int, enough: bool, missing: list<string>}
     */
    public function of(Client $client, array $given = []): array
    {
        $parts = collect($this->parts($client, null, $given));
        $percent = (int) floor($parts->where('done', true)->count() / $parts->count() * 100);
        $needed = self::needed((int) $client->institution_id);

        return ['percent' => $percent, 'needed' => $needed, 'enough' => $percent >= $needed, 'missing' => $parts->where('done', false)->pluck('label')->values()->all()];
    }

    /**
     * Why this client cannot get a loan yet, in words. Nothing means the profile is complete enough.
     *
     * @param  array{photo?: bool, id_picture?: bool, income?: bool, work?: bool}  $given
     */
    public function whyNot(Client $client, array $given = []): ?string
    {
        $profile = $this->of($client, $given);

        return $profile['enough'] ? null : "The profile of {$client->full_name} is {$profile['percent']}% complete. A loan needs {$profile['needed']}%. Still missing: ".implode(', ', $profile['missing']).'.';
    }

    /**
     * @param  array{photo?: bool, id_picture?: bool, income?: bool, work?: bool}  $given
     *
     * @throws ValidationException
     */
    public function ensureEnough(Client $client, array $given = []): void
    {
        if ($problem = $this->whyNot($client, $given)) {
            throw ValidationException::withMessages(['client_id' => $problem]);
        }
    }
}

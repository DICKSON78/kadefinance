<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\ClientCheck;

/** Checks that a client is who they say they are, and when to look again. */
class ClientChecks
{
    /** @param  array<string, mixed>  $data */
    public function record(Client $client, array $data, int $userId): ClientCheck
    {
        // Somebody in public office is always looked at closely.
        $data['risk'] = $client->is_pep ? 'High' : $data['risk'];
        if ($data['passed'] && ! ($data['id_seen'] && $data['face_matches'])) {
            throw new \DomainException('A client passes only when the ID was seen and is theirs.');
        }
        if ($data['passed'] && $data['risk'] === 'High' && ! ($data['address_seen'] && $data['lists_checked'])) {
            throw new \DomainException('With high risk, the address and the sanctions lists must be checked too.');
        }
        if ($data['passed'] && blank($client->id_number)) {
            throw new \DomainException('Write the ID number of the client first.');
        }
        if ($data['passed']) {
            $this->ensureRegisterAgrees($client, $data['note'] ?? null);
        }
        $days = DecisionRules::settings((int) $client->institution_id)['check_days'][$data['risk']];
        $check = ClientCheck::create($data + ['institution_id' => $client->institution_id, 'client_id' => $client->id, 'checked_on' => today()->toDateString(), 'next_on' => today()->addDays($days)->toDateString(), 'created_by' => $userId]);
        AuditLog::record('CHECK', $client, $client->client_no, 'Identity '.($check->passed ? 'checked' : 'not proved').', risk '.strtolower($check->risk));

        return $check;
    }

    private function ensureRegisterAgrees(Client $client, ?string $note): void
    {
        $last = IdentityRegister::last($client);
        $isNeeded = IdentityRegister::settings((int) $client->institution_id)['needed'] && IdentityRegister::isConnected((int) $client->institution_id);
        $problem = match (true) {
            $isNeeded && ! $last => 'Look the ID number up in the register first.',
            $isNeeded && ! $last->isGood() => 'The register does not agree that this is the client, so they cannot pass.',
            blank($note) && $last && ! $last->isGood() => 'The register does not agree that this is the client. Write why they pass all the same.',
            blank($note) && ($wrong = IdentityRegister::problemWithNumber($client)) => $wrong.' Correct it, or write why they pass all the same.',
            default => null,
        };
        if ($problem) {
            throw new \DomainException($problem);
        }
    }

    /** Why the client does not count as checked, or null when they do. */
    public function missing(Client $client): ?string
    {
        $last = $client->checks()->first();

        return match (true) {
            ! $last => 'The identity of '.$client->full_name.' has not been checked.',
            ! $last->passed => 'The identity of '.$client->full_name.' was not proved on '.$last->checked_on->format('d M Y').'.',
            $last->next_on->lt(today()) => 'The identity of '.$client->full_name.' must be checked again since '.$last->next_on->format('d M Y').'.',
            default => null,
        };
    }
}

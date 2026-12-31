<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\FamilyMember;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** The household of a client. */
class FamilyMemberController extends Controller
{
    public function store(Request $request, Client $client): RedirectResponse
    {
        $member = FamilyMember::create($this->validated($request, $client) + ['institution_id' => $client->institution_id, 'client_id' => $client->id]);
        AuditLog::record('CREATE', $client, $client->client_no, 'Family: added '.$member->full_name);

        return $this->done($client, $member->full_name.' added.');
    }

    public function update(Request $request, FamilyMember $member): RedirectResponse
    {
        $member->update($this->validated($request, $member->client));
        AuditLog::record('UPDATE', $member->client, $member->client->client_no, 'Family: changed '.$member->full_name);

        return $this->done($member->client, $member->full_name.' saved.');
    }

    public function destroy(FamilyMember $member): RedirectResponse
    {
        $member->delete();
        AuditLog::record('DELETE', $member->client, $member->client->client_no, 'Family: removed '.$member->full_name);

        return $this->done($member->client, $member->full_name.' removed.');
    }

    private function done(Client $client, string $text): RedirectResponse
    {
        return redirect()->to(route('clients.show', $client).'#profile')->with('success', $text);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request, Client $client): array
    {
        $data = $request->validate([
            'full_name' => ['required', 'string', 'max:255'], 'relationship' => ['required', Rule::in(FamilyMember::RELATIONSHIPS)], 'gender' => ['nullable', 'in:Male,Female'],
            'date_of_birth' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:today'], 'phone' => ['nullable', 'string', 'max:20'], 'occupation' => ['nullable', 'string', 'max:255'],
            'same_client_no' => ['nullable', 'string', 'max:50'],
        ]);
        $same = null;
        if (filled($data['same_client_no'] ?? null)) {
            $same = Client::where('client_no', trim($data['same_client_no']))->whereKeyNot($client->id)->first();
            if (! $same) {
                throw ValidationException::withMessages(['same_client_no' => 'No other client has this number.']);
            }
        }
        unset($data['same_client_no']);

        return $data + ['is_dependent' => $request->boolean('is_dependent'), 'same_client_id' => $same?->id];
    }
}

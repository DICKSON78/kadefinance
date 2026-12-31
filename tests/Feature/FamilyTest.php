<?php

namespace Tests\Feature;

use App\Models\FamilyMember;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class FamilyTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    public function test_the_family_of_a_client_is_kept_and_changed(): void
    {
        $institution = $this->createInstitution();
        $client = $this->createClient($institution);
        $spouse = $this->createClient($institution);
        $this->actingAs($this->createStaff($institution, 'Loan Officer'));

        $this->post(route('clients.family.store', $client), ['full_name' => 'Asha Juma', 'relationship' => 'Spouse', 'same_client_no' => $spouse->client_no])->assertSessionHasNoErrors();
        $this->post(route('clients.family.store', $client), ['full_name' => 'X', 'relationship' => 'Spouse', 'same_client_no' => $client->client_no])->assertSessionHasErrors('same_client_no');
        $member = FamilyMember::sole();
        $this->put(route('clients.family.update', $member), ['full_name' => 'Asha Juma', 'relationship' => 'Child', 'date_of_birth' => today()->subYears(9)->toDateString(), 'is_dependent' => '1'])->assertSessionHasNoErrors();

        $this->assertSame(['Child', true, null], [$member->fresh()->relationship, $member->fresh()->is_dependent, $member->fresh()->same_client_id]);
        $this->get(route('clients.show', $client))->assertOk()->assertSee('Asha Juma')->assertSee('9 years')->assertSee('1 depend on the client');
        $this->delete(route('clients.family.destroy', $member))->assertSessionHasNoErrors();
        $this->assertSame(0, FamilyMember::count());
    }

    public function test_others_cannot_touch_it(): void
    {
        $institution = $this->createInstitution();
        $client = $this->createClient($institution);
        $member = FamilyMember::create(['institution_id' => $institution->id, 'client_id' => $client->id, 'full_name' => 'Asha', 'relationship' => 'Child']);

        $this->actingAs($this->createStaff($institution, 'Cashier'))->delete(route('clients.family.destroy', $member))->assertForbidden();
        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'))->delete(route('clients.family.destroy', $member))->assertNotFound();
        $this->post(route('clients.family.store', $client), ['full_name' => 'X', 'relationship' => 'Child'])->assertNotFound();
        $this->assertSame(1, FamilyMember::withoutGlobalScopes()->count());
    }
}

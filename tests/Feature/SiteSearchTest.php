<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesInsuranceData;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class SiteSearchTest extends TestCase
{
    use CreatesInsuranceData, CreatesLendingData, RefreshDatabase;

    public function test_staff_find_clients_loans_and_pages_of_their_own_institution_only(): void
    {
        $institution = $this->createInstitution();
        $loan = $this->createLoan($institution);
        $loan->client->update(['first_name' => 'Neema', 'last_name' => 'Zawadi']);
        $other = $this->createClient($this->createInstitution('OTH'));
        $other->update(['first_name' => 'Neema', 'last_name' => 'Mgeni']);
        $this->actingAs($this->createStaff($institution, 'Director'));

        $this->getJson(route('find', ['search' => 'neema zaw']))->assertOk()
            ->assertJsonFragment(['url' => route('clients.show', $loan->client)])->assertJsonFragment(['url' => route('loans.show', $loan)]);
        $this->getJson(route('find', ['search' => 'neema']))->assertJsonMissing(['url' => route('clients.show', $other)]);
        $this->getJson(route('find', ['search' => 'repayments']))->assertJsonPath('found.0.name', 'Pages');
        $this->getJson(route('find', ['search' => 'n']))->assertExactJson(['found' => []]);
        $this->getJson(route('find', ['search' => '%%']))->assertExactJson(['found' => []]);
    }

    public function test_nobody_finds_a_page_they_may_not_open(): void
    {
        $institution = $this->createInstitution();
        $this->actingAs($this->createStaff($institution, 'Loan Officer'))->getJson(route('find', ['search' => 'audit']))->assertJsonMissing(['url' => route('settings.index')]);
        $this->getJson(route('find', ['search' => 'settings']))->assertJsonMissing(['url' => route('settings.index')]);
    }

    public function test_the_platform_finds_institutions_and_never_their_clients(): void
    {
        $institution = $this->createInstitution();
        $client = $this->createClient($institution);
        $this->actingAs($this->createStaff(null, 'Super'));

        $this->getJson(route('find', ['search' => $institution->name]))->assertOk()->assertJsonFragment(['url' => route('saas.institutions.show', $institution)]);
        $this->getJson(route('find', ['search' => $client->first_name]))->assertJsonMissing(['url' => route('clients.show', $client)]);
    }

    public function test_an_insurer_finds_policies_by_number_and_customer(): void
    {
        $insurer = $this->createInsurer();
        $this->actingAs($this->createInsuranceStaff($insurer));
        $policy = $this->issuePolicy($insurer);

        foreach ([$policy->policy_no, $policy->customer->name] as $text) {
            $this->getJson(route('find', ['search' => $text]))->assertOk()->assertJsonFragment(['url' => route('ins.policies.show', $policy)]);
        }
    }

    public function test_a_visitor_without_an_account_finds_nothing(): void
    {
        $this->getJson(route('find', ['search' => 'loan']))->assertUnauthorized();
    }
}

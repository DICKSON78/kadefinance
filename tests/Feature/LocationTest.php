<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\District;
use App\Models\Institution;
use App\Models\Region;
use App\Models\Street;
use App\Models\Ward;
use App\Services\RepaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class LocationTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    /** @return array{region_id: int, district_id: int, ward_id: int, street_id: int} */
    private function place(string $region, string $district, string $ward, string $street): array
    {
        $region = Region::firstOrCreate(['name' => $region]);
        $district = District::firstOrCreate(['name' => $district, 'region_id' => $region->id]);
        $ward = Ward::firstOrCreate(['name' => $ward, 'district_id' => $district->id]);
        $street = Street::firstOrCreate(['name' => $street, 'ward_id' => $ward->id]);

        return ['region_id' => $region->id, 'district_id' => $district->id, 'ward_id' => $ward->id, 'street_id' => $street->id];
    }

    private function clientIn(Institution $institution, array $attributes): Client
    {
        return tap($this->createClient($institution))->update($attributes);
    }

    public function test_the_list_covers_mainland_and_zanzibar_and_keeps_ids_already_in_use(): void
    {
        $arusha = Region::create(['name' => 'Arusha', 'code' => 'ARU']);
        $karatu = District::create(['name' => 'Karatu', 'region_id' => $arusha->id]);
        $misplaced = District::create(['name' => 'Itilima', 'region_id' => $arusha->id]);

        $this->artisan('locations:import')->assertSuccessful();
        $counts = [Region::count(), District::where('is_listed', true)->count(), Ward::count(), Street::count()];
        $this->artisan('locations:import')->assertSuccessful();

        $this->assertSame([31, 150, 4031], array_slice($counts, 0, 3));
        $this->assertSame($counts, [Region::count(), District::where('is_listed', true)->count(), Ward::count(), Street::count()]);
        $this->assertSame($karatu->id, District::where('name', 'Karatu')->sole()->id);
        $this->assertFalse($misplaced->fresh()->is_listed);

        $zanzibar = Region::whereIn('name', ['Mjini Magharibi', 'Kaskazini Unguja', 'Kusini Unguja', 'Kaskazini Pemba', 'Kusini Pemba'])->pluck('id');
        $wards = Ward::whereIn('district_id', District::whereIn('region_id', $zanzibar)->pluck('id'));
        $this->assertSame(110, $wards->count());
        $this->assertSame(388, Street::whereIn('ward_id', $wards->pluck('id'))->count());
    }

    public function test_a_guest_can_look_up_what_lies_inside_a_place(): void
    {
        $place = $this->place('Arusha', 'Arusha', 'Sekei', 'Sanawari');
        $this->place('Dodoma', 'Bahi', 'Bahi', 'Bahi Sokoni');
        District::create(['name' => 'Kwingine', 'region_id' => $place['region_id'], 'is_listed' => false]);

        $this->getJson("/locations/district/{$place['region_id']}")->assertOk()->assertExactJson([['id' => $place['district_id'], 'name' => 'Arusha']]);
        $this->getJson("/locations/ward/{$place['district_id']}")->assertOk()->assertExactJson([['id' => $place['ward_id'], 'name' => 'Sekei']]);
        $this->getJson("/locations/street/{$place['ward_id']}")->assertOk()->assertExactJson([['id' => $place['street_id'], 'name' => 'Sanawari']]);
        $this->getJson('/locations/region/1')->assertNotFound();
    }

    public function test_a_client_is_saved_with_a_place_and_a_mismatched_one_is_refused(): void
    {
        $institution = $this->createInstitution();
        $this->actingAs($this->createStaff($institution, 'Director'));
        $sekei = $this->place('Arusha', 'Arusha', 'Sekei', 'Sanawari');
        $bahi = $this->place('Dodoma', 'Bahi', 'Bahi', 'Bahi Sokoni');
        $form = ['first_name' => 'Asha', 'last_name' => 'Juma', 'gender' => 'Female', 'phone' => '+255712000111'];

        $this->post(route('clients.store'), [...$form, ...$sekei, 'ward_id' => $bahi['ward_id']])->assertSessionHasErrors(['ward_id', 'street_id']);
        $this->assertSame(0, Client::count());

        $this->post(route('clients.store'), [...$form, ...$sekei])->assertSessionHasNoErrors();
        $client = Client::sole();
        $this->assertSame('Sanawari, Sekei, Arusha, Arusha', $client->location);
        $this->get(route('clients.show', $client))->assertOk()->assertSee('Sanawari, Sekei, Arusha, Arusha');
        $this->get(route('clients.edit', $client))->assertOk()->assertSee('Sanawari');
    }

    public function test_the_area_report_opens_from_region_down_to_street(): void
    {
        $institution = $this->createInstitution();
        $this->actingAs($this->createStaff($institution, 'Director'));
        $sekei = $this->place('Arusha', 'Arusha', 'Sekei', 'Sanawari');
        $bahi = $this->place('Dodoma', 'Bahi', 'Bahi', 'Bahi Sokoni');
        $asha = $this->clientIn($institution, [...$sekei, 'gender' => 'Female']);
        $this->clientIn($institution, [...$sekei, 'gender' => 'Male']);
        $this->clientIn($institution, [...$bahi, 'gender' => 'Male']);
        $this->clientIn($institution, ['region_id' => null]);
        $loan = $this->createDisbursedLoan($institution, ['client_id' => $asha->id, 'product_id' => $this->createLoanProduct($institution)->id, 'disbursement_date' => today()->toDateString()]);
        app(RepaymentService::class)->record($loan, 50000, today()->toDateString(), 'Cash');

        $other = $this->createInstitution('OTH');
        $this->clientIn($other, $sekei);

        $rows = $this->get(route('reports.areas'))->assertOk()->viewData('rows');
        $this->assertSame(['Arusha', 'Dodoma', 'Not recorded'], $rows->pluck('name')->all());
        $this->assertSame([2.0, 1.0, 1.0, 1.0, 50000.0], array_values(array_intersect_key($rows[0], array_flip(['clients', 'women', 'men', 'loans', 'collected']))));
        $this->assertSame((float) $loan->fresh()->outstanding_principal, $rows[0]['portfolio']);
        $this->assertSame(0.0, $rows[1]['portfolio']);

        foreach (['region' => 'Arusha', 'district' => 'Sekei', 'ward' => 'Sanawari'] as $level => $name) {
            $opened[$level] = $sekei[$level.'_id'];
            $rows = $this->get(route('reports.areas', $opened))->assertOk()->viewData('rows');
            $this->assertSame([$name], $rows->pluck('name')->all());
            $this->assertSame(2.0, $rows[0]['clients']);
        }

        $this->get(route('reports.areas', ['region' => $bahi['region_id'], 'district' => $sekei['district_id']]))->assertNotFound();
        $csv = $this->get(route('reports.areas', ['region' => $sekei['region_id'], 'export' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString('Region,District,Clients,Women,Men', str_replace('"', '', $csv));
        $this->assertStringContainsString('Arusha,Arusha,2,1,1', $csv);
    }

    public function test_the_platform_owner_sees_institutions_per_place(): void
    {
        $sekei = $this->place('Arusha', 'Arusha', 'Sekei', 'Sanawari');
        $institution = $this->createInstitution();
        $institution->update($sekei);
        $this->clientIn($institution, $sekei);
        $owner = $this->createStaff(null, 'Super');

        $this->assertNull($this->actingAs($this->createStaff($institution, 'Director'))->get(route('reports.areas'))->viewData('institutions'));
        $this->assertSame([$sekei['region_id'] => 1.0], $this->actingAs($owner)->get(route('reports.areas'))->assertOk()->viewData('institutions'));
    }
}

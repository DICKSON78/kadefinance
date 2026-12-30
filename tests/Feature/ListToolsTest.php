<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Institution;
use App\Models\User;
use App\Support\Lists;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class ListToolsTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->actingAs($this->director);
    }

    public function test_a_list_shows_ten_rows_and_keeps_the_size_somebody_chose(): void
    {
        $this->people(22);

        $this->assertCount(10, $this->get(route('clients.checks'))->assertOk()->viewData('clients'));
        $this->assertCount(15, $this->get(route('clients.checks', ['per_page' => 15]))->viewData('clients'));
        $this->assertCount(15, $this->get(route('clients.index'))->viewData('clients'));
        $this->assertCount(20, $this->get(route('clients.index', ['per_page' => 20]))->viewData('clients'));
        $this->assertCount(20, $this->get(route('clients.index', ['per_page' => 5000]))->viewData('clients'));
    }

    public function test_every_word_of_a_search_must_be_found_and_signs_are_taken_as_written(): void
    {
        $this->people(2);
        $this->person('Aisha', 'Juma');
        $this->person('Aisha', 'Mushi');

        $this->assertSame(['Aisha Juma'], $this->names(['search' => 'aisha juma']));
        $this->assertSame(['Aisha Juma'], $this->names(['search' => ' Juma  Aisha ']));
        $this->assertSame([], $this->names(['search' => '%']));
        $this->assertSame([], $this->names(['search' => '_isha']));
        $this->assertCount(4, $this->names(['search' => ['x']]));
        $this->get(route('clients.checks', ['search' => 'nobody like this']))->assertOk()->assertSee('0 found')->assertSee('Nothing found');
    }

    public function test_a_search_stays_inside_the_filter_and_the_institution(): void
    {
        $this->person('Aisha', 'Juma')->update(['is_active' => false]);
        Tenant::clear();
        $other = $this->createInstitution('OTH');
        Client::withoutGlobalScopes()->create(['institution_id' => $other->id, 'client_no' => 'C-OTHER', 'first_name' => 'Aisha', 'last_name' => 'Other', 'gender' => 'Female', 'phone' => '255700000999', 'is_active' => true]);
        Tenant::clear();

        $this->assertSame([], $this->names(['search' => 'aisha']));
    }

    public function test_a_list_is_sorted_only_by_what_is_allowed(): void
    {
        foreach ([['Zawadi', 'A'], ['Asha', 'B'], ['Musa', 'C']] as [$first, $last]) {
            $this->person($first, $last);
        }

        $this->assertSame(['Zawadi A', 'Musa C', 'Asha B'], $this->names(['sort' => '-name']));
        $this->assertSame(['Asha B', 'Musa C', 'Zawadi A'], $this->names(['sort' => 'name']));
        $this->assertSame(['Asha B', 'Musa C', 'Zawadi A'], $this->names(['sort' => 'phone; drop table clients']));
        $this->get(route('clients.checks', ['sort' => 'name', 'search' => 'a']))->assertSee('value="name" selected', false);
    }

    public function test_the_pages_keep_the_search_and_the_order(): void
    {
        $this->people(12);

        $this->get(route('clients.checks', ['search' => 'person', 'sort' => 'name']))->assertSee('search=person&amp;sort=name&amp;page=2', false);
    }

    public function test_every_list_can_be_searched_and_sorted_by_all_it_offers(): void
    {
        foreach (config('lists') as $model => $settings) {
            $this->assertNotEmpty($settings['sorts'], $model);
            Lists::search($model::query(), 'a b', $settings['search'] ?? null)->get();
            foreach (array_keys($settings['sorts']) as $label) {
                foreach (['', '-'] as $direction) {
                    request()->query->set('sort', $direction.Str::slug($label, '_'));
                    $this->assertSame(0, Lists::page($model::query()->whereKey(0), false)->total(), "{$model} {$label}");
                }
            }
        }
    }

    public function test_pages_are_not_offered_for_translation(): void
    {
        $this->get(route('clients.index'))->assertSee('translate="no"', false)->assertSee('notranslate');
        auth()->logout();
        $this->get(route('login'))->assertSee('translate="no"', false);
    }

    private function people(int $count): void
    {
        foreach (range(1, $count) as $i) {
            $this->person('Person', 'Number'.$i);
        }
    }

    private function person(string $first, string $last): Client
    {
        static $number = 0;
        $number++;

        return Client::create(['institution_id' => $this->institution->id, 'client_no' => 'C-'.$number, 'first_name' => $first, 'last_name' => $last, 'gender' => 'Female', 'phone' => '2557'.str_pad((string) $number, 8, '0', STR_PAD_LEFT), 'is_active' => true]);
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<string>
     */
    private function names(array $query): array
    {
        return $this->get(route('clients.checks', $query))->assertOk()->viewData('clients')->map(fn (Client $client) => "{$client->first_name} {$client->last_name}")->all();
    }
}

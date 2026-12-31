<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\IdentityLookup;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Services\IdentityRegister;
use App\Services\Webhooks;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class IdentityRegisterTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->institution = $this->createInstitution();
        $this->client = $this->createClient($this->institution);
        $this->client->update(['id_type' => 'NIDA', 'id_number' => '19900512-14121-00001-25', 'date_of_birth' => '1990-05-12']);
        $this->actingAs($this->createStaff($this->institution, 'Director'));
        $this->partialMock(Webhooks::class)->shouldReceive('publicAddress')->andReturn(['register.test', 443, '203.0.113.5']);
        Http::preventStrayRequests();
    }

    private function connect(array $changes = []): void
    {
        $this->post(route('loans.decisions.register'), ['way' => 'prembly', 'token' => 'secret-key', ...$changes])->assertSessionHasNoErrors();
    }

    private function answer(array $person, int $status = 200): void
    {
        Http::fake(['*' => Http::response(['status' => true, 'response_code' => '00', 'data' => $person, 'reference_id' => 'REF-9'], $status)]);
    }

    private function ask(array $data = ['agreed' => 1])
    {
        return $this->post(route('clients.identity.look', $this->client), $data);
    }

    public function test_the_register_confirms_the_client(): void
    {
        $this->connect();
        $this->answer(['firstname' => 'BOB', 'middlename' => 'J', 'lastname' => 'CLIENT', 'dateOfBirth' => '12/05/1990', 'sex' => 'M']);
        $this->ask()->assertSessionHasNoErrors();

        $lookup = IdentityLookup::sole();
        $this->assertSame([IdentityLookup::SAME, 'REF-9'], [$lookup->outcome, $lookup->reference]);
        Http::assertSent(fn ($request) => $request->url() === IdentityRegister::PREMBLY && $request->hasHeader('X-API-Key', 'secret-key') && $request->data() === ['id_type' => 'NATIONAL_ID', 'id_number' => '19900512141210000125']);
        // What the register said is not readable in the database, nor is the key.
        $this->assertStringNotContainsString('BOB', DB::table('identity_lookups')->value('found'));
        $this->assertStringNotContainsString('secret-key', (string) InstitutionSetting::getValue($this->institution->id, IdentityRegister::SETTING));
        $this->get(route('clients.show', $this->client))->assertOk()->assertSee('Agrees');
        $this->get(route('loans.decisions'))->assertOk()->assertDontSee('secret-key');
    }

    /** @return array<string, array{array<string, string>, string}> */
    public static function answers(): array
    {
        return [
            'another person' => [['first_name' => 'ASHA', 'last_name' => 'MUSSA', 'dob' => '1990-05-12'], IdentityLookup::DIFFERENT],
            'same name, another day of birth' => [['first_name' => 'BOB', 'last_name' => 'CLIENT', 'dob' => '1991-05-12'], IdentityLookup::DIFFERENT],
            'married name' => [['first_name' => 'BOB', 'last_name' => 'MUSHI', 'dob' => '1990-05-12'], IdentityLookup::PARTLY],
            'no day of birth given' => [['full_name' => 'CLIENT BOB'], IdentityLookup::PARTLY],
        ];
    }

    #[DataProvider('answers')]
    public function test_an_answer_is_compared_with_the_client(array $person, string $outcome): void
    {
        $this->connect();
        $this->answer($person);
        $this->ask();
        $this->assertSame($outcome, IdentityLookup::sole()->outcome);
    }

    public function test_a_client_does_not_pass_against_the_register(): void
    {
        $this->connect(['needed' => 1]);
        $check = ['risk' => 'Low', 'passed' => 1, 'id_seen' => 1, 'face_matches' => 1, 'note' => 'I know them'];
        $this->post(route('clients.checks.store', $this->client), $check)->assertSessionHasErrors('general');

        $this->answer([], 404);
        $this->ask()->assertSessionHasErrors('general');
        $this->assertSame(IdentityLookup::NOT_FOUND, IdentityLookup::sole()->outcome);
        $this->post(route('clients.checks.store', $this->client), $check)->assertSessionHasErrors('general');

        // Where the register is only advice, a written reason is enough.
        $this->connect(['token' => null]);
        $this->post(route('clients.checks.store', $this->client), ['note' => null] + $check)->assertSessionHasErrors('general');
        $this->post(route('clients.checks.store', $this->client), $check)->assertSessionHasNoErrors();
    }

    public function test_nothing_is_sent_without_consent_or_with_a_wrong_number(): void
    {
        $this->connect();
        Http::fake();
        $this->ask([])->assertSessionHasErrors('general');
        $this->client->update(['id_number' => '19900513-14121-00001-25']);
        $this->ask()->assertSessionHasErrors('general');
        $this->client->update(['id_number' => '1990-1']);
        $this->ask()->assertSessionHasErrors('general');
        Http::assertNothingSent();
        $this->get(route('clients.show', $this->client))->assertSee('A NIDA number has 20 figures');
    }

    public function test_an_answer_nobody_understands_says_which_fields_it_has(): void
    {
        $this->connect(['way' => 'own', 'url' => 'https://register.test/v1', 'header' => 'Authorization', 'ask' => ['id_number' => 'nin'], 'answer' => ['first_name' => 'person.given']]);
        Http::fake(['*' => Http::sequence()->push(['Result' => ['GIVEN' => 'BOB']])->push(['person' => ['given' => 'BOB', 'last_name' => 'CLIENT', 'dob' => '19900512']])]);
        $this->ask()->assertSessionHasErrors('general');
        $this->assertStringContainsString('Result.GIVEN', session('errors')->first('general'));
        $this->ask()->assertSessionHasNoErrors();
        Http::assertSent(fn ($request) => $request->url() === 'https://register.test/v1' && $request->data() === ['nin' => '19900512141210000125']);
        $this->assertSame(IdentityLookup::SAME, IdentityLookup::sole()->outcome);
    }

    public function test_a_new_address_needs_its_key_again(): void
    {
        $this->connect(['way' => 'own', 'url' => 'https://register.test/v1']);
        $this->connect(['way' => 'own', 'url' => 'https://other.test/v1', 'token' => null]);
        $this->assertFalse(IdentityRegister::isConnected($this->institution->id));
    }
}

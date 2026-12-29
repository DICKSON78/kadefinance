<?php

namespace Tests\Feature;

use App\Http\Middleware\ClientPages;
use App\Models\ClickpesaTransaction;
use App\Models\Client;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Lead;
use App\Models\Loan;
use App\Models\NotificationLog;
use App\Models\Originator;
use App\Services\SmsService;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class ClientPagesTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private Client $client;

    private Loan $loan;

    /** @var list<array{string, string}> */
    private array $sent = [];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->institution = $this->createInstitution();
        $this->loan = $this->createDisbursedLoan($this->institution);
        $this->client = $this->loan->client;
        foreach (['apply_on', 'portal_on'] as $key) {
            InstitutionSetting::setValue($this->institution->id, $key, '1');
        }
        $this->app->instance(SmsService::class, new class($this->sent) extends SmsService
        {
            /** @param  list<array{string, string}>  $sent */
            public function __construct(private array &$sent) {}

            protected function dispatch(string $gateway, string $recipient, string $message, array $settings): void
            {
                $this->sent[] = [$recipient, $message];
            }
        });
    }

    private function code(string $phone = '+255 712 345 678'): ?string
    {
        $this->post(route('portal.code', 'TST'), ['phone' => $phone])->assertRedirect(route('portal.sign_in', 'TST'));
        preg_match('/\d{6}/', $this->sent[array_key_last($this->sent) ?? 0][1] ?? '', $code);

        return $code[0] ?? null;
    }

    private function signIn(): void
    {
        $this->post(route('portal.enter', 'TST'), ['code' => $this->code()])->assertRedirect(route('portal.home', 'TST'));
    }

    public function test_a_client_signs_in_with_a_code_and_sees_only_their_own(): void
    {
        $other = $this->createLoan($this->institution, ['product_id' => $this->loan->product_id]);
        $other->client->update(['phone' => '0799999999']);
        $this->get(route('portal.home', 'TST'))->assertRedirect(route('portal.sign_in', 'TST'));

        $this->signIn();

        $this->get(route('portal.home', 'TST'))->assertOk()->assertSee($this->loan->loan_no)->assertDontSee($other->loan_no)->assertHeader('Cache-Control', 'no-store, private');
        $this->get(route('portal.loan', ['TST', $this->loan->id]))->assertOk()->assertSee('130,000');
        $this->get(route('portal.loan', ['TST', $other->id]))->assertNotFound();
        $this->assertStringStartsWith('%PDF', $this->get(route('portal.statement', 'TST'))->assertOk()->getContent());
        $this->get(route('dashboard'))->assertRedirect(route('login'));

        $this->post(route('portal.leave', 'TST'));
        $this->get(route('portal.home', 'TST'))->assertRedirect(route('portal.sign_in', 'TST'));
    }

    public function test_the_code_is_not_kept_where_staff_read_messages(): void
    {
        $code = $this->code();

        $this->assertNotNull($code);
        $this->assertStringNotContainsString($code, NotificationLog::withoutGlobalScopes()->sole()->content);
    }

    public function test_an_unknown_phone_gets_the_same_answer_and_no_message(): void
    {
        $known = $this->post(route('portal.code', 'TST'), ['phone' => '0712345678'])->getSession()->get('success');
        $unknown = $this->post(route('portal.code', 'TST'), ['phone' => '0700000001'])->getSession()->get('success');

        $this->assertSame($known, $unknown);
        $this->assertCount(1, $this->sent);
        $this->post(route('portal.enter', 'TST'), ['code' => '000000'])->assertSessionHasErrors('code');
    }

    public function test_a_code_dies_after_five_wrong_tries_and_after_ten_minutes(): void
    {
        $code = $this->code();
        foreach (range(1, 5) as $try) {
            $this->post(route('portal.enter', 'TST'), ['code' => $code === '111111' ? '222222' : '111111'])->assertSessionHasErrors('code');
        }
        $this->post(route('portal.enter', 'TST'), ['code' => $code])->assertSessionHasErrors('code');

        $this->travel(5)->minutes();
        $code = $this->code();
        $this->travel(11)->minutes();
        $this->post(route('portal.enter', 'TST'), ['code' => $code])->assertSessionHasErrors('code');
    }

    public function test_one_phone_cannot_ask_for_codes_without_end(): void
    {
        foreach (range(1, 2) as $try) {
            $this->post(route('portal.code', 'TST'), ['phone' => '0712345678'])->assertSessionHasNoErrors();
        }
        $this->post(route('portal.code', 'TST'), ['phone' => '255712345678'])->assertSessionHasErrors('phone');
        $this->assertCount(2, $this->sent);
    }

    public function test_people_who_share_a_phone_choose_who_they_are(): void
    {
        $child = $this->createClient($this->institution);
        $child->update(['first_name' => 'Neema']);
        $stranger = $this->createClient($this->institution);
        $stranger->update(['phone' => '0788888888']);

        $this->post(route('portal.enter', 'TST'), ['code' => $this->code()])->assertRedirect(route('portal.sign_in', 'TST'));
        $this->get(route('portal.sign_in', 'TST'))->assertSee('Neema')->assertDontSee($this->loan->loan_no);
        $this->post(route('portal.enter', 'TST'), ['client' => $stranger->id])->assertForbidden();
        $this->post(route('portal.enter', 'TST'), ['client' => $child->id])->assertRedirect(route('portal.home', 'TST'));
        $this->get(route('portal.home', 'TST'))->assertSee('Neema')->assertDontSee($this->loan->loan_no);
    }

    public function test_a_session_ends_when_idle_and_does_not_open_another_institution(): void
    {
        $this->createInstitution('OTH');
        InstitutionSetting::setValue(Institution::where('code', 'OTH')->value('id'), 'portal_on', '1');
        $this->signIn();

        $this->get(route('portal.home', 'OTH'))->assertRedirect(route('portal.sign_in', 'OTH'));

        $this->signIn2();
        $this->travel(31)->minutes();
        $this->get(route('portal.home', 'TST'))->assertRedirect(route('portal.sign_in', 'TST'));
    }

    private function signIn2(): void
    {
        $this->withSession([ClientPages::SESSION => ['institution' => $this->institution->id, 'client' => $this->client->id, 'at' => now()->timestamp]])->get(route('portal.home', 'TST'))->assertOk();
    }

    public function test_the_pages_are_closed_until_switched_on(): void
    {
        InstitutionSetting::setValue($this->institution->id, 'apply_on', '0');
        InstitutionSetting::setValue($this->institution->id, 'portal_on', '0');

        $this->get(route('apply', 'TST'))->assertNotFound();
        $this->get(route('portal.sign_in', 'TST'))->assertNotFound();
        $this->get(route('apply', 'NONE'))->assertNotFound();
    }

    public function test_anybody_can_ask_for_a_loan_and_staff_get_a_lead(): void
    {
        $director = $this->createStaff($this->institution, 'Director');
        $agent = Originator::create(['institution_id' => $this->institution->id, 'name' => 'Juma', 'kind' => 'Agent', 'is_active' => true]);
        $form = ['first_name' => 'Asha', 'last_name' => 'Musa', 'phone' => '0713 000 111', 'amount' => 500000, 'agreed' => 1];
        $this->get(route('apply', 'TST'))->assertOk()->assertSee('Omba mkopo');

        $this->post(route('apply.send', 'TST'), ['agreed' => null] + $form)->assertSessionHasErrors('agreed');
        $this->post(route('apply.send', 'TST'), $form + ['website' => 'http://spam.test'])->assertSessionHas('sent');
        $this->assertSame(0, Lead::count());

        $this->post(route('apply.send', ['code' => 'TST', 'by' => $agent->id]), $form)->assertSessionHas('sent');
        $this->post(route('apply.send', 'TST'), $form)->assertSessionHas('sent');
        $lead = Lead::sole();
        $this->assertSame(['Web', $agent->id, $this->institution->id, 1], [$lead->source, $lead->originator_id, $lead->institution_id, $lead->notes()->count()]);
        $this->assertSame(1, $director->notifications()->count());
    }

    public function test_a_client_asks_for_a_loan_once(): void
    {
        $this->signIn2();
        $ask = fn () => $this->post(route('portal.ask.send', 'TST'), ['product_id' => $this->loan->product_id, 'amount' => 200000, 'tenor' => 2, 'purpose' => 'Stock']);

        $this->get(route('portal.ask', 'TST'))->assertOk();
        $ask()->assertRedirect(route('portal.home', 'TST'));
        $ask()->assertSessionHasErrors('amount');
        $this->assertSame($this->client->id, Lead::sole()->client_id);
        $this->get(route('portal.home', 'TST'))->assertSee('200,000');
    }

    public function test_a_client_pays_by_phone_but_not_more_than_is_owed(): void
    {
        foreach (['clickpesa_enabled' => '1', 'clickpesa_client_id' => 'c', 'clickpesa_api_key' => 'k'] as $key => $value) {
            InstitutionSetting::setValue($this->institution->id, $key, $value);
        }
        Http::fake(['*/generate-token' => Http::response(['success' => true, 'token' => 'Bearer t']), '*/initiate-ussd-push-request' => Http::response(['id' => 'X', 'status' => 'PROCESSING']), '*' => Http::response([], 500)]);
        $this->signIn2();
        $pay = fn (float $amount) => $this->post(route('portal.pay', ['TST', $this->loan->id]), ['amount' => $amount]);

        $pay(5000000)->assertSessionHasErrors('amount');
        $pay(130000)->assertSessionHasNoErrors();
        $pay(130000)->assertSessionHasErrors('amount');

        $request = ClickpesaTransaction::withoutGlobalScopes()->sole();
        $this->assertSame([130000.0, '255712345678', $this->loan->id], [(float) $request->amount, $request->phone, $request->loan_id]);
        $this->assertSame(0, $this->loan->repayments()->count());
    }

    public function test_a_director_switches_the_pages_on(): void
    {
        InstitutionSetting::setValue($this->institution->id, 'portal_on', '0');
        $this->actingAs($this->createStaff($this->institution, 'Director'))->post(route('settings.save'), ['portal_on' => 1])->assertSessionHasNoErrors();
        $this->get(route('settings.index'))->assertOk()->assertSee(route('portal.sign_in', 'TST'));

        Tenant::clear();
        $this->get(route('portal.sign_in', 'TST'))->assertOk();
    }
}

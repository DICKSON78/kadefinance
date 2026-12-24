<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Services\CreditScoringService;
use App\Services\RepaymentService;
use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class CreditScoreTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-01');
        $this->institution = $this->createInstitution();
        $this->actingAs($this->createStaff($this->institution, 'Director'));
    }

    /** @return array<string, int|null> */
    private function points(array $result): array
    {
        return array_column($result['factors'], 'points', 'key');
    }

    public function test_a_new_client_is_scored_on_what_is_known_and_never_called_prime(): void
    {
        $client = $this->createClient($this->institution);
        $client->update(['monthly_income' => 1000000, 'monthly_expenses' => 200000]);
        $loan = $this->createLoan($this->institution, ['client_id' => $client->id, 'monthly_income' => 1000000, 'monthly_expenses' => 200000]);
        $loan->schedules()->create(['installment_no' => 1, 'principal' => 100000, 'interest' => 30000, 'total' => 130000, 'balance' => 130000, 'status' => 'Pending']);

        $result = app(CreditScoringService::class)->assess($client, $loan);
        $points = $this->points($result);

        $this->assertSame([null, null, 25], [$points['punctuality'], $points['current_standing'], $points['affordability']]);
        $this->assertLessThan(80, $result['score']);
        $this->assertGreaterThan(45, $result['score']);
    }

    public function test_installments_larger_than_what_is_left_mean_high_risk(): void
    {
        $loan = $this->createLoan($this->institution, ['monthly_income' => 300000, 'monthly_expenses' => 200000]);
        $loan->schedules()->create(['installment_no' => 1, 'principal' => 100000, 'interest' => 30000, 'total' => 130000, 'balance' => 130000, 'status' => 'Pending']);

        $result = app(CreditScoringService::class)->assess($loan->client, $loan);

        $this->assertSame([0, 'High_Risk'], [$this->points($result)['affordability'], $result['rating']]);
    }

    public function test_paying_on_time_scores_more_than_paying_late(): void
    {
        $prompt = $this->createDisbursedLoan($this->institution); // due today
        $late = $this->createDisbursedLoan($this->institution, ['product_id' => $prompt->product_id]);
        $service = app(RepaymentService::class);
        $service->record($prompt, 130000, '2026-06-01', 'Cash');

        $this->travelTo('2026-06-25');
        $service->record($late, 130000, '2026-06-25', 'Cash');
        // Typed today, but paid on the day it was due.
        $scoring = app(CreditScoringService::class);

        $this->assertSame(35, $this->points($scoring->assess($prompt->client))['punctuality']);
        $this->assertSame(0, $this->points($scoring->assess($late->client))['punctuality']);
    }

    public function test_pages_open_and_the_score_is_kept(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $this->travelTo('2026-08-15');

        $this->post(route('credit.save'), ['client_id' => $loan->client_id])->assertSessionHasNoErrors();
        $this->get(route('credit.index', ['client_id' => $loan->client_id]))->assertOk()->assertSee('A running loan is 75 days late.');
        $this->get(route('credit.monitor'))->assertOk()->assertSee($loan->loan_no);
        $this->assertStringContainsString($loan->loan_no, $this->get(route('credit.monitor', ['export' => 'csv']))->assertOk()->streamedContent());
        $this->assertDatabaseHas('credit_scores', ['client_id' => $loan->client_id, 'rating' => 'High_Risk']);
    }

    public function test_africas_talking_gets_a_form_with_the_key_in_the_header_and_refusals_are_kept(): void
    {
        foreach (['sms_gateway' => 'africastalking', 'sms_username' => 'fedha', 'sms_api_key' => 'secret', 'sms_sender_id' => 'FEDHA'] as $key => $value) {
            InstitutionSetting::setValue($this->institution->id, $key, $value);
        }
        Http::fakeSequence()
            ->push(['SMSMessageData' => ['Message' => 'Sent to 1/1', 'Recipients' => [['status' => 'Success', 'statusCode' => 101]]]], 201)
            ->push(['SMSMessageData' => ['Message' => 'Sent to 0/1', 'Recipients' => [['status' => 'InsufficientBalance', 'statusCode' => 405]]]], 201);

        $sms = app(SmsService::class);
        $this->assertSame('Sent', $sms->send('0712345678', 'Habari', $this->institution->id)->status);
        $refused = $sms->send('0712345678', 'Habari', $this->institution->id);

        $this->assertSame('Failed', $refused->status);
        $this->assertStringContainsString('InsufficientBalance', $refused->error);
        Http::assertSent(fn (Request $request) => $request->isForm() && $request->hasHeader('apiKey', 'secret')
            && $request['username'] === 'fedha' && $request['to'] === '+255712345678');
    }
}

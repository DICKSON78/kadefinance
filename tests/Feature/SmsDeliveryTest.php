<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\NotificationLog;
use App\Services\SmsDelivery;
use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class SmsDeliveryTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();
        $this->institution = $this->createInstitution();
    }

    private function send(string $gateway, array $answer): NotificationLog
    {
        foreach (['sms_gateway' => $gateway, 'sms_username' => 'key', 'sms_api_key' => 'code', 'sms_sender_id' => 'KADE'] as $key => $value) {
            InstitutionSetting::setValue($this->institution->id, $key, $value);
        }
        Http::fake(['*/text' => Http::response($answer), '*/Messages.json' => Http::response($answer, 201), '*' => fn (Request $request) => Http::response($this->report)]);
        $log = app(SmsService::class)->send('0712345678', 'Habari', $this->institution->id);
        $this->travel(2)->minutes();

        return $log->fresh();
    }

    /** @var array<string, mixed> */
    private array $report = [];

    public function test_macksms_is_asked_until_the_message_arrived(): void
    {
        $log = $this->send('macksms', ['success' => true, 'sms_data' => [['action_status' => true, 'messageID' => 77]]]);
        $this->assertSame(['77', 'Waiting'], [$log->gateway_ref, $log->delivery]);

        $this->report = ['details' => ['delivery_status' => ['groupName' => 'PENDING', 'name' => 'ENROUTE (SENT)']]];
        $this->assertSame(0, app(SmsDelivery::class)->check());
        $this->report = ['details' => ['delivery_status' => ['groupName' => 'DELIVERED', 'name' => 'DELIVERED']]];
        $this->assertSame(1, app(SmsDelivery::class)->check());

        $this->assertSame('Delivered', $log->fresh()->delivery);
        $this->assertNotNull($log->fresh()->delivered_at);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'sms_details?messageId=77'));
        $this->actingAs($this->createStaff($this->institution, 'Director'))->get(route('notifications.index', ['delivery' => 'Delivered']))->assertOk()->assertSee('Reached the phone')->assertSee('0712345678');
    }

    public function test_a_message_that_never_arrived_says_why(): void
    {
        $log = $this->send('twilio', ['sid' => 'SM1']);
        $this->report = ['status' => 'undelivered', 'error_code' => 30003, 'error_message' => 'Unreachable destination handset'];

        app(SmsDelivery::class)->check();

        $this->assertSame(['Lost', 'Unreachable destination handset'], array_values($log->fresh()->only(['delivery', 'delivery_note'])));
        Http::assertSent(fn (Request $request) => $request->url() === 'https://api.twilio.com/2010-04-01/Accounts/key/Messages/SM1.json');
    }

    public function test_after_three_days_nobody_asks_any_more_and_other_gateways_are_not_asked(): void
    {
        $log = $this->send('macksms', ['success' => true, 'sms_data' => [['action_status' => true, 'messageID' => 77]]]);
        $this->travel(4)->days();

        app(SmsDelivery::class)->check();

        $this->assertNull($log->fresh()->delivery);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'sms_details'));
    }
}

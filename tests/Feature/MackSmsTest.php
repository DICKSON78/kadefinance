<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Services\SmsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class MackSmsTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();
        $this->institution = $this->createInstitution();
        foreach (['sms_gateway' => 'macksms', 'sms_username' => 'key', 'sms_api_key' => 'code', 'sms_sender_id' => 'KADE'] as $key => $value) {
            InstitutionSetting::setValue($this->institution->id, $key, $value);
        }
    }

    public function test_an_sms_is_sent_with_both_keys_and_a_refusal_is_kept(): void
    {
        Http::fakeSequence()
            ->push(['success' => true, 'sms_data' => [['action_status' => true, 'status' => 'SENT', 'messageID' => 1]]])
            ->push(['success' => true, 'sms_data' => [['action_status' => false, 'status' => 'REJECTED_NOT_ENOUGH_CREDITS', 'description' => 'Not enough credits']]])
            ->push(['success' => false, 'message' => 'Invalid credentials'], 401);
        $send = fn () => app(SmsService::class)->send('0712 345 678', 'Habari', $this->institution->id);

        $this->assertSame('Sent', $send()->status);
        $this->assertSame(['Failed', 'MackSMS: Not enough credits'], array_values($send()->only(['status', 'error'])));
        $this->assertSame(['Failed', 'MackSMS: Invalid credentials'], array_values($send()->only(['status', 'error'])));
        Http::assertSent(fn (Request $request) => $request->url() === 'https://macksms.co.tz/portal/api/text' && $request->hasHeader('Authorization', 'Basic '.base64_encode('key:code'))
            && $request->data() === ['request_type' => 'single_sms', 'sender_id' => 'KADE', 'phone' => '255712345678', 'message' => 'Habari']);
    }

    public function test_the_account_can_be_checked_without_sending(): void
    {
        $this->actingAs($this->createStaff($this->institution, 'Director'));
        Http::fake(['*/balance' => Http::sequence()->push(['success' => true, 'sms_balance' => 0])->push(['success' => true, 'sms_balance' => '50']), '*/senders' => Http::sequence()->push(['success' => true, 'senderids' => []])->push(['success' => true, 'senderids' => [['sender_id' => 'KADE']]])]);

        $this->post(route('settings.sms'))->assertSessionHasErrors([0, 1]);
        $this->post(route('settings.sms'))->assertSessionHas('success', '50 SMS are left. They go out as KADE.');
        Http::assertNotSent(fn (Request $request) => str_ends_with($request->url(), '/text'));
        $this->get(route('settings.index'))->assertOk()->assertSee('Check the account')->assertDontSee('value="code"', false);
        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->post(route('settings.sms'))->assertForbidden();
    }
}

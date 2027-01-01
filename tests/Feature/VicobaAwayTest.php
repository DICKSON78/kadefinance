<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Group;
use App\Models\VicobaFine;
use App\Models\VicobaMeeting;
use App\Support\Tenant;
use App\Support\VicobaRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\RunsVicobaGroup;
use Tests\TestCase;

/** Recording a meeting where there is no internet. */
class VicobaAwayTest extends TestCase
{
    use RefreshDatabase, RunsVicobaGroup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startGroup(['max_loan_multiple' => 3, 'loans_need_request' => false]);
    }

    public function test_the_page_that_stays_on_the_device_says_nothing_about_anybody(): void
    {
        $director = auth()->user();
        $page = $this->get(route('vicoba.away'))->assertOk();

        foreach ([$director->name, $director->email, $this->institution->name, $this->group->name, $this->members[0]->name, csrf_token()] as $private) {
            $page->assertDontSee($private);
        }
        $worker = (string) file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString("const MEETING = '".route('vicoba.away', absolute: false)."';", $worker);
    }

    public function test_a_group_is_taken_with_what_a_meeting_needs_and_it_is_written_down(): void
    {
        $this->meet([['shares' => 10], ['shares' => 5], []], 14);
        $this->meet([['loan_disbursed' => 8000], [], []], 10);
        VicobaFine::create(['institution_id' => $this->institution->id, 'group_id' => $this->group->id, 'member_id' => $this->members[1]->id, 'reason' => 'Kelele', 'amount' => 700, 'paid' => 200, 'status' => 'Open', 'fined_on' => today()]);

        $pack = $this->postJson(route('vicoba.away.take', $this->group))->assertOk()->json();

        $people = collect($pack['members'])->keyBy('id');
        $this->assertSame(today()->subDays(9)->toDateString(), $pack['from']);
        $this->assertEquals([7000, 7000], [$pack['box'], $pack['fund']]);
        $this->assertEquals([10000, 8800, 500], [$people[$this->members[0]->id]['shares'], $people[$this->members[0]->id]['loans'][0]['balance'], $people[$this->members[1]->id]['fine']]);
        $this->assertSame(['id', 'name', 'shares', 'fine', 'loans', 'request'], array_keys($pack['members'][0]));
        $this->assertTrue(AuditLog::where('action', 'EXPORT')->where('entity_id', $this->group->id)->exists());
    }

    public function test_the_groups_that_can_be_taken_are_those_with_members_and_an_open_cycle(): void
    {
        VicobaRules::newGroup($this->institution->id, 'Bila watu', [], []);

        $this->getJson(route('vicoba.away'))->assertOk()->assertJsonPath('groups', [['id' => $this->group->id, 'name' => 'Umoja', 'members' => 3, 'next' => $this->group->nextMeeting()->toDateString()]]);

        $this->group->update(['cycle_status' => 'Closed']);
        $this->getJson(route('vicoba.away'))->assertOk()->assertJsonPath('groups', []);
    }

    public function test_a_meeting_sent_twice_from_a_device_is_saved_once(): void
    {
        $meeting = ['meeting_date' => today()->subDay()->toDateString(), 'items' => [$this->members[0]->id => ['attendance' => 'Present', 'shares' => '4', 'social_fund' => '', 'fine' => '', 'loan_repayment' => '', 'loan_disbursed' => '']], 'auto_fine_absent' => true, 'cash_counted' => '4000', 'place' => '', 'device_key' => 'a-number-of-the-device'];

        $first = $this->postJson(route('vicoba.meeting.store', $this->group), $meeting)->assertOk()->assertJsonMissing(['again' => true])->json('url');
        $this->postJson(route('vicoba.meeting.store', $this->group), $meeting)->assertOk()->assertJson(['saved' => true, 'again' => true, 'url' => $first]);

        $this->assertSame(4000.0, (float) VicobaMeeting::sole()->shares_collected);
        $this->assertBooksAgree();
    }

    public function test_what_the_group_does_not_allow_comes_back_in_words(): void
    {
        $this->postJson(route('vicoba.meeting.store', $this->group), ['meeting_date' => today()->toDateString(), 'items' => [$this->members[0]->id => ['shares' => 40]], 'device_key' => 'x'])
            ->assertUnprocessable()->assertJsonPath('errors.items.0', fn (string $text) => str_contains($text, 'at most 10 shares'));
        $this->assertSame(0, VicobaMeeting::count());
    }

    public function test_only_those_who_run_the_group_can_take_it(): void
    {
        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))->postJson(route('vicoba.away.take', $this->group))->assertOk();
        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->postJson(route('vicoba.away.take', $this->group))->assertForbidden();
        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'))->postJson(route('vicoba.away.take', $this->group))->assertNotFound();

        auth()->logout();
        $this->getJson(route('vicoba.away'))->assertUnauthorized();
        $this->get(route('vicoba.away'))->assertRedirect(route('login'));
    }

    public function test_a_group_that_shared_out_or_is_not_a_vicoba_is_not_taken(): void
    {
        $this->group->update(['cycle_status' => 'Closed']);
        $this->postJson(route('vicoba.away.take', $this->group))->assertUnprocessable()->assertJsonPath('message', fn (string $text) => str_contains($text, 'new cycle'));

        $plain = VicobaRules::newGroup($this->institution->id, 'Kawaida', [], []);
        $plain->forceFill(['is_vicoba' => false])->save();
        $this->postJson(route('vicoba.away.take', $plain))->assertNotFound();
        $this->assertSame(2, Group::count());
    }
}

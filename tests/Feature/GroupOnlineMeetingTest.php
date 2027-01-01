<?php

namespace Tests\Feature;

use App\Http\Middleware\ClientPages;
use App\Models\Client;
use App\Models\InstitutionSetting;
use App\Models\OnlineMeeting;
use App\Models\OutgoingMessage;
use App\Models\User;
use App\Services\OnlineMeetings;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\RunsVicobaGroup;
use Tests\TestCase;

/** An online meeting of a savings group: its members come in through the page of clients, and nobody else does. */
class GroupOnlineMeetingTest extends TestCase
{
    use RefreshDatabase, RunsVicobaGroup;

    private User $host;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startGroup();
        $this->host = auth()->user();
        InstitutionSetting::setValue($this->institution->id, 'portal_on', '1');
    }

    public function test_members_of_the_group_take_part_from_the_page_of_clients(): void
    {
        $meeting = $this->start($this->plan());
        $this->assertSame(4, $meeting->people()->count());
        $at = [$this->institution->code, $meeting->id];

        $this->asClient($this->members[0]->client)->get(route('portal.home', $this->institution->code))->assertOk()->assertSee($meeting->title);
        $page = $this->get(route('portal.meeting', $at))->assertOk()->assertSee('Uko tayari kuingia?')->assertDontSee('End for all');
        $this->assertStringContainsString('microphone=(self)', $page->headers->get('Permissions-Policy'));

        $seat = $this->postJson(route('portal.meeting.enter', $at))->assertOk()->json('seat');
        $this->postJson(route('portal.meeting.pulse', $at), ['seat' => $seat])->assertOk()->assertJsonPath('here.0.name', $this->members[0]->client->full_name)->assertJsonMissing(['phone' => $this->members[0]->client->phone]);
        $this->putJson(route('portal.meeting.minutes', $at), ['minutes' => 'Si katibu'])->assertForbidden();
    }

    public function test_nobody_else_gets_in_not_even_a_client_or_a_member_who_left(): void
    {
        $group = $this->start($this->plan());
        $officer = $this->createStaff($this->institution, 'Loan Officer');
        $staffOnly = app(OnlineMeetings::class)->plan($this->institution->id, $this->host, ['title' => 'Wafanyakazi', 'starts_at' => now()->addHour(), 'minutes_long' => 60], [$officer->id]);
        $stranger = $this->createClient($this->institution);

        foreach ([[$stranger, $group], [$this->members[0]->client, $staffOnly]] as [$client, $meeting]) {
            $this->asClient($client)->get(route('portal.meeting', [$this->institution->code, $meeting->id]))->assertNotFound();
            $this->postJson(route('portal.meeting.enter', [$this->institution->code, $meeting->id]))->assertNotFound();
        }

        $this->members[1]->update(['is_active' => false]);
        $this->asClient($this->members[1]->client)->get(route('portal.meeting', [$this->institution->code, $group->id]))->assertNotFound();
        $this->flushSession();
        $this->get(route('portal.meeting', [$this->institution->code, $group->id]))->assertRedirect(route('portal.sign_in', $this->institution->code));
    }

    public function test_the_secretary_of_the_group_writes_the_minutes_from_the_phone(): void
    {
        $meeting = $this->start($this->plan());
        $place = $meeting->people()->where('client_id', $this->members[2]->client_id)->sole();
        $this->put(route('meet.writer', [$meeting, $place]))->assertSessionHasNoErrors();
        $at = [$this->institution->code, $meeting->id];

        $this->asClient($this->members[2]->client)->putJson(route('portal.meeting.minutes', $at), ['minutes' => 'Tumekubaliana hisa'])->assertOk();
        $this->postJson(route('portal.meeting.promise', $at), ['what' => 'Kulipa faini', 'person' => $meeting->people()->where('client_id', $this->members[0]->client_id)->value('id')])->assertOk();

        $this->asHost()->post(route('meet.end', $meeting));
        $this->asClient($this->members[2]->client)->get(route('portal.meeting', $at))->assertOk()->assertSee('Tumekubaliana hisa')->assertSee('Kulipa faini');
        $this->putJson(route('portal.meeting.minutes', $at), ['minutes' => 'Baada ya kuisha'])->assertForbidden();
    }

    public function test_members_with_a_simple_phone_hear_by_sms_when_the_host_asks_for_it_and_once(): void
    {
        $meeting = $this->plan(['sms' => 1]);
        $this->assertSame(3, OutgoingMessage::where('channel', 'sms')->where('text', 'like', '%inakutana mtandaoni%')->count());

        $this->post(route('meet.tell', $meeting), ['words' => 'Bado haujaanza'])->assertSessionHasErrors('general');
        $this->start($meeting);
        $this->post(route('meet.end', $meeting));
        $this->post(route('meet.tell', $meeting), ['words' => 'Hisa ni 2,000 kuanzia Jumatatu'])->assertSessionHasNoErrors();
        $this->post(route('meet.tell', $meeting), ['words' => 'Mara ya pili'])->assertSessionHasErrors('general');

        $this->assertSame(3, OutgoingMessage::where('text', 'like', '%Hisa ni 2,000%')->count());
        $this->plan();
        $this->assertSame(6, OutgoingMessage::count());
    }

    public function test_who_sat_with_another_is_marked_present_and_the_record_of_the_group_starts_from_it(): void
    {
        $meeting = $this->start($this->plan(['agenda' => "Hisa\nMikopo"]));
        $at = [$this->institution->code, $meeting->id];
        $this->asClient($this->members[0]->client)->postJson(route('portal.meeting.enter', $at))->assertOk();
        $this->asHost()->put(route('meet.present', [$meeting, $meeting->people()->where('client_id', $this->members[1]->client_id)->sole()]))->assertSessionHasNoErrors();
        $this->put(route('meet.present', [$meeting, $meeting->people()->where('client_id', $this->members[0]->client_id)->sole()]))->assertSessionHasErrors('general');
        $this->putJson(route('meet.minutes', $meeting), ['minutes' => 'Maneno ya mkutano']);
        $this->post(route('meet.end', $meeting));

        $page = $this->get(route('vicoba.meeting.create', [$this->group, 'online' => $meeting->id]))->assertOk()->assertSee('Maneno ya mkutano')->assertSee('value="Hisa, Mikopo"', false);

        $this->assertEqualsCanonicalizing([$this->members[0]->client_id, $this->members[1]->client_id], $page->viewData('cameOnline'));
    }

    public function test_a_group_is_asked_only_by_staff_who_look_after_groups(): void
    {
        $cashier = $this->createStaff($this->institution, 'Cashier');
        Tenant::clear();

        $this->actingAs($cashier)->post(route('meet.store'), $this->form())->assertSessionHasErrors('group_id');
        $this->get(route('meet.index'))->assertOk()->assertDontSee($this->group->name);

        $this->assertSame(0, OnlineMeeting::count());
    }

    /**
     * @param  array<string, mixed>  $about
     * @return array<string, mixed>
     */
    private function form(array $about = []): array
    {
        return $about + ['title' => 'Mkutano wa kikundi', 'day' => today()->addDay()->toDateString(), 'time' => '10:00', 'minutes_long' => 60, 'group_id' => $this->group->id];
    }

    /** @param  array<string, mixed>  $about */
    private function plan(array $about = []): OnlineMeeting
    {
        $this->post(route('meet.store'), $this->form($about))->assertSessionHasNoErrors();

        return OnlineMeeting::latest('id')->firstOrFail();
    }

    private function start(OnlineMeeting $meeting): OnlineMeeting
    {
        $this->post(route('meet.start', $meeting))->assertSessionHasNoErrors();

        return $meeting->refresh();
    }

    private function asHost(): static
    {
        Tenant::clear();
        app()->setLocale('sw');

        return $this->actingAs($this->host);
    }

    private function asClient(Client $client): static
    {
        auth()->logout();
        Tenant::clear();

        return $this->withSession([ClientPages::SESSION => ['institution' => $this->institution->id, 'client' => $client->id, 'at' => now()->timestamp]]);
    }
}

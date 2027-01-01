<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\OnlineMeeting;
use App\Models\OnlineMeetingPerson;
use App\Models\User;
use App\Services\MeetingRoom;
use App\Services\OnlineMeetings;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** Video meetings of the staff: who gets in, who does not, and who hears of it. */
class OnlineMeetingTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $host;

    private User $asked;

    private User $notAsked;

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->institution = $this->createInstitution();
        $this->host = $this->createStaff($this->institution, 'Director');
        $this->asked = $this->createStaff($this->institution, 'Loan Officer');
        $this->notAsked = $this->createStaff($this->institution, 'Cashier');
        $this->asked->update(['phone' => '0712 345 678']);
    }

    public function test_only_staff_who_were_asked_get_anything_at_all(): void
    {
        $meeting = $this->liveMeeting();
        $stranger = $this->createStaff($this->createInstitution('OTHER'), 'Director');
        $pages = ['meet.show', 'meet.room', 'meet.news', 'meet.paper'];
        $doors = ['meet.start', 'meet.enter', 'meet.pulse', 'meet.leave'];

        foreach ([$this->notAsked, $stranger] as $user) {
            $this->signIn($user);
            foreach ($pages as $page) {
                $this->get(route($page, $meeting))->assertNotFound();
            }
            foreach ($doors as $door) {
                $this->post(route($door, $meeting), ['seat' => str_repeat('a', 20)])->assertNotFound();
            }
            $this->get(route('meet.index'))->assertOk()->assertDontSee($meeting->title);
        }

        auth()->logout();
        foreach ($pages as $page) {
            $this->get(route($page, $meeting))->assertRedirect(route('login'));
        }
        $this->postJson(route('meet.enter', $meeting))->assertUnauthorized();
        $this->assertSame(0, $meeting->people()->whereNotNull('joined_at')->count());
    }

    public function test_the_door_is_shut_before_the_start_and_after_the_end(): void
    {
        $meeting = $this->plan();
        $this->signIn($this->asked)->get(route('meet.room', $meeting))->assertRedirect(route('meet.show', $meeting));
        $this->post(route('meet.start', $meeting))->assertForbidden();

        $this->signIn($this->host)->post(route('meet.start', $meeting))->assertRedirect(route('meet.room', $meeting));
        $this->signIn($this->asked)->post(route('meet.end', $meeting))->assertForbidden();
        $this->signIn($this->host)->post(route('meet.end', $meeting))->assertRedirect(route('meet.show', $meeting));

        $this->assertSame('Ended', $meeting->refresh()->status);
        $this->signIn($this->asked)->get(route('meet.room', $meeting))->assertRedirect(route('meet.show', $meeting));
        $this->signIn($this->host)->post(route('meet.start', $meeting))->assertSessionHasErrors('general');
    }

    public function test_somebody_taken_off_the_list_is_outside_at_once_and_the_others_no_longer_see_them(): void
    {
        $meeting = $this->liveMeeting();
        $seat = $this->enter($this->asked, $meeting);
        $mine = $this->enter($this->host, $meeting);
        $this->pulse($meeting, $mine)->assertOk()->assertJsonCount(2, 'here');

        $this->delete(route('meet.people.destroy', [$meeting, $meeting->people()->where('user_id', $this->asked->id)->sole()]))->assertSessionHasNoErrors();

        $this->pulse($meeting, $mine)->assertJsonCount(1, 'here');
        $this->signIn($this->asked);
        $this->pulse($meeting, $seat)->assertNotFound();
        $this->get(route('meet.room', $meeting))->assertNotFound();
    }

    public function test_letters_reach_only_the_seat_they_are_for_once_and_say_who_wrote_them(): void
    {
        $meeting = $this->liveMeeting();
        $theirs = $this->enter($this->asked, $meeting);
        $mine = $this->enter($this->host, $meeting);

        $this->pulse($meeting, $mine, [['to' => $theirs, 'body' => 'barua'], ['to' => str_repeat('x', 20), 'body' => 'popote']])->assertOk()->assertJsonCount(0, 'letters');
        $this->assertSame(1, DB::table('online_meeting_letters')->count());

        $this->signIn($this->asked);
        $this->pulse($meeting, $theirs)->assertJsonPath('letters', [['from' => $mine, 'body' => 'barua']]);
        $this->pulse($meeting, $theirs)->assertJsonPath('letters', []);
        $this->pulse($meeting, $mine)->assertConflict();
    }

    public function test_a_second_window_takes_the_seat_and_leaving_gives_it_back(): void
    {
        $meeting = $this->liveMeeting();
        $first = $this->enter($this->host, $meeting);
        $second = $this->enter($this->host, $meeting);

        $this->pulse($meeting, $first)->assertConflict();
        $this->post(route('meet.leave', $meeting), ['seat' => $first])->assertNoContent();
        $this->pulse($meeting, $second)->assertOk()->assertJsonCount(1, 'here');
        $this->post(route('meet.leave', $meeting), ['seat' => $second])->assertNoContent();
        $this->pulse($meeting, $second)->assertConflict();
    }

    public function test_a_room_has_an_end_and_an_ended_meeting_is_empty(): void
    {
        $meeting = $this->liveMeeting();
        $mine = $this->enter($this->host, $meeting);
        foreach (range(2, MeetingRoom::SEATS) as $i) {
            $meeting->people()->create(['institution_id' => $this->institution->id, 'name' => "Mtu {$i}"])->update(['seat' => str_pad((string) $i, 20, 'b'), 'seen_at' => now()]);
        }

        $this->signIn($this->asked)->postJson(route('meet.enter', $meeting))->assertUnprocessable();
        $this->travel(1)->minutes();
        $this->enter($this->asked, $meeting);

        $this->signIn($this->host)->post(route('meet.end', $meeting));
        $this->pulse($meeting, $mine)->assertOk()->assertExactJson(['status' => 'Ended']);
        $this->assertSame(0, $meeting->people()->whereNotNull('seat')->count());
    }

    public function test_an_auditor_who_is_asked_takes_part_but_plans_nothing(): void
    {
        $auditor = $this->createStaff($this->institution, 'Auditor');
        $meeting = $this->plan(['staff' => [$auditor->id]]);
        $this->post(route('meet.start', $meeting));

        $this->enter($auditor, $meeting);
        $this->post(route('meet.store'), $this->form());

        $this->assertSame(1, OnlineMeeting::count());
    }

    public function test_everybody_inside_reads_the_minutes_while_one_writes_and_the_host_gives_the_pen(): void
    {
        $meeting = $this->liveMeeting();
        $theirs = $this->enter($this->asked, $meeting);
        $mine = $this->enter($this->host, $meeting);
        $this->putJson(route('meet.minutes', $meeting), ['minutes' => 'Tumeanza'])->assertOk();
        [$hostPlace, $askedPlace] = [$this->placeOf($meeting, $this->host), $this->placeOf($meeting, $this->asked)];

        $this->signIn($this->asked);
        $first = $this->pulse($meeting, $theirs)->assertJsonPath('book.minutes', 'Tumeanza')->assertJsonPath('writer', $hostPlace->id)->json('book.mark');
        $this->postJson(route('meet.pulse', $meeting), ['seat' => $theirs, 'book' => $first])->assertJsonPath('book', null);
        $this->putJson(route('meet.writer', [$meeting, $askedPlace]))->assertForbidden();

        $this->signIn($this->host)->putJson(route('meet.writer', [$meeting, $askedPlace]))->assertOk();
        $this->putJson(route('meet.minutes', $meeting), ['minutes' => 'Juu yake'])->assertForbidden();
        $this->signIn($this->asked)->putJson(route('meet.minutes', $meeting), ['minutes' => 'Tunaendelea'])->assertOk();
        $this->postJson(route('meet.promise', $meeting), ['what' => 'Piga simu', 'person' => $hostPlace->id])->assertOk();
        $this->signIn($this->host);
        $this->pulse($meeting, $mine)->assertJsonPath('book.minutes', 'Tunaendelea')->assertJsonPath('book.tasks.0.who', $this->host->name);
    }

    public function test_sound_and_screen_are_allowed_in_the_room_and_nowhere_else(): void
    {
        $meeting = $this->liveMeeting();

        $this->assertStringContainsString('microphone=(self), display-capture=(self)', $this->get(route('meet.room', $meeting))->assertOk()->headers->get('Permissions-Policy'));
        $this->assertStringContainsString('microphone=()', $this->get(route('meet.show', $meeting))->headers->get('Permissions-Policy'));
    }

    public function test_staff_of_another_institution_cannot_be_asked(): void
    {
        $stranger = $this->createStaff($this->createInstitution('OTHER'), 'Director');

        $this->signIn($this->host)->post(route('meet.store'), $this->form(['staff' => [$stranger->id]]))->assertSessionHasErrors('staff.0');

        $this->assertSame(0, OnlineMeeting::count());
    }

    public function test_a_meeting_that_repeats_plans_the_next_one_with_the_same_people(): void
    {
        $this->travelTo('2027-03-01 08:00:00');
        $meeting = $this->plan(['day' => '2027-03-01', 'time' => '10:00', 'repeats' => 'week']);
        $this->post(route('meet.start', $meeting));
        $this->travelTo('2027-03-01 11:00:00');
        $this->post(route('meet.end', $meeting));

        $next = OnlineMeeting::where('status', 'Planned')->sole();
        $this->assertSame(['2027-03-08 10:00', 'MT-2027-0002', 2], [$next->starts_at->format('Y-m-d H:i'), $next->number, $next->people()->count()]);
    }

    public function test_a_meeting_the_host_forgot_to_end_is_ended_when_nobody_is_inside(): void
    {
        $meeting = $this->liveMeeting();
        $this->enter($this->host, $meeting);

        $this->travel(29)->minutes();
        $this->assertSame(0, app(OnlineMeetings::class)->closeForgotten());
        $this->travel(5)->minutes();
        $this->assertSame(1, app(OnlineMeetings::class)->closeForgotten());
        $this->assertSame('Ended', $meeting->refresh()->status);
    }

    public function test_the_host_shares_it_on_whatsapp_with_each_colleague_and_the_link_lets_nobody_else_in(): void
    {
        $meeting = $this->plan();

        $shares = $this->get(route('meet.show', $meeting))->assertOk()->assertSee('Share on WhatsApp')->viewData('shares')->values()->all();

        $this->assertCount(1, $shares);
        $this->assertStringStartsWith('https://wa.me/255712345678?text=', $shares[0]);
        $text = rawurldecode($shares[0]);
        foreach ([$this->asked->name, $meeting->title, route('meet.show', $meeting)] as $part) {
            $this->assertStringContainsString($part, $text);
        }
        $this->signIn($this->asked)->get(route('meet.show', $meeting))->assertDontSee('wa.me');
        $this->signIn($this->notAsked)->get(route('meet.show', $meeting))->assertNotFound();
    }

    public function test_minutes_and_promises_are_of_the_host_and_come_out_on_paper(): void
    {
        $meeting = $this->liveMeeting();
        $this->signIn($this->asked)->putJson(route('meet.minutes', $meeting), ['minutes' => 'Uongo'])->assertForbidden();
        $this->signIn($this->host)->putJson(route('meet.minutes', $meeting), ['minutes' => 'Tumekubaliana'])->assertOk();
        $this->post(route('meet.promise', $meeting), ['what' => 'Piga simu', 'person' => 999999])->assertSessionHasErrors('person');
        $this->post(route('meet.promise', $meeting), ['what' => 'Piga simu', 'person' => $meeting->people()->where('user_id', $this->asked->id)->value('id')])->assertSessionHasNoErrors();
        $this->post(route('meet.end', $meeting));

        $task = $meeting->tasks()->sole();
        $this->signIn($this->notAsked)->put(route('meet.tasks.done', $task))->assertNotFound();
        $this->signIn($this->asked)->get(route('meet.tasks'))->assertOk()->assertSee('Piga simu');
        $this->put(route('meet.tasks.done', $task));
        $this->assertNotNull($task->refresh()->done_at);
        $this->assertStringStartsWith('%PDF', $this->get(route('meet.paper', $meeting))->assertOk()->getContent());
    }

    private function signIn(User $user): static
    {
        Tenant::clear();

        return $this->actingAs($user->fresh());
    }

    /**
     * @param  array<string, mixed>  $about
     * @return array<string, mixed>
     */
    private function form(array $about = []): array
    {
        return $about + ['title' => 'Kikao cha wiki', 'day' => today()->addDay()->toDateString(), 'time' => '10:00', 'minutes_long' => 60, 'staff' => [$this->asked->id]];
    }

    /** @param  array<string, mixed>  $about */
    private function plan(array $about = []): OnlineMeeting
    {
        $this->signIn($this->host)->post(route('meet.store'), $this->form($about))->assertSessionHasNoErrors();

        return OnlineMeeting::latest('id')->firstOrFail();
    }

    private function enter(User $user, OnlineMeeting $meeting): string
    {
        return $this->signIn($user)->postJson(route('meet.enter', $meeting))->assertOk()->json('seat');
    }

    /** @param  list<array{to: string, body: string}>  $letters */
    private function pulse(OnlineMeeting $meeting, string $seat, array $letters = []): TestResponse
    {
        return $this->postJson(route('meet.pulse', $meeting), ['seat' => $seat, 'letters' => $letters]);
    }

    private function placeOf(OnlineMeeting $meeting, User $user): OnlineMeetingPerson
    {
        return $meeting->people()->where('user_id', $user->id)->sole();
    }

    private function liveMeeting(): OnlineMeeting
    {
        $meeting = $this->plan();
        $this->post(route('meet.start', $meeting))->assertSessionHasNoErrors();

        return $meeting->refresh();
    }
}

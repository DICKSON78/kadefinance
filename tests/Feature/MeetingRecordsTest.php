<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\OnlineMeeting;
use App\Models\User;
use App\Services\OnlineMeetings;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** The register of meetings: when each was held, what it was about, and who may read it. */
class MeetingRecordsTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $officer;

    private User $accountant;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->institution = $this->createInstitution();
        $this->officer = $this->createStaff($this->institution, 'Loan Officer');
        $this->accountant = $this->createStaff($this->institution, 'Accountant');
    }

    public function test_a_meeting_held_in_a_room_is_written_down_with_who_came_and_its_signed_minutes(): void
    {
        $this->signIn($this->officer)->post(route('meet.records.store'), $this->form(['staff' => [$this->accountant->id], 'others' => "Juma Ally\nRehema Said\nJuma Ally", 'files' => [UploadedFile::fake()->create('signed.pdf', 20, 'application/pdf')]]))->assertSessionHasNoErrors();

        $meeting = OnlineMeeting::withoutGlobalScopes()->sole();
        $this->assertSame(['Ended', 'Arusha office', '10:00', '11:30'], [$meeting->status, $meeting->place, $meeting->started_at->format('H:i'), $meeting->ended_at->format('H:i')]);
        $this->assertSame(4, $meeting->people()->whereNotNull('joined_at')->count());
        $this->get(route('meet.records'))->assertOk()->assertSee('Late loans')->assertSee('Arusha office')->assertSee('4 of 4');
        $this->get(route('meet.show', $meeting))->assertOk()->assertSee('signed.pdf')->assertSee('Rehema Said');
        $this->assertStringStartsWith('%PDF', $this->get(route('meet.paper', $meeting))->assertOk()->getContent());
        // Nobody is called to a meeting that is over.
        $this->assertSame(0, $this->accountant->notifications()->count());
    }

    public function test_a_meeting_still_to_come_is_planned_and_not_recorded(): void
    {
        $this->travelTo(today()->setTime(9, 0));
        $this->signIn($this->officer)->post(route('meet.records.store'), $this->form(['day' => today()->toDateString()]))->assertSessionHasErrors('time');
        $this->assertSame(0, OnlineMeeting::withoutGlobalScopes()->count());
    }

    public function test_records_open_to_those_who_were_asked_and_to_whoever_looks_after_all_of_them(): void
    {
        $this->signIn($this->officer)->post(route('meet.records.store'), $this->form(['files' => [UploadedFile::fake()->create('signed.pdf', 20, 'application/pdf')]]));
        $meeting = OnlineMeeting::withoutGlobalScopes()->sole();
        $paper = $meeting->documents()->sole();
        $director = $this->createStaff($this->institution, 'Director');

        foreach ([$this->accountant, $this->createStaff($this->createInstitution('OTHER'), 'Director')] as $user) {
            $this->signIn($user)->get(route('meet.records'))->assertOk()->assertDontSee('Late loans');
            foreach ([route('meet.show', $meeting), route('meet.paper', $meeting), route('documents.show', $paper)] as $url) {
                $this->get($url)->assertNotFound();
            }
        }
        foreach ([$director, $this->createStaff($this->institution, 'Auditor')] as $user) {
            $this->signIn($user)->get(route('meet.records'))->assertOk()->assertSee('Late loans');
            $this->get(route('meet.show', $meeting))->assertOk();
            $this->get(route('documents.show', $paper))->assertOk();
        }
        $this->signIn($director)->post(route('meet.papers', $meeting), [])->assertNotFound();
        $this->delete(route('documents.destroy', $paper))->assertForbidden();
    }

    public function test_a_running_meeting_stays_closed_to_a_director_who_was_not_asked(): void
    {
        $meeting = app(OnlineMeetings::class)->plan($this->institution->id, $this->officer, ['title' => 'Private', 'starts_at' => now(), 'minutes_long' => 30]);
        app(OnlineMeetings::class)->start($meeting);
        $this->signIn($this->createStaff($this->institution, 'Director'))->get(route('meet.show', $meeting))->assertNotFound();
        $this->get(route('meet.room', $meeting))->assertNotFound();
        $this->get(route('meet.records'))->assertOk()->assertDontSee('Private');
    }

    public function test_records_are_found_by_day_by_words_and_by_how_they_were_held(): void
    {
        $this->signIn($this->officer)->post(route('meet.records.store'), $this->form(['title' => 'January plans', 'day' => '2026-01-15', 'minutes' => 'We buy a motorcycle']));
        $this->post(route('meet.records.store'), $this->form(['title' => 'March plans', 'day' => '2026-03-15']));
        $off = app(OnlineMeetings::class)->plan($this->institution->id, $this->officer, ['title' => 'Called off', 'starts_at' => now()->addDay(), 'minutes_long' => 30]);
        app(OnlineMeetings::class)->cancel($off, 'The director travelled');

        $this->get(route('meet.records', ['from' => '2026-03-01', 'to' => '2026-03-15']))->assertSee('March plans')->assertDontSee('January plans');
        $this->get(route('meet.records', ['search' => 'motorcycle']))->assertSee('January plans')->assertDontSee('March plans');
        $this->get(route('meet.records', ['how' => 'online']))->assertDontSee('March plans');
        $this->get(route('meet.records', ['show' => 'off']))->assertSee('The director travelled')->assertDontSee('March plans');
        $this->assertStringStartsWith('%PDF', $this->get(route('meet.records.paper', ['from' => '2026-01-01']))->assertOk()->getContent());
    }

    public function test_the_host_and_a_director_correct_the_minutes_and_what_they_said_before_is_kept(): void
    {
        $meeting = $this->recorded(['staff' => [$this->accountant->id]]);
        foreach ([$this->officer, $this->createStaff($this->institution, 'Director')] as $at => $user) {
            $this->signIn($user)->get(route('meet.records'))->assertOk()->assertSee('correctMinutes(this)', false);
            $this->get(route('meet.show', $meeting))->assertOk()->assertSee('Save the minutes');
            $this->put(route('meet.minutes', $meeting), ['minutes' => "Decision: number {$at}"])->assertSessionHasNoErrors()->assertRedirect();
            $this->assertSame("Decision: number {$at}", $meeting->fresh()->minutes);
        }
        $this->assertSame(['Each officer visits five clients.', 'Decision: number 0'], AuditLog::where('entity_type', 'OnlineMeeting')->where('action', 'UPDATE')->orderBy('id')->get()->pluck('old_values.minutes')->all());
    }

    public function test_others_neither_correct_nor_delete_a_record(): void
    {
        $meeting = $this->recorded(['staff' => [$this->accountant->id]]);
        foreach ([[$this->accountant, 403], [$this->createStaff($this->institution, 'Auditor'), 302], [$this->createStaff($this->institution, 'Cashier'), 404], [$this->createStaff($this->createInstitution('OTHER'), 'Director'), 404]] as [$user, $status]) {
            $this->signIn($user)->get(route('meet.records'))->assertOk()->assertDontSee('data-words', false)->assertDontSee('data-record', false);
            $this->assertContains($this->put(route('meet.minutes', $meeting), ['minutes' => 'Changed'])->status(), [403, 404]);
            foreach (['minutes', 'record'] as $what) {
                $this->delete(route('meet.destroy', $meeting), ['what' => $what, 'reason' => 'No reason'])->assertStatus($status);
            }
        }
        $this->assertSame('Each officer visits five clients.', OnlineMeeting::withoutGlobalScopes()->sole()->minutes);
    }

    public function test_whoever_held_the_pen_deletes_the_minutes_but_not_the_record(): void
    {
        $meeting = $this->recorded(['staff' => [$this->accountant->id]]);
        $meeting->people()->where('user_id', $this->accountant->id)->update(['writes' => true]);
        $this->signIn($this->accountant)->delete(route('meet.destroy', $meeting), ['what' => 'record', 'reason' => 'A test'])->assertForbidden();
        $this->delete(route('meet.destroy', $meeting), ['what' => 'minutes'])->assertSessionHasErrors('reason');
        $this->delete(route('meet.destroy', $meeting), ['what' => 'minutes', 'reason' => 'A test'])->assertSessionHas('success');
        $this->assertNull($meeting->fresh()->minutes);
        $this->assertSame('Each officer visits five clients.', AuditLog::where('summary', 'like', 'Deleted the minutes%')->sole()->old_values['minutes']);
    }

    public function test_a_record_goes_with_everything_in_it_once_no_signed_minutes_are_kept_and_its_number_is_not_given_again(): void
    {
        $meeting = $this->recorded(['files' => [UploadedFile::fake()->create('signed.pdf', 20, 'application/pdf')]]);
        $signed = $meeting->documents()->sole();
        $director = $this->createStaff($this->institution, 'Director');
        $this->signIn($director)->delete(route('meet.destroy', $meeting), ['what' => 'record', 'reason' => 'A test']);
        $this->assertModelExists($meeting);

        $signed->update(['type' => 'Photo']);
        $this->delete(route('meet.destroy', $meeting), ['what' => 'record', 'reason' => 'A test'])->assertRedirect(route('meet.records'));
        $this->assertModelMissing($meeting);
        $this->assertModelMissing($signed);
        Storage::disk('local')->assertMissing($signed->path);
        $this->assertSame('Late loans', AuditLog::where('action', 'DELETE')->where('entity_code', $meeting->number)->sole()->old_values['title']);
        $this->assertNotSame($meeting->number, $this->recorded()->number);
    }

    public function test_a_meeting_still_to_come_is_not_deleted_but_one_that_was_called_off_is(): void
    {
        $meeting = app(OnlineMeetings::class)->plan($this->institution->id, $this->officer, ['title' => 'Plans', 'starts_at' => now()->addDay(), 'minutes_long' => 30]);
        $this->signIn($this->officer)->delete(route('meet.destroy', $meeting), ['what' => 'record', 'reason' => 'A test'])->assertForbidden();
        app(OnlineMeetings::class)->cancel($meeting, 'The director travelled');
        $this->delete(route('meet.destroy', $meeting), ['what' => 'record', 'reason' => 'A test'])->assertRedirect(route('meet.records', ['show' => 'off']));
        $this->assertModelMissing($meeting);
    }

    /** @param  array<string, mixed>  $more */
    private function recorded(array $more = []): OnlineMeeting
    {
        $this->signIn($this->officer)->post(route('meet.records.store'), $this->form($more))->assertSessionHasNoErrors();

        return OnlineMeeting::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    private function form(array $more = []): array
    {
        return $more + ['title' => 'Late loans', 'place' => 'Arusha office', 'day' => today()->subDay()->toDateString(), 'time' => '10:00', 'minutes_long' => 90, 'minutes' => 'Each officer visits five clients.'];
    }

    private function signIn(User $user): static
    {
        Tenant::clear();

        return $this->actingAs($user);
    }
}

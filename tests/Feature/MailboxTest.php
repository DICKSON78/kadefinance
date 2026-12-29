<?php

namespace Tests\Feature;

use App\Mail\PlainMessage;
use App\Models\Client;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\MailDraft;
use App\Models\Mailing;
use App\Models\NotificationLog;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class MailboxTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->travelTo('2027-03-10 09:00:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->client = $this->createClient($this->institution);
        $this->client->update(['email' => 'bob@test.example']);
        $this->actingAs($this->director);
    }

    /** @param  array<string, mixed>  $values */
    private function send(array $values = []): TestResponse
    {
        return $this->post(route('campaigns.mailings.compose'), $values + ['channel' => 'email', 'to' => ['client:'.$this->client->id], 'subject' => 'Hello', 'body' => 'Dear {name}, come by.']);
    }

    /** @param  array<string, mixed>  $values */
    private function message(array $values = []): NotificationLog
    {
        return NotificationLog::create($values + ['institution_id' => $this->institution->id, 'channel' => 'email', 'recipient' => 'bob@test.example', 'subject' => 'Old one', 'content' => 'Words', 'status' => 'Sent', 'sent_at' => now()]);
    }

    public function test_a_message_goes_to_each_person_alone_with_its_file_and_is_kept(): void
    {
        $this->send(['to' => ['client:'.$this->client->id], 'files' => [UploadedFile::fake()->create('terms.pdf', 20, 'application/pdf')]])->assertSessionHasNoErrors()->assertRedirect(route('campaigns.mailings', ['folder' => 'sent']));

        Mail::assertSent(PlainMessage::class, fn (PlainMessage $mail) => $mail->hasTo('bob@test.example') && $mail->text === 'Dear Bob, come by.' && count($mail->attachments()) === 1);
        $kept = NotificationLog::sole();
        $this->assertSame([['terms.pdf'], $this->director->id, $this->institution->id], [$kept->files, $kept->created_by, $kept->institution_id]);
        $page = $this->get(route('campaigns.mailings', ['m' => $kept->id]))->assertOk()->assertSee('Bob Client')->assertSee('terms.pdf');
        $this->assertCount(1, $page->viewData('messages')->items());
        $this->get(route('campaigns.mailings.message', $kept))->assertOk()->assertSee('Dear Bob, come by.')->assertDontSee('<html', false);

        $this->send(['to' => ['one@test.example', 'two@test.example'], 'body' => 'Hello.'])->assertSessionHasNoErrors();
        Mail::assertSent(PlainMessage::class, fn (PlainMessage $mail) => $mail->hasTo('one@test.example') && ! $mail->hasTo('two@test.example'));
    }

    public function test_what_cannot_arrive_is_stopped_before_anything_is_sent(): void
    {
        $silent = $this->createClient($this->institution);
        foreach ([['to' => []], ['to' => ['client:'.$silent->id]], ['to' => ['not-an-address']], ['to' => ['client:999']], ['to' => ['x@test.example']], ['body' => 'You owe {balance}'], ['body' => 'Hi {nobody}'], ['channel' => 'sms', 'to' => ['x@test.example'], 'body' => 'Hi']] as $wrong) {
            $this->send($wrong)->assertSessionHasErrors('to');
        }
        $this->send(['subject' => ''])->assertSessionHasErrors('subject');

        Mail::assertNothingSent();
        $this->assertSame(0, NotificationLog::count());
    }

    public function test_an_sms_goes_from_the_same_window(): void
    {
        $this->send(['channel' => 'sms', 'subject' => ''])->assertSessionHasNoErrors()->assertRedirect(route('campaigns.mailings', ['folder' => 'sms']));

        $this->assertSame(['sms', 'Dear Bob, come by.'], array_values(NotificationLog::sole()->only(['channel', 'content'])));
        $this->get(route('campaigns.mailings', ['folder' => 'sms']))->assertSee('come by.');
        $this->get(route('campaigns.mailings'))->assertDontSee('come by.');
    }

    public function test_folders_labels_and_search_show_what_belongs_there(): void
    {
        $this->message(['subject' => 'Statement of March', 'related_type' => Mailing::class, 'related_id' => 1]);
        $this->message(['subject' => 'Broken one', 'status' => 'Failed', 'error' => 'No such mailbox']);
        $see = fn (array $query) => $this->get(route('campaigns.mailings', $query))->assertOk();

        $see([])->assertSee('Statement of March')->assertDontSee('Broken one');
        $see(['folder' => 'statements'])->assertSee('Statement of March')->assertDontSee('Broken one');
        $see(['folder' => 'personal'])->assertSee('Broken one')->assertDontSee('Statement of March');
        $see(['folder' => 'failed', 'm' => NotificationLog::where('status', 'Failed')->value('id')])->assertSee('Broken one')->assertSee('No such mailbox');
        // By the name of the client, which the message itself does not hold.
        $see(['q' => 'Client'])->assertSee('Statement of March');
        $see(['q' => 'zebra'])->assertSee('Nothing found');
        $this->get(route('campaigns.mailings', ['folder' => 'nowhere']))->assertNotFound();
    }

    public function test_it_says_when_nothing_really_leaves(): void
    {
        $this->get(route('campaigns.mailings'))->assertSee('Emails and SMS do');
        InstitutionSetting::setValue($this->institution->id, 'smtp_host', 'smtp.test.example');
        $this->get(route('campaigns.mailings'))->assertSee('SMS do')->assertDontSee('Emails and SMS do');
        InstitutionSetting::setValue($this->institution->id, 'sms_gateway', 'macksms');
        $this->get(route('campaigns.mailings'))->assertDontSee('not leave this system');
    }

    public function test_a_star_is_of_one_person_and_goes_off_again(): void
    {
        $message = $this->message();
        $star = fn () => $this->postJson(route('campaigns.mailings.star', $message))->assertOk()->json('starred');

        $this->assertTrue($star());
        $this->get(route('campaigns.mailings', ['folder' => 'starred']))->assertSee('Old one');
        $this->actingAs($this->createStaff($this->institution, 'Director'))->get(route('campaigns.mailings', ['folder' => 'starred']))->assertDontSee('Old one');
        $this->actingAs($this->director);
        $this->assertFalse($star());
    }

    public function test_a_draft_is_kept_changed_and_gone_when_sent(): void
    {
        $save = fn (array $values) => $this->postJson(route('campaigns.mailings.draft'), $values + ['channel' => 'email', 'recipients' => [['value' => 'client:'.$this->client->id, 'name' => 'Bob']], 'subject' => 'Half done'])->assertOk()->json('id');
        $id = $save(['body' => 'One']);
        $this->assertSame($id, $save(['id' => $id, 'body' => 'Two']));
        $this->assertSame('Two', MailDraft::sole()->body);
        $this->get(route('campaigns.mailings', ['folder' => 'drafts']))->assertOk()->assertSee('Half done');

        $other = $this->createStaff($this->institution, 'Director');
        $this->actingAs($other)->get(route('campaigns.mailings', ['folder' => 'drafts']))->assertDontSee('Half done');
        $this->delete(route('campaigns.mailings.discard', $id))->assertNotFound();
        $this->actingAs($this->director)->send(['draft' => $id])->assertSessionHasNoErrors();
        $this->assertSame(0, MailDraft::count());
    }

    public function test_people_are_found_only_when_they_can_be_reached(): void
    {
        $this->createClient($this->institution)->update(['first_name' => 'Bobby', 'email' => null]);
        $names = fn (string $channel) => collect($this->getJson(route('campaigns.mailings.people', ['q' => 'Bob', 'channel' => $channel]))->json())->pluck('name')->all();

        $this->assertSame(['Bob Client'], $names('email'));
        $this->assertSame(['Bob Client', 'Bobby Client'], $names('sms'));
    }

    public function test_the_mail_of_an_institution_is_its_own(): void
    {
        $message = $this->message();
        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))->get(route('campaigns.mailings'))->assertForbidden();

        Tenant::clear();
        $other = $this->createInstitution('OTH');
        InstitutionSetting::setValue($other->id, 'smtp_from_address', 'other@test.example');
        $this->actingAs($this->createStaff($other, 'Director'));
        $this->get(route('campaigns.mailings'))->assertOk()->assertDontSee('Old one');
        $this->get(route('campaigns.mailings', ['m' => $message->id]))->assertOk()->assertDontSee('Old one');
        $this->get(route('campaigns.mailings.message', $message))->assertNotFound();
        $this->postJson(route('campaigns.mailings.star', $message))->assertNotFound();
        $this->assertSame([], $this->getJson(route('campaigns.mailings.people', ['q' => 'Bob']))->json());
        $this->send()->assertSessionHasErrors('to');
    }
}

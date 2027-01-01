<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BillingInvoice;
use App\Models\Branch;
use App\Models\Client;
use App\Models\Document;
use App\Models\Institution;
use App\Models\Role;
use App\Models\SupportRequest;
use App\Models\User;
use App\Services\SubscriptionService;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class SupportTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private User $owner;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = $this->createStaff(null, 'Super');
        $this->institution = $this->createInstitution();
    }

    private function goIn(): void
    {
        $this->actingAs($this->owner)->post(route('saas.institutions.enter', $this->institution))->assertRedirect(route('home'));
    }

    public function test_the_platform_opens_an_institution_without_a_password_and_sees_what_its_director_sees(): void
    {
        $loan = $this->createLoan($this->institution);
        $other = $this->createClient($this->createInstitution('OTH'));
        $this->goIn();

        $this->get(route('home'))->assertOk()->assertSee('Your apps')->assertSee('Nothing you do here is saved')->assertSee('FedhaDesk Support')->assertSee('MFI Core');
        $this->get(route('loans.show', $loan))->assertOk()->assertSee($loan->loan_no);
        $this->get(route('users.index'))->assertOk();
        $this->get(route('settings.index'))->assertOk();
        // Inside one institution, the records of another stay closed.
        $this->get(route('clients.show', $other))->assertNotFound();

        $this->post(route('support.leave'))->assertRedirect(route('saas.institutions.show', $this->institution));
        $this->get(route('loans.show', $loan))->assertForbidden();
        $this->assertAuthenticatedAs($this->owner);
        $this->assertDatabaseHas('users', ['id' => $this->owner->id, 'institution_id' => null, 'account_type' => 'Super', 'name' => $this->owner->name]);
    }

    public function test_the_office_reads_that_support_looked_and_under_which_name(): void
    {
        $this->goIn();

        $entry = AuditLog::withoutGlobalScopes()->where('action', 'SUPPORT')->sole();
        $this->assertSame([$this->institution->id, 'FedhaDesk Support', null], [$entry->institution_id, $entry->username, $entry->user_id]);
    }

    public function test_a_form_runs_and_answers_but_leaves_nothing_behind(): void
    {
        $client = $this->createClient($this->institution);
        $clients = Client::withoutGlobalScopes()->count();
        $this->goIn();

        $this->from(route('admin.branches'))->post(route('admin.branches.store'), ['name' => 'Mbeya', 'code' => 'MBY'])->assertRedirect(route('admin.branches'))->assertSessionHas('info', fn (string $text) => str_contains($text, 'Branch "Mbeya" created.') && str_contains($text, 'Nothing was saved'));
        $this->assertSame(0, Branch::withoutGlobalScopes()->where('code', 'MBY')->count());
        $this->from(route('admin.branches'))->post(route('admin.branches.store'), ['name' => ''])->assertSessionHasErrors('name');

        $this->delete(route('records.destroy', ['client', $client->id]));
        $this->assertSame($clients, Client::withoutGlobalScopes()->count());
    }

    public function test_a_file_removed_or_sent_in_a_visit_is_untouched_on_the_disk(): void
    {
        Storage::fake('local');
        $client = $this->createClient($this->institution);
        $paper = Document::attach($client, UploadedFile::fake()->image('kitambulisho.jpg'), 'National ID');
        $before = Storage::disk('local')->allFiles();
        $disk = Storage::disk('local');
        $this->goIn();

        $this->delete(route('documents.destroy', $paper))->assertRedirect();
        $this->post(route('support.store'), ['kind' => 'help', 'subject' => 'Try', 'body' => 'Try', 'file' => UploadedFile::fake()->image('screen.jpg')])->assertSessionHasNoErrors();

        $this->assertSame($before, $disk->allFiles());
        $this->assertTrue($paper->fresh()->exists);
        $this->assertSame(0, SupportRequest::count());
    }

    public function test_the_real_fault_is_shown_to_support_and_never_to_the_office(): void
    {
        config(['app.debug' => false]);
        $this->breaksOnPurpose = true;
        Route::middleware(['web', 'auth'])->match(['GET', 'POST'], '/zz-broken', fn () => throw new \RuntimeException('Column zz is missing'))->name('zz.broken');
        $this->actingAs($this->createStaff($this->institution, 'Director'));
        $this->get('/zz-broken')->assertStatus(500)->assertDontSee('Column zz is missing');

        $this->goIn();
        $this->get('/zz-broken')->assertStatus(500)->assertSee('Column zz is missing')->assertSee('SupportTest.php');
        $this->from(route('home'))->post('/zz-broken')->assertRedirect(route('home'))->assertSessionHas('error', fn (string $text) => str_contains($text, 'Column zz is missing'));
    }

    public function test_support_can_look_with_the_eyes_of_another_role(): void
    {
        $cashier = Role::firstOrCreate(['code' => 'cashier', 'is_system' => true], ['name' => 'Cashier', 'is_active' => true]);
        $this->goIn();
        $this->get(route('users.index'))->assertOk();

        $this->post(route('support.look'), ['role' => $cashier->id])->assertRedirect(route('home'));
        $this->get(route('users.index'))->assertForbidden();
        $this->post(route('support.look'), ['role' => Role::firstOrCreate(['code' => 'super_admin'], ['name' => 'Super'])->id]);
        $this->get(route('saas.institutions'))->assertOk();
        $this->get(route('users.index'))->assertForbidden();
    }

    public function test_staff_of_an_institution_never_reach_the_platform_or_a_visit(): void
    {
        $director = $this->createStaff($this->institution, 'Director');
        $other = $this->createInstitution('OTH');
        $this->actingAs($director)->withSession(['support_inside' => $other->id]);

        $this->post(route('saas.institutions.enter', $other))->assertForbidden();
        $this->post(route('support.look'), ['role' => 1])->assertForbidden();
        foreach (['saas.dashboard', 'saas.institutions', 'saas.support', 'saas.plans'] as $page) {
            $this->get(route($page))->assertForbidden();
        }
        $this->get(route('home'))->assertOk()->assertDontSee('Nothing you do here is saved');
        $this->assertSame($this->institution->id, Tenant::currentId());
    }

    public function test_an_institution_asks_and_the_platform_answers(): void
    {
        Storage::fake('local');
        $cashier = $this->createStaff($this->institution, 'Cashier');
        $this->actingAs($cashier)->get(route('support.index'))->assertOk();
        $this->post(route('support.store'), ['kind' => 'help', 'subject' => 'Payment shows an error', 'body' => 'Code AB12', 'page' => '/loans', 'file' => UploadedFile::fake()->image('screen.jpg')])->assertSessionHasNoErrors();
        $asked = SupportRequest::sole();
        $this->assertSame([$this->institution->id, 'Waiting', 1], [$asked->institution_id, $asked->status, $this->owner->notifications()->count()]);

        // A colleague does not read it, the director does, and another institution never.
        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))->get(route('support.show', $asked))->assertNotFound();
        $this->actingAs($this->createStaff($this->institution, 'Director'))->get(route('support.show', $asked))->assertOk()->assertSee('Code AB12');
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'))->get(route('support.show', $asked))->assertNotFound();
        $this->get(route('support.file', $asked->messages()->sole()))->assertNotFound();

        $this->actingAs($this->owner)->get(route('saas.support'))->assertOk()->assertSee('Payment shows an error');
        $this->get(route('saas.support.show', $asked))->assertOk();
        $this->get(route('support.file', $asked->messages()->sole()))->assertOk();
        $this->post(route('saas.support.answer', $asked), ['body' => 'It works now.'])->assertSessionHasNoErrors();
        $this->assertSame(['Answered', 1], [$asked->fresh()->status, $cashier->notifications()->count()]);
        // The owner read the question by opening it.
        $this->getJson(route('alerts.feed'))->assertJsonPath('support.badge', 0)->assertJsonPath('support.rows.0.words', 'It works now.');
        $this->post(route('saas.institutions.enter', $this->institution), ['page' => '//evil.test'])->assertRedirect(route('home'));
        $this->post(route('saas.institutions.enter', $this->institution), ['page' => '/loans'])->assertRedirect('/loans');
        $this->post(route('support.leave'));

        // The answer stands behind the support icon and not behind the bell, until it is opened.
        $this->actingAs($cashier)->getJson(route('alerts.feed'))->assertJsonPath('badge', 0)->assertJsonCount(0, 'alerts')->assertJsonPath('newest.title', 'FedhaDesk answered')
            ->assertJsonPath('support.badge', 1)->assertJsonPath('support.rows.0.who', 'FedhaDesk')->assertJsonPath('support.rows.0.words', 'It works now.')->assertJsonPath('support.rows.0.isNew', true);
        $this->get(route('support.show', $asked))->assertSee('It works now.');
        $this->getJson(route('alerts.feed'))->assertJsonPath('support.badge', 0);
        $this->post(route('support.close', $asked))->assertSessionHasNoErrors();
        $this->post(route('support.answer', $asked), ['body' => 'It is back.']);
        $this->assertSame('Waiting', $asked->fresh()->status);
    }

    public function test_an_office_and_the_platform_speak_in_the_live_chat(): void
    {
        Storage::fake('local');
        $cashier = $this->createStaff($this->institution, 'Cashier');
        $this->actingAs($cashier)->get(route('support.index'))->assertOk()->assertSee('Chat with FedhaDesk');
        $this->getJson(route('support.chat'))->assertExactJson(['here' => false]);
        $this->actingAs($this->owner)->getJson(route('alerts.feed', ['here' => 1]))->assertOk();

        $this->actingAs($cashier)->postJson(route('support.chat.send'), ['body' => ''])->assertUnprocessable();
        $this->postJson(route('support.chat.send'), ['body' => 'The till does not open', 'page' => '/tills', 'open' => 1])->assertOk()->assertJsonPath('here', true)->assertJsonPath('messages.0.mine', true);
        $this->postJson(route('support.chat.send'), ['file' => UploadedFile::fake()->image('till.jpg'), 'open' => 1])->assertOk();
        $talk = SupportRequest::sole();
        $this->assertSame(['chat', '/tills', 2, 1], [$talk->kind, $talk->page, $talk->messages()->count(), $this->owner->notifications()->count()]);

        // The platform reads along, and the cashier sees that it was seen and that somebody writes.
        $this->actingAs($this->owner)->get(route('saas.support', ['show' => 'chats']))->assertOk()->assertSee('The till does not open');
        $this->getJson(route('saas.support.news', [$talk, 'open' => 1, 'types' => 1]))->assertOk()->assertJsonCount(2, 'messages')->assertJsonPath('messages.0.mine', false);
        $last = $talk->messages()->max('id');
        $this->actingAs($cashier)->getJson(route('support.chat', ['after' => $last, 'open' => 1]))->assertJsonPath('types', true)->assertJsonPath('seen', $last)->assertJsonCount(0, 'messages');

        // The answer stands behind the support icon until the chat is open, and words in a row ring once.
        $this->actingAs($this->owner)->postJson(route('saas.support.answer', $talk), ['body' => 'Which till?', 'open' => 1])->assertOk();
        $this->actingAs($cashier)->getJson(route('alerts.feed'))->assertJsonPath('support.badge', 1)->assertJsonPath('support.rows.0.words', 'Which till?')->assertJsonPath('badge', 0);
        $this->actingAs($this->owner);
        $this->postJson(route('saas.support.answer', $talk), ['body' => 'Are you there?', 'open' => 1]);
        $this->postJson(route('saas.support.answer', $talk), ['body' => 'We wait for you.', 'open' => 1]);
        $this->assertSame(1, $cashier->notifications()->count());
        $this->actingAs($cashier)->getJson(route('support.chat', ['after' => $last]))->assertJsonPath('unread', 3)->assertJsonCount(3, 'messages');
        $this->getJson(route('support.chat', ['after' => $last, 'open' => 1]))->assertJsonPath('unread', 0);
        $this->getJson(route('alerts.feed'))->assertJsonPath('support.badge', 0);
        $this->assertSame(0, $cashier->unreadNotifications()->count());
    }

    public function test_a_chat_stays_between_its_writer_and_the_platform(): void
    {
        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->postJson(route('support.chat.send'), ['body' => 'A secret of ours'])->assertOk();
        $talk = SupportRequest::sole();

        foreach ([$this->createStaff($this->institution, 'Loan Officer'), $this->createStaff($this->createInstitution('OTH'), 'Director')] as $user) {
            $this->actingAs($user)->getJson(route('support.chat'))->assertJsonMissingPath('messages');
            $this->getJson(route('support.news', $talk))->assertNotFound();
            $this->getJson(route('saas.support.news', $talk))->assertForbidden();
        }
    }

    public function test_a_closed_chat_opens_again_the_same_day_and_a_new_one_begins_later(): void
    {
        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->postJson(route('support.chat.send'), ['body' => 'Hello']);
        $talk = SupportRequest::sole();
        $this->post(route('support.close', $talk));
        $this->getJson(route('support.chat'))->assertJsonPath('isClosed', true);
        $this->postJson(route('support.chat.send'), ['body' => 'One thing more'])->assertJsonPath('id', $talk->id)->assertJsonPath('isClosed', false);

        $this->post(route('support.close', $talk));
        $this->travel(13)->hours();
        $this->postJson(route('support.chat.send'), ['body' => 'Good morning']);
        $this->assertSame(2, SupportRequest::count());
    }

    public function test_words_written_in_a_visit_are_refused_and_not_lost_in_silence(): void
    {
        $this->goIn();
        $this->get(route('support.index'))->assertOk()->assertSee('Open the chats');
        $this->postJson(route('support.chat.send'), ['body' => 'Hello'])->assertUnprocessable();
        $this->assertSame(0, SupportRequest::count());
    }

    public function test_more_branches_open_when_given_or_when_the_invoice_is_paid(): void
    {
        app(SubscriptionService::class)->startTrial($this->institution);
        $start = $this->institution->fresh()->limit('branches_limit');
        $director = $this->createStaff($this->institution, 'Director');
        $ask = fn () => $this->actingAs($director)->post(route('support.store'), ['kind' => 'branches', 'branches' => 2, 'body' => 'Mbeya and Songea']);

        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->post(route('support.store'), ['kind' => 'branches', 'branches' => 2, 'body' => 'x'])->assertForbidden();
        $ask()->assertSessionHasNoErrors();
        $ask()->assertSessionHasErrors('general');
        $this->get(route('admin.branches'))->assertOk()->assertSee('You asked for 2 more');
        $first = SupportRequest::sole();

        $this->actingAs($this->owner)->post(route('saas.support.give', $first), ['branches' => 2])->assertSessionHasNoErrors();
        $this->assertSame([$start + 2, 'Closed'], [$this->institution->fresh()->limit('branches_limit'), $first->fresh()->status]);
        $this->post(route('saas.support.give', $first), ['branches' => 2])->assertSessionHasErrors('general');

        $ask()->assertSessionHasNoErrors();
        $second = SupportRequest::latest('id')->first();
        $this->actingAs($this->owner)->post(route('saas.support.give', $second), ['branches' => 3, 'price' => 90000])->assertSessionHasNoErrors();
        $this->assertSame($start + 2, $this->institution->fresh()->limit('branches_limit'));
        $this->post(route('billing.invoice.paid', BillingInvoice::sole()))->assertSessionHasNoErrors();
        $this->assertSame([$start + 5, 'Closed'], [$this->institution->fresh()->limit('branches_limit'), $second->fresh()->status]);
    }
}

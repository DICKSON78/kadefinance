<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\User;
use App\Notifications\Alert;
use App\Services\Alerts;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class AlertTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    /** @return array<string, User> One person per role. */
    private function createTeam(Institution $institution): array
    {
        return collect(['Director', 'Loan Officer', 'Cashier', 'Accountant'])
            ->mapWithKeys(fn (string $role) => [$role => $this->createStaff($institution, $role)])->all();
    }

    /** @param  array<string, User>  $team */
    private function assertTold(array $team, string $title, array $roles): void
    {
        $told = array_keys(array_filter($team, fn (User $user) => $user->notifications()->get()->contains(fn ($alert) => $alert->data['title'] === $title)));

        $this->assertEqualsCanonicalizing($roles, $told, $title);
    }

    public function test_each_step_of_a_loan_tells_who_acts_next(): void
    {
        $institution = $this->createInstitution();
        $team = $this->createTeam($institution);
        $approver = $this->createStaff($institution, 'Loan Officer');
        $other = $this->createTeam($this->createInstitution('OTH'));
        $product = $this->createLoanProduct($institution);

        $this->actingAs($team['Loan Officer'])->post(route('loans.store'), [
            'client_id' => $this->createClient($institution)->id, 'product_id' => $product->id, 'applied_amount' => 300000, 'tenor' => 3, 'payout_method' => 'Cash',
        ])->assertSessionHasNoErrors();
        $loan = $product->loans()->sole();
        $this->assertTold($team, 'New loan application', ['Director']);
        $this->assertSame(1, $approver->notifications()->count());

        $this->actingAs($approver)->post(route('loans.approve', $loan))->assertSessionHasNoErrors();
        $this->assertTold($team, 'Loan approved', ['Director', 'Cashier', 'Loan Officer']);

        $this->actingAs($team['Cashier'])->post(route('loans.disburse', $loan), ['disbursement_date' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertTold($team, 'Loan paid out', ['Loan Officer']);

        foreach ($other as $user) {
            $this->assertSame(0, $user->notifications()->count());
        }
    }

    public function test_rejection_reaches_the_person_who_prepared_the_loan(): void
    {
        $institution = $this->createInstitution();
        $team = $this->createTeam($institution);
        $loan = $this->createLoan($institution, ['created_by' => $team['Loan Officer']->id]);

        $this->actingAs($team['Director'])->post(route('loans.reject', $loan), ['notes' => 'Too much debt'])->assertSessionHasNoErrors();

        $this->assertTold($team, 'Loan rejected', ['Loan Officer']);
    }

    public function test_loan_that_falls_late_is_reported_once(): void
    {
        $institution = $this->createInstitution();
        $team = $this->createTeam($institution);
        $this->createDisbursedLoan($institution)->schedules()->first()->update(['due_date' => today()->subDay()]);

        $this->artisan('portfolio:maintenance')->assertSuccessful();
        $this->artisan('portfolio:maintenance')->assertSuccessful();

        $this->assertTold($team, 'Installments missed', ['Director', 'Loan Officer']);
        $this->assertSame(1, $team['Director']->notifications()->count());
    }

    public function test_new_institution_reaches_only_the_platform_owner(): void
    {
        $owner = $this->createStaff(null, 'Super');
        $team = $this->createTeam($this->createInstitution());

        app(Alerts::class)->institutionJoined('Newcomer');

        $this->assertSame('Newcomer has registered.', $owner->notifications()->sole()->data['body']);
        $this->assertTold($team, 'New institution', []);
    }

    public function test_feed_shows_own_alerts_and_opening_one_marks_it_read(): void
    {
        $institution = $this->createInstitution();
        [$director, $cashier] = [$this->createStaff($institution, 'Director'), $this->createStaff($institution, 'Cashier')];
        $director->notify(new Alert('Mine', 'Body', '/dashboard'));
        $cashier->notify(new Alert('Theirs', 'Body', '/dashboard'));
        $this->actingAs($director);

        $this->getJson(route('alerts.feed'))->assertOk()->assertJsonPath('unread', 1)->assertJsonCount(1, 'alerts')->assertJsonPath('alerts.0.title', 'Mine');
        $this->get(route('alerts.open', $cashier->notifications()->sole()->id))->assertNotFound();
        $this->get(route('alerts.open', $director->notifications()->sole()->id))->assertRedirect('/dashboard');

        $this->getJson(route('alerts.feed'))->assertJsonPath('unread', 0);
        $this->assertSame(1, $cashier->unreadNotifications()->count());
    }

    public function test_mark_all_read_and_the_full_list(): void
    {
        $user = $this->createStaff($this->createInstitution(), 'Cashier');
        $user->notify(new Alert('One', 'Body', '/dashboard'));
        $this->actingAs($user)->get(route('alerts.index'))->assertOk()->assertSee('Mark all as read');

        $this->postJson(route('alerts.read'))->assertOk();

        $this->assertSame(0, $user->unreadNotifications()->count());
    }

    public function test_bell_counts_work_that_waits_even_after_it_was_read(): void
    {
        $institution = $this->createInstitution();
        $officer = $this->createStaff($institution, 'Loan Officer');
        $director = $this->createStaff($institution, 'Director');
        $loan = $this->createLoan($institution, ['created_by' => $officer->id]);
        $this->createLoan($this->createInstitution('OTH'));

        // Nobody was told about this one, yet it waits.
        $this->actingAs($director)->getJson(route('alerts.feed'))
            ->assertJsonPath('badge', 1)->assertJsonPath('waiting.0.title', '1 application')->assertJsonPath('unread', 0);
        $this->actingAs($officer)->getJson(route('alerts.feed'))->assertJsonPath('badge', 0);

        // An unread alert about the same loan is not counted twice.
        app(Alerts::class)->applicationSubmitted($loan);
        $this->travel(1)->second();
        $director->notify(new Alert('Other', 'Body', '/dashboard'));
        $this->actingAs($director)->getJson(route('alerts.feed'))->assertJsonPath('badge', 2);
        $this->postJson(route('alerts.read'))->assertOk();
        $this->getJson(route('alerts.feed'))->assertJsonPath('badge', 1);
        $this->get(route('alerts.index'))->assertSee('1 application')->assertDontSee('Nothing yet. New');

        $loan->update(['status' => 'Approved']);
        $this->getJson(route('alerts.feed'))->assertJsonPath('waiting.0.title', '1 approved loan');
    }
}

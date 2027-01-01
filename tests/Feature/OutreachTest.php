<?php

namespace Tests\Feature;

use App\Mail\PlainMessage;
use App\Models\Campaign;
use App\Models\Client;
use App\Models\ExtraForm;
use App\Models\ExtraRow;
use App\Models\Institution;
use App\Models\Mailing;
use App\Models\OutgoingMessage;
use App\Models\SavedReport;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\SavingsTransaction;
use App\Models\Survey;
use App\Models\SurveyReply;
use App\Models\User;
use App\Services\Campaigns;
use App\Services\ClientStatement;
use App\Services\Mailings;
use App\Services\OwnReports;
use App\Support\ReportSources;
use App\Support\Tenant;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class OutreachTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
    }

    /** @param  array<string, mixed>  $values */
    private function campaign(array $values = []): Campaign
    {
        return Campaign::create($values + ['institution_id' => $this->institution->id, 'name' => 'News', 'kind' => 'Service', 'channel' => 'email', 'subject' => 'News', 'message' => 'Dear {name}', 'audience' => 'all', 'repeats' => 'once', 'status' => 'Active', 'next_at' => now()->subMinute()]);
    }

    private function member(string $email, array $values = []): Client
    {
        $client = $this->createClient($this->institution);
        $client->update(['email' => $email] + $values);

        return $client;
    }

    public function test_a_campaign_reaches_its_audience_once_and_skips_those_who_do_not_want_it(): void
    {
        $asha = $this->member('asha@example.test', ['first_name' => 'Asha']);
        $this->member('no@example.test', ['no_campaigns' => true]);
        $this->member('gone@example.test', ['is_active' => false]);
        $other = $this->createInstitution('OTH');
        $this->createClient($other)->update(['email' => 'other@example.test']);
        $campaign = $this->campaign();

        $this->assertSame(1, app(Campaigns::class)->send());
        $this->assertSame(0, app(Campaigns::class)->send());

        $message = OutgoingMessage::withoutGlobalScopes()->sole();
        $this->assertSame([$asha->id, 'Dear Asha', 'Sent'], [$message->client_id, $message->text, $message->status]);
        $this->assertSame('Done', $campaign->fresh()->status);
        Mail::assertSent(PlainMessage::class, 1);
    }

    public function test_the_audience_follows_the_loans(): void
    {
        $product = $this->createLoanProduct($this->institution);
        $late = $this->createDisbursedLoan($this->institution, ['client_id' => $this->member('late@example.test')->id, 'product_id' => $product->id]);
        $late->schedules()->orderBy('installment_no')->first()->update(['due_date' => today()->subDays(10)]);
        $this->member('never@example.test');
        $reach = fn (string $audience, array $filters = []) => app(Campaigns::class)->count($this->campaign(['audience' => $audience, 'filters' => $filters]));

        // The helper adds one more client who has no loan.
        $this->assertSame(3, $reach('all'));
        $this->assertSame(1, $reach('borrowers'));
        $this->assertSame(2, $reach('never'));
        $this->assertSame(1, $reach('late', ['days' => 10]));
        $this->assertSame(0, $reach('late', ['days' => 11]));
        $this->assertSame(0, $reach('borrowers', ['loan_product_id' => $this->createLoanProduct($this->institution, ['code' => 'OTHER'])->id]));
    }

    public function test_a_campaign_that_repeats_moves_to_its_next_day(): void
    {
        $this->travelTo(Carbon::parse('2027-01-31 10:00'));
        $campaign = $this->campaign(['repeats' => 'monthly', 'next_at' => '2027-01-31 09:00:00']);

        app(Campaigns::class)->send();

        $this->assertSame(['Active', '2027-02-28 09:00'], [$campaign->fresh()->status, $campaign->fresh()->next_at->format('Y-m-d H:i')]);
    }

    public function test_a_new_client_sets_off_the_campaign_of_that_event(): void
    {
        $campaign = $this->campaign(['event' => 'client.created', 'next_at' => null, 'message' => 'Welcome {name}']);
        $client = $this->member('new@example.test', ['first_name' => 'Neema']);

        app(Campaigns::class)->happened('client.created', $client);
        app(Campaigns::class)->happened('loan.approved', $client);

        $this->assertSame(['Welcome Neema'], $campaign->messages()->pluck('text')->all());
    }

    public function test_a_campaign_is_written_started_and_stopped_by_the_director_only(): void
    {
        $data = ['name' => 'Holiday', 'kind' => 'Service', 'channel' => 'sms', 'message' => 'Dear {name}, we are closed.', 'when' => 'time', 'audience' => 'all', 'repeats' => 'once'];
        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))->post(route('campaigns.store'), $data)->assertForbidden();
        $this->actingAs($this->director)->post(route('campaigns.store'), ['message' => 'Dear {nobody}'] + $data)->assertSessionHasErrors('message');
        $this->post(route('campaigns.store'), $data)->assertSessionHasNoErrors();
        $campaign = Campaign::sole();
        $this->assertSame('Draft', $campaign->status);

        $this->post(route('campaigns.start', $campaign));
        $this->assertSame('Active', $campaign->fresh()->status);
        $this->post(route('campaigns.pause', $campaign));
        $this->assertSame('Paused', $campaign->fresh()->status);
        $this->put(route('campaigns.update', $campaign), $data)->assertSessionHasNoErrors();
        $this->assertSame('Draft', $campaign->fresh()->status);
        $this->getJson(route('campaigns.reach', ['audience' => 'all']))->assertOk()->assertExactJson(['clients' => 0, 'silent' => 0]);
    }

    public function test_a_report_and_statements_leave_on_their_day_with_the_file_attached(): void
    {
        $client = $this->member('client@example.test');
        $this->createDisbursedLoan($this->institution, ['client_id' => $client->id, 'product_id' => $this->createLoanProduct($this->institution)->id]);
        $report = $this->report();
        $common = ['institution_id' => $this->institution->id, 'subject' => 'Report', 'message' => 'Attached.', 'repeats' => 'monthly', 'next_on' => today(), 'is_active' => true];
        $toStaff = Mailing::create($common + ['name' => 'Board', 'kind' => 'report', 'saved_report_id' => $report->id, 'emails' => ['board@example.test']]);
        Mailing::create($common + ['name' => 'Statements', 'kind' => 'statements']);

        $this->assertSame(2, app(Mailings::class)->sendDue());
        $this->assertSame(0, app(Mailings::class)->sendDue());

        Mail::assertSent(PlainMessage::class, fn (PlainMessage $mail) => $mail->hasTo('board@example.test') && count($mail->attachments()) === 1);
        Mail::assertSent(PlainMessage::class, fn (PlainMessage $mail) => $mail->hasTo('client@example.test') && count($mail->attachments()) === 1);
        $this->assertTrue($toStaff->fresh()->next_on->isSameDay(today()->addMonthNoOverflow()));
        $this->assertNull($toStaff->fresh()->last_problem);
    }

    /** @param  array<string, mixed>  $values */
    private function report(array $values = []): SavedReport
    {
        return SavedReport::create($values + ['institution_id' => $this->institution->id, 'name' => 'Loans', 'source' => 'loans', 'columns' => ['loan_no', 'client_name', 'paid_out', 'owed'], 'filters' => [], 'group_by' => [], 'for_all' => true, 'created_by' => $this->director->id]);
    }

    public function test_an_own_report_filters_adds_up_and_keeps_to_its_institution(): void
    {
        $product = $this->createLoanProduct($this->institution);
        $first = $this->createDisbursedLoan($this->institution, ['client_id' => $this->createClient($this->institution)->id, 'product_id' => $product->id]);
        $second = $this->createDisbursedLoan($this->institution, ['client_id' => $this->createClient($this->institution)->id, 'product_id' => $product->id]);
        $second->client->update(['gender' => 'Male']);
        $first->client->update(['gender' => 'Female']);
        $other = $this->createInstitution('OTH');
        $this->createDisbursedLoan($other);
        Tenant::clear();
        $this->actingAs($this->director)->get(route('reports.own'))->assertOk();

        $all = app(OwnReports::class)->run($this->report());
        $this->assertEqualsCanonicalizing([$first->loan_no, $second->loan_no], array_column($all['rows'], 0));
        $this->assertEquals($first->schedules()->sum('balance') + $second->schedules()->sum('balance'), $all['totals'][3]);

        $women = $this->report(['filters' => [['column' => 'gender', 'test' => 'is', 'value' => 'Female', 'ask' => true]]]);
        $this->assertSame([$first->loan_no], array_column(app(OwnReports::class)->run($women)['rows'], 0));
        $this->assertSame([$second->loan_no], array_column(app(OwnReports::class)->run($women, ['Male'])['rows'], 0));

        $grouped = app(OwnReports::class)->run($this->report(['group_by' => ['product'], 'columns' => ['client_name', 'paid_out']]));
        $this->assertSame(['Loan product', 'How many', 'Paid out'], array_column($grouped['columns'], 'label'));
        $this->assertEquals([[$product->name, 2, $first->disbursed_amount + $second->disbursed_amount]], $grouped['rows']);
    }

    public function test_every_source_runs_with_all_its_columns(): void
    {
        $this->actingAs($this->director)->get(route('reports.own'))->assertOk();
        foreach (ReportSources::all() as $key => $source) {
            $this->assertNull(app(OwnReports::class)->problem($this->report(['source' => $key, 'columns' => array_keys($source['columns'])])), $key);
        }
    }

    public function test_a_report_is_built_read_and_downloaded_by_those_who_may(): void
    {
        $officer = $this->createStaff($this->institution, 'Loan Officer');
        $this->actingAs($officer)->post(route('reports.own.store'), [])->assertForbidden();
        $data = ['name' => 'My loans', 'source' => 'loans', 'columns' => ['loan_no', 'owed'], 'for_all' => 1, 'filters' => [['column' => 'owed', 'test' => 'over', 'value' => '1', 'ask' => 1]]];
        $this->actingAs($this->director)->post(route('reports.own.store'), ['columns' => ['password']] + $data)->assertSessionHasErrors('columns');
        $this->post(route('reports.own.store'), ['filters' => [['column' => 'owed', 'test' => 'has', 'value' => '1']]] + $data)->assertSessionHasErrors('columns');
        $this->post(route('reports.own.store'), $data)->assertSessionHasNoErrors();
        $report = SavedReport::sole();

        $this->get(route('reports.own.show', $report))->assertOk()->assertSee('My loans');
        $this->assertStringContainsString('Loan number', $this->get(route('reports.own.show', ['report' => $report, 'export' => 'csv']))->streamedContent());
        $this->actingAs($officer)->get(route('reports.own.show', $report))->assertOk();

        $books = $this->report(['source' => 'books', 'columns' => ['account', 'debit']]);
        $this->get(route('reports.own.show', $books))->assertForbidden();
        $secret = $this->report(['for_all' => false]);
        $this->get(route('reports.own.show', $secret))->assertNotFound();
    }

    public function test_a_statement_carries_the_balance_from_before_and_every_movement(): void
    {
        $client = $this->member('client@example.test');
        $loan = $this->createDisbursedLoan($this->institution, ['client_id' => $client->id, 'product_id' => $this->createLoanProduct($this->institution)->id]);
        $product = SavingsProduct::create(['institution_id' => $this->institution->id, 'code' => 'SAV', 'name' => 'Savings', 'interest_rate' => 0, 'interest_method' => 'Daily_Balance', 'is_active' => true]);
        $account = SavingsAccount::create(['institution_id' => $this->institution->id, 'client_id' => $client->id, 'product_id' => $product->id, 'account_no' => 'S-1', 'balance' => 700, 'status' => 'Active']);
        foreach ([['Deposit', 1000, 1000, 40], ['Withdrawal', 300, 700, 2]] as $i => [$type, $amount, $after, $days]) {
            $movement = SavingsTransaction::create(['institution_id' => $this->institution->id, 'savings_account_id' => $account->id, 'transaction_no' => 'T'.$i, 'type' => $type, 'amount' => $amount, 'balance_before' => $type === 'Deposit' ? 0 : 1000, 'balance_after' => $after, 'user_id' => $this->director->id]);
            SavingsTransaction::withoutGlobalScopes()->whereKey($movement->id)->toBase()->update(['created_at' => now()->subDays($days), 'institution_id' => $this->institution->id]);
        }

        $page = $this->actingAs($this->director)->get(route('clients.statement', ['client' => $client, 'from' => today()->subDays(10)->toDateString(), 'to' => today()->toDateString()]));
        $page->assertOk()->assertSee('S-1')->assertSee($loan->loan_no)->assertSee('1,000')->assertSee('700');
        $this->assertStringStartsWith('%PDF', app(ClientStatement::class)->pdf($client, CarbonImmutable::today()->subDays(10), CarbonImmutable::today()));

        $this->post(route('clients.statement.email', $client))->assertSessionHasNoErrors();
        Mail::assertSent(PlainMessage::class, fn (PlainMessage $mail) => $mail->hasTo('client@example.test'));
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));
        Tenant::clear();
        $this->get(route('clients.statement', $client))->assertNotFound();
    }

    /** @return array<string, mixed> */
    private function surveyData(): array
    {
        $question = fn (string $text) => ['part' => 'House', 'text' => $text, 'answers' => [['text' => 'Yes', 'points' => 0], ['text' => 'No', 'points' => 10]]];

        return ['name' => 'Poverty', 'questions' => [$question('Is the floor earth?'), $question('Do you cook with wood?')], 'bands' => [['name' => 'Less likely', 'from' => 11, 'to' => 20, 'likelihood' => 12.5], ['name' => 'Likely poor', 'from' => 0, 'to' => 10, 'likelihood' => 80]]];
    }

    public function test_a_survey_scores_the_answers_and_keeps_old_questions(): void
    {
        $data = $this->surveyData();
        $overlap = $data;
        $overlap['bands'][0]['from'] = 5;
        $this->actingAs($this->director)->post(route('surveys.store'), $overlap)->assertSessionHasErrors('bands');
        $this->post(route('surveys.store'), $data)->assertSessionHasNoErrors();
        $survey = Survey::sole();
        $client = $this->createClient($this->institution);

        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'));
        $this->get(route('surveys.ask', [$survey, $client]))->assertOk()->assertSee('Is the floor earth?');
        $this->post(route('surveys.answer', [$survey, $client]), ['taken_on' => today()->toDateString(), 'answers' => [1]])->assertSessionHasErrors('answers.1');
        $this->post(route('surveys.answer', [$survey, $client]), ['taken_on' => today()->toDateString(), 'answers' => [1, 0]])->assertSessionHasNoErrors();
        $reply = SurveyReply::sole();
        $this->assertSame([10, 'Likely poor', 80.0], [$reply->score, $reply->band, $reply->likelihood]);
        $this->get(route('surveys.index'))->assertForbidden();

        $this->actingAs($this->director)->get(route('surveys.show', $survey))->assertOk()->assertSee('Likely poor');
        $this->assertStringContainsString('Do you cook with wood?', $this->get(route('surveys.show', ['survey' => $survey, 'export' => 'csv']))->streamedContent());
        $data['questions'][0]['text'] = 'Is the roof grass?';
        $this->put(route('surveys.update', $survey), $data + ['is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(2, Survey::count());
        $this->assertFalse($survey->fresh()->is_active);
        $this->assertSame('Is the floor earth?', $survey->fresh()->questions[0]['text']);
    }

    public function test_an_own_form_is_filled_in_shown_and_reported(): void
    {
        $this->actingAs($this->director)->post(route('fields.store'), ['name' => 'House visit', 'kind' => 'client', 'fields' => [['label' => 'Rooms', 'type' => 'number', 'is_required' => 1], ['label' => 'Roof', 'type' => 'choice', 'choices' => 'Iron, Grass']]])->assertSessionHasNoErrors();
        $form = ExtraForm::sole();
        [$rooms, $roof] = $form->fields->map->key()->all();
        $client = $this->createClient($this->institution);

        $this->post(route('fields.fill', [$form, $client->id]), ['data' => [$roof => 'Iron']])->assertSessionHasErrors("data.{$rooms}");
        $this->post(route('fields.fill', [$form, $client->id]), ['data' => [$rooms => 3, $roof => 'Mud']])->assertSessionHasErrors("data.{$roof}");
        $this->post(route('fields.fill', [$form, $client->id]), ['data' => [$rooms => 3, $roof => 'Iron']])->assertSessionHasNoErrors();
        $this->post(route('fields.fill', [$form, $client->id]), ['data' => [$rooms => 4, $roof => 'Iron']])->assertSessionHasNoErrors();
        $this->assertSame(1, ExtraRow::count());
        $this->get(route('clients.show', $client))->assertOk()->assertSee('House visit')->assertSee('Iron');

        $column = 'x'.$form->fields[0]->id;
        $result = app(OwnReports::class)->run($this->report(['source' => 'clients', 'columns' => ['client_no', $column], 'filters' => [['column' => $column, 'test' => 'over', 'value' => 4]]]));
        $this->assertEquals([[$client->client_no, 4]], $result['rows']);

        $this->delete(route('fields.destroy', $form))->assertSessionHasErrors('general');
        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->post(route('fields.fill', [$form, $client->id]), ['data' => [$rooms => 9]])->assertForbidden();
        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'))->post(route('fields.fill', [$form->id, $client->id]), ['data' => [$rooms => 9]])->assertNotFound();
    }

    public function test_a_loan_waits_for_the_form_it_needs(): void
    {
        $form = ExtraForm::create(['institution_id' => $this->institution->id, 'name' => 'Business check', 'kind' => 'loan', 'needed_at' => 'loan.approve', 'is_active' => true]);
        $form->fields()->create(['label' => 'Stock seen', 'type' => 'yes']);
        $loan = $this->createLoan($this->institution);
        $approve = fn () => $this->actingAs($this->director)->from(route('loans.show', $loan))->post(route('loans.approve', $loan), ['approved_amount' => $loan->applied_amount]);

        $approve()->assertSessionHasErrors('general');
        $this->assertSame('Pending', $loan->fresh()->status);
        $this->post(route('fields.fill', [$form, $loan->id]), ['data' => []])->assertSessionHasNoErrors();
        $approve();
        $this->assertNotSame('Pending', $loan->fresh()->status);
    }

    public function test_the_client_form_asks_what_the_institution_chose(): void
    {
        $this->actingAs($this->director)->post(route('fields.client'), ['fields' => ['occupation' => 'required', 'vote_code' => 'hidden', 'email' => 'optional']])->assertSessionHasNoErrors();
        $this->get(route('clients.create'))->assertOk()->assertDontSee('name="vote_code"', false)->assertSee('name="occupation"', false);
        $this->post(route('clients.store'), ['first_name' => 'Asha', 'last_name' => 'Juma', 'gender' => 'Female', 'phone' => '0712000111'])->assertSessionHasErrors('occupation')->assertSessionDoesntHaveErrors(['email', 'vote_code']);
    }

    public function test_every_new_page_opens(): void
    {
        $client = $this->createClient($this->institution);
        $campaign = $this->campaign(['status' => 'Draft']);
        $report = $this->report(['group_by' => ['branch']]);
        Mailing::create(['institution_id' => $this->institution->id, 'name' => 'Board', 'kind' => 'report', 'saved_report_id' => $report->id, 'emails' => ['a@example.test'], 'subject' => 'x', 'message' => 'x', 'repeats' => 'weekly', 'next_on' => today()->addDay(), 'is_active' => true]);
        $survey = Survey::create($this->surveyData() + ['institution_id' => $this->institution->id, 'is_active' => true]);
        $this->actingAs($this->director);
        foreach ([route('campaigns.index'), route('campaigns.create'), route('campaigns.show', $campaign), route('campaigns.edit', $campaign), route('campaigns.mailings'), route('surveys.index'), route('surveys.create'), route('surveys.show', $survey), route('surveys.edit', $survey),
            route('reports.own'), route('reports.own.create'), route('reports.own.edit', $report), route('reports.own.show', $report), route('fields.index'), route('clients.show', $client), route('clients.statement', $client)] as $url) {
            $this->get($url)->assertOk();
        }
        $this->post(route('clients.messages', $client), ['no_campaigns' => 1]);
        $this->assertTrue($client->fresh()->no_campaigns);
    }
}

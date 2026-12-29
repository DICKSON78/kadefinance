<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Complaint;
use App\Models\CrmContact;
use App\Models\CrmTask;
use App\Models\Institution;
use App\Models\Lead;
use App\Models\LeadStage;
use App\Models\NotificationLog;
use App\Models\OfficerTarget;
use App\Models\User;
use App\Services\Alerts;
use App\Services\ClientTimeline;
use App\Services\Crm;
use App\Services\RepaymentService;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class CrmTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->officer = $this->createStaff($this->institution, 'Loan Officer');
        $this->actingAs($this->officer);
    }

    /** @param  array<string, mixed>  $values */
    private function lead(array $values = []): Lead
    {
        return Lead::create($values + ['institution_id' => $this->institution->id, 'first_name' => 'Asha', 'last_name' => 'Musa', 'phone' => '0713000111', 'source' => 'Call', 'status' => 'New', 'amount' => 400000, 'assigned_to' => $this->officer->id]);
    }

    /** @param  array<string, mixed>  $values */
    private function task(array $values = []): CrmTask
    {
        $this->post(route('crm.tasks.store'), $values + ['title' => 'Call', 'kind' => 'Call', 'due_on' => today()->toDateString()])->assertSessionHasNoErrors();

        return CrmTask::latest('id')->first();
    }

    public function test_a_finished_task_joins_the_story_and_sets_the_next_step(): void
    {
        $client = $this->createClient($this->institution);
        $task = $this->task(['client_id' => $client->id, 'title' => 'Ask about papers']);
        $this->assertTrue(collect(app(Alerts::class)->waitingFor($this->officer))->contains('url', route('crm.tasks', absolute: false)));
        $this->get(route('crm.tasks'))->assertOk()->assertSee('Ask about papers');

        $this->post(route('crm.tasks.done', $task), ['result' => 'Brings them Friday', 'next_on' => '2027-03-12'])->assertSessionHasNoErrors();
        $this->post(route('crm.tasks.done', $task), ['result' => 'Again'])->assertSessionHasErrors('general');

        $this->assertSame('Ask about papers: Brings them Friday', CrmContact::sole()->note);
        $this->assertSame('2027-03-12', CrmTask::open()->sole()->due_on->toDateString());
        $this->get(route('crm.timeline', $client))->assertOk()->assertSee('Brings them Friday');
        $this->get(route('crm.tasks', ['show' => 'calendar']))->assertOk()->assertSee('Ask about papers');
        $this->get(route('crm.tasks', ['show' => 'done']))->assertOk()->assertSee('Done 10 Mar 2027');
    }

    public function test_officers_see_their_own_tasks_and_a_director_sees_all(): void
    {
        $other = $this->createStaff($this->institution, 'Loan Officer');
        $this->actingAs($other);
        $task = $this->task(['title' => 'Secret visit']);

        $this->actingAs($this->officer)->get(route('crm.tasks'))->assertOk()->assertDontSee('Secret visit');
        $this->post(route('crm.tasks.done', $task), ['result' => 'x'])->assertForbidden();
        $this->delete(route('crm.tasks.destroy', $task))->assertForbidden();
        $this->actingAs($this->director)->get(route('crm.tasks'))->assertSee('Secret visit');
        $this->get(route('crm.tasks', ['officer' => $this->officer->id]))->assertDontSee('Secret visit');
    }

    public function test_the_story_brings_together_what_is_written_elsewhere_and_ends_at_other_clients(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $other = $this->createDisbursedLoan($this->institution, ['product_id' => $loan->product_id]);
        app(RepaymentService::class)->record($loan, 130000, today(), 'Bank', null, $this->director->id);
        app(RepaymentService::class)->record($other, 77000, today(), 'Bank', null, $this->director->id);
        NotificationLog::create(['institution_id' => $this->institution->id, 'channel' => 'sms', 'recipient' => '0712', 'subject' => 'SMS', 'content' => 'Pay tomorrow', 'status' => 'Sent', 'related_type' => $loan::class, 'related_id' => $loan->id, 'sent_at' => now()]);
        Complaint::create(['institution_id' => $this->institution->id, 'client_id' => $loan->client_id, 'complainant_name' => 'Bob', 'category' => 'Service', 'description' => 'Slow queue', 'status' => 'Open', 'received_at' => today()]);

        $page = $this->get(route('crm.timeline', $loan->client))->assertOk();
        $page->assertSee('Paid TZS 130,000')->assertSee('Pay tomorrow')->assertSee('Slow queue')->assertSee($loan->loan_no)->assertDontSee('77,000');
        $only = app(ClientTimeline::class)->of($loan->client, $this->officer, 'payment');
        $this->assertSame(['payment'], $only['rows']->pluck('kind')->unique()->values()->all());
        $this->assertNull($only['next']);
    }

    public function test_a_long_story_comes_in_pages_without_losing_or_repeating(): void
    {
        $client = $this->createClient($this->institution);
        foreach (range(1, 95) as $number) {
            CrmContact::create(['institution_id' => $this->institution->id, 'client_id' => $client->id, 'kind' => 'Call', 'note' => "Talk {$number}", 'happened_at' => now()->subMinutes($number)]);
        }
        $story = app(ClientTimeline::class);
        $seen = [];
        $before = null;
        do {
            $page = $story->of($client, $this->officer, 'talk', $before);
            array_push($seen, ...$page['rows']->pluck('text'));
            $before = $page['next'] ? Carbon::parse($page['next']) : null;
        } while ($before);

        $this->assertCount(95, $seen);
        $this->assertCount(95, array_unique($seen));
    }

    public function test_a_lead_moves_along_the_board(): void
    {
        $lead = $this->lead();
        $stages = LeadStage::of($this->institution->id);
        $this->get(route('crm.board'))->assertOk()->assertSee('Asha Musa')->assertSee('Papers ready');

        $this->postJson(route('crm.move', $lead), ['stage' => $stages[2]->id])->assertOk();
        $this->assertSame([$stages[2]->id, 'Talking'], [$lead->fresh()->lead_stage_id, $lead->fresh()->status]);
        $board = app(Crm::class)->board($this->institution->id);
        $this->assertSame([400000.0, 200000.0], [$board['stages'][2]['amount'], $board['stages'][2]['expected']]);

        $lead->update(['status' => 'Lost']);
        $this->postJson(route('crm.move', $lead), ['stage' => $stages[1]->id])->assertStatus(422);
        $this->post(route('crm.stages'))->assertForbidden();
    }

    public function test_the_first_talk_takes_a_lead_out_of_the_first_stage(): void
    {
        $lead = $this->lead();
        $this->post(route('leads.note', $lead), ['note' => 'Called'])->assertSessionHasNoErrors();
        $stages = LeadStage::of($this->institution->id);
        $this->assertSame($stages[1]->id, $lead->fresh()->lead_stage_id);
        $lead->update(['lead_stage_id' => $stages[3]->id]);
        $this->post(route('leads.note', $lead), ['note' => 'Called again']);
        $this->assertSame($stages[3]->id, $lead->fresh()->lead_stage_id);
        $this->get(route('leads.show', $lead))->assertOk()->assertSee('Papers ready');
    }

    public function test_leads_of_a_removed_stage_go_back_to_the_first(): void
    {
        $stages = LeadStage::of($this->institution->id);
        $lead = $this->lead(['lead_stage_id' => $stages[3]->id]);
        $row = fn (LeadStage $stage, string $name) => ['id' => $stage->id, 'name' => $name, 'chance' => 40];

        $this->actingAs($this->director)->post(route('crm.stages'), ['stages' => [$row($stages[1], 'Second'), $row($stages[0], 'First'), ['name' => 'Extra', 'chance' => 90]]])->assertSessionHasNoErrors();

        $this->assertSame(['Second', 'First', 'Extra'], LeadStage::of($this->institution->id)->pluck('name')->all());
        $this->assertSame($stages[1]->id, $lead->fresh()->lead_stage_id);
    }

    public function test_targets_are_measured_from_the_work_itself(): void
    {
        $this->post(route('clients.store'), ['first_name' => 'A', 'last_name' => 'B', 'gender' => 'Male', 'phone' => '0766000000'])->assertSessionHasNoErrors();
        $this->assertSame($this->officer->id, Client::sole()->registered_by);
        $loan = $this->createDisbursedLoan($this->institution, ['loan_officer_id' => $this->officer->id, 'disbursement_date' => '2027-03-02']);
        app(RepaymentService::class)->record($loan, 50000, today(), 'Bank', null, $this->director->id);
        $this->post(route('crm.targets.save'), ['month' => '2027-03', 'targets' => []])->assertForbidden();

        $this->actingAs($this->director)->post(route('crm.targets.save'), ['month' => '2027-03', 'targets' => [$this->officer->id => ['clients' => 2, 'loans' => 1, 'lent' => 600000, 'collected' => '']]])->assertSessionHasNoErrors();
        $row = app(Crm::class)->targets($this->institution->id, CarbonImmutable::parse('2027-03-15'), $this->officer->id)->sole();
        $this->assertSame(['clients' => 1, 'loans' => 1, 'lent' => 300000.0, 'collected' => 50000.0], $row['reached']);
        // Half, all and half.
        $this->assertSame(67.0, $row['part']);
        $this->get(route('crm.targets', ['month' => '2027-03']))->assertOk()->assertSee('67%');

        $this->post(route('crm.targets.save'), ['month' => '2027-03', 'targets' => [$this->officer->id => ['clients' => '']]]);
        $this->assertSame(0, OfficerTarget::count());
    }

    public function test_good_clients_who_stayed_away_are_named_until_somebody_calls(): void
    {
        $loan = $this->createDisbursedLoan($this->institution, ['status' => 'Paid', 'closed_date' => '2027-01-15']);
        $busy = $this->createDisbursedLoan($this->institution, ['product_id' => $loan->product_id, 'status' => 'Paid', 'closed_date' => '2027-01-15']);
        $this->createLoan($this->institution, ['product_id' => $loan->product_id, 'client_id' => $busy->client_id]);

        $this->assertSame([$loan->client_id], app(Crm::class)->toWinBack()->pluck('client_id')->all());
        $this->get(route('crm.index'))->assertOk()->assertSee('Clients to win back');
        $this->task(['client_id' => $loan->client_id]);
        $this->assertSame([], app(Crm::class)->toWinBack()->all());
    }

    public function test_roles_and_other_institutions_are_kept_out(): void
    {
        $client = $this->createClient($this->institution);
        $lead = $this->lead();
        $task = $this->task();
        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->get(route('crm.index'))->assertForbidden();

        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));
        $this->get(route('crm.timeline', $client))->assertNotFound();
        $this->post(route('crm.tasks.done', $task), ['result' => 'x'])->assertNotFound();
        $this->post(route('crm.move', $lead), ['stage' => 1])->assertNotFound();
        $this->post(route('crm.tasks.store'), ['title' => 'x', 'kind' => 'Call', 'due_on' => today()->toDateString(), 'client_id' => $client->id])->assertSessionHasErrors('client_id');
        $this->get(route('crm.board'))->assertOk()->assertDontSee('Asha Musa');
    }
}

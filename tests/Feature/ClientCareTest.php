<?php

namespace Tests\Feature;

use App\Models\Campaign;
use App\Models\Client;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\ReferralReward;
use App\Models\User;
use App\Services\Campaigns;
use App\Services\ClientCare;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class ClientCareTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-06-01 09:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->actingAs($this->director);
    }

    /** @param  array<string, mixed>  $attributes */
    private function finished(array $attributes = [], string $closed = '2026-05-20', int $daysLate = 0): Loan
    {
        $loan = $this->createDisbursedLoan($this->institution, $attributes);
        foreach ($loan->schedules as $row) {
            $row->update(['due_date' => $row->due_date->subMonths(3), 'paid_principal' => 100000, 'paid_interest' => 30000, 'paid_total' => 130000, 'balance' => 0, 'status' => 'Paid', 'paid_at' => $row->due_date->subMonths(3)->addDays($daysLate)]);
        }
        $loan->update(['status' => 'Paid', 'closed_date' => $closed, 'disbursement_date' => '2026-01-01']);

        return $loan->fresh();
    }

    public function test_an_offer_reaches_only_those_who_agreed(): void
    {
        $yes = $this->createClient($this->institution);
        $no = $this->createClient($this->institution);
        $this->post(route('clients.offers', $yes), ['wants_offers' => 1])->assertSessionHasErrors('how');
        $this->post(route('clients.offers', $yes), ['wants_offers' => 1, 'how' => 'On paper'])->assertSessionHasNoErrors();

        $this->get(route('campaigns.reach', ['audience' => 'all', 'kind' => 'Offer']))->assertExactJson(['clients' => 1, 'silent' => 1]);
        $this->get(route('campaigns.reach', ['audience' => 'all', 'kind' => 'Service']))->assertExactJson(['clients' => 2, 'silent' => 0]);
        $form = ['name' => 'New loans', 'channel' => 'sms', 'message' => 'Dear {name}', 'when' => 'time', 'audience' => 'all', 'repeats' => 'once'];
        $this->post(route('campaigns.store'), $form)->assertSessionHasErrors('kind');
        $this->post(route('campaigns.store'), $form + ['kind' => 'Offer'])->assertSessionHasNoErrors();
        $campaign = Campaign::sole();
        $this->post(route('campaigns.start', $campaign));
        $this->travel(1)->minutes();
        app(Campaigns::class)->run($campaign->fresh());
        $this->assertSame([$yes->id], $campaign->messages()->pluck('client_id')->all());

        // The same when something sets it off.
        $campaign->update(['event' => 'loan.repaid', 'status' => 'Active']);
        app(Campaigns::class)->happened('loan.repaid', $no->fresh());
        $this->assertSame(1, $campaign->messages()->count());
        $this->post(route('clients.offers', $yes), ['wants_offers' => 0]);
        $this->assertNull($yes->fresh()->offers_agreed_at);
    }

    public function test_good_borrowers_are_offered_more_and_late_ones_nothing(): void
    {
        $good = $this->finished();
        $same = ['product_id' => $good->product_id];
        $slow = $this->finished($same, daysLate: 40);
        $busy = $this->finished($same);
        $this->createLoan($this->institution, $same + ['client_id' => $busy->client_id, 'status' => 'Pending']);

        $offers = app(ClientCare::class)->nextLoans();
        $this->assertSame([$good->id], $offers->pluck('loan.id')->all());
        // 300,000 and a quarter more, down to 10,000.
        $this->assertSame(370000.0, $offers[0]['offer']);
        // Income leaves 200,000 a month: half of it carries an installment of 100,000, and 300,000 took 130,000.
        $good->client->update(['monthly_income' => 500000, 'monthly_expenses' => 300000]);
        $this->assertSame(230000.0, app(ClientCare::class)->nextLoans()[0]['offer']);
        $this->get(route('crm.next'))->assertOk()->assertSee('230,000')->assertDontSee($slow->loan_no);
        $this->post(route('crm.care'), ['growth' => 0, 'when' => 'paid'])->assertSessionHasNoErrors();
        $good->client->update(['monthly_income' => 0]);
        $this->assertSame(300000.0, app(ClientCare::class)->nextLoans()[0]['offer']);
    }

    public function test_a_reward_is_paid_once_and_can_be_taken_back(): void
    {
        $old = $this->createClient($this->institution);
        $new = ['first_name' => 'Neema', 'last_name' => 'Mpya', 'phone' => '0712000999', 'gender' => 'Female'];
        $this->post(route('clients.store'), $new + ['brought_by' => 'NOBODY'])->assertSessionHasErrors('brought_by');
        $this->post(route('clients.store'), $new + ['brought_by' => $old->client_no, 'wants_offers' => 1])->assertSessionHasNoErrors();
        $client = Client::where('first_name', 'Neema')->sole();
        $this->assertSame([$old->id, true, 'On the form'], [$client->brought_by, $client->wants_offers, $client->offers_agreed_how]);

        $pay = fn (float $amount = 5000) => $this->post(route('crm.referrals.pay', $client), ['amount' => $amount, 'paid_on' => '2026-06-01', 'payment_method' => 'Cash']);
        $this->createDisbursedLoan($this->institution, ['client_id' => $client->id]);
        $this->assertCount(0, app(ClientCare::class)->rewardsDue());
        $this->post(route('crm.care'), ['growth' => 25, 'reward' => 5000, 'when' => 'finished']);
        $pay();
        $this->assertSame(0, ReferralReward::count());
        $this->post(route('crm.care'), ['growth' => 25, 'reward' => 5000, 'when' => 'lent']);
        $this->get(route('crm.referrals'))->assertOk()->assertSee('To pay')->assertSee('Neema');
        $pay(1)->assertSessionHasErrors('amount');
        $pay()->assertSessionHasNoErrors();
        $pay();
        $reward = ReferralReward::sole();
        $this->assertJournal(['5700' => 5000, '1000' => -5000], 'referral_reward', $reward->id);
        $this->post(route('crm.referrals.reverse', $reward), ['reason' => 'Wrong one'])->assertSessionHasNoErrors();
        $this->assertJournal(['5700' => -5000, '1000' => 5000], 'referral_reward_reversal', $reward->id);
        $this->assertCount(1, app(ClientCare::class)->rewardsDue());

        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));
        $pay()->assertNotFound();
    }

    public function test_who_left_is_written_down_with_the_reason(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $left = ['left_reason' => 'price', 'left_on' => '2026-06-01', 'left_note' => 'Cheaper next door'];
        $this->post(route('crm.left', $loan->client), $left);
        $this->assertNull($loan->client->fresh()->left_on);
        $client = $this->createClient($this->institution);
        $this->post(route('crm.left', $client), $left)->assertSessionHasNoErrors();
        $this->assertFalse($client->fresh()->is_active);
        $this->get(route('crm.leavers'))->assertOk()->assertSee('Cheaper next door')->assertSee('The interest or fees are too high');
        $this->get(route('clients.show', $client))->assertOk()->assertSee('They came back');
        $this->delete(route('crm.back', $client))->assertSessionHasNoErrors();
        $this->assertTrue($client->fresh()->is_active);
    }

    public function test_the_share_of_borrowers_who_came_back(): void
    {
        $stayed = $this->finished(closed: '2026-03-10');
        $same = ['product_id' => $stayed->product_id];
        $this->finished($same, '2026-03-12');
        $this->finished($same, '2026-05-25');
        $this->createDisbursedLoan($this->institution, $same + ['client_id' => $stayed->client_id, 'disbursement_date' => '2026-04-20']);
        $months = app(ClientCare::class)->stayed();
        $this->assertSame(['finished' => 2, 'stayed' => 1], $months['Mar']);
        $this->assertSame(2, $months->sum('finished'));
    }
}

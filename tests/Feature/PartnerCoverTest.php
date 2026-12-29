<?php

namespace Tests\Feature;

use App\Models\FundingPartner;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\LoanCategory;
use App\Models\PartnerClaim;
use App\Models\ShareProduct;
use App\Models\User;
use App\Services\LossCover;
use App\Services\Partners;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class PartnerCoverTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private FundingPartner $partner;

    private Loan $loan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-01 09:00:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->actingAs($this->director);
        $this->post(route('accounting.partners.store'), ['name' => 'Fintech', 'share_percent' => 20, 'interest_percent' => 100, 'cover_pct' => 50, 'cover_days' => 60])->assertSessionHasNoErrors();
        $this->partner = FundingPartner::sole();
        // Ours is 240,000 of 300,000, so the partner stands for 120,000.
        $this->loan = $this->createDisbursedLoan($this->institution, ['funding_partner_id' => $this->partner->id, 'partner_share' => 20, 'partner_interest_share' => 100]);
    }

    private function claim(): PartnerClaim
    {
        $this->travelTo('2027-05-05 09:00:00');
        $this->post(route('accounting.partners.claim', [$this->partner, $this->loan]))->assertSessionHasNoErrors();

        return PartnerClaim::sole();
    }

    public function test_cover_is_claimed_only_when_late_enough_and_up_to_what_was_promised(): void
    {
        $this->post(route('accounting.partners.claim', [$this->partner, $this->loan]))->assertSessionHasErrors('general');
        $before = app(Partners::class)->balance($this->partner);

        $claim = $this->claim();

        $this->assertSame([120000.0, 0.0], [$claim->amount, app(LossCover::class)->left($this->partner)]);
        $this->assertJournal(['2650' => 120000, '2680' => -120000], 'partner_claim');
        $this->assertSame($before - 120000, app(Partners::class)->balance($this->partner));
        $this->post(route('accounting.partners.claim', [$this->partner, $this->loan]))->assertSessionHasErrors('general');
        $this->get(route('accounting.partners.show', $this->partner))->assertOk()->assertSee('Losses it carries')->assertSee('120,000');
    }

    public function test_a_write_off_uses_the_cover_and_taking_it_back_holds_it_again(): void
    {
        $claim = $this->claim();
        $this->post(route('loans.writeoff', $this->loan), ['reason' => 'Gone'])->assertSessionHasNoErrors();
        $this->artisan('portfolio:maintenance')->assertSuccessful();

        $this->assertSame('Used', $claim->fresh()->status);
        $this->assertJournal(['2680' => 120000, '1510' => -120000], 'partner_claim_used');

        $this->post(route('loans.undo_write_off', $this->loan), ['reason' => 'Found them'])->assertSessionHasNoErrors();
        app(LossCover::class)->follow($claim, today());
        $this->assertSame('Held', $claim->fresh()->status);
        $this->assertJournal(['2680' => -120000, '1510' => 120000], 'partner_claim_used_reversal');
    }

    public function test_a_borrower_who_pays_sends_the_cover_back(): void
    {
        $before = app(Partners::class)->balance($this->partner);
        $claim = $this->claim();
        $this->loan->schedules()->update(['status' => 'Paid', 'balance' => 0]);
        $this->artisan('portfolio:maintenance')->assertSuccessful();

        $this->assertSame('Returned', $claim->fresh()->status);
        $this->assertJournal(['2680' => 120000, '2650' => -120000], 'partner_claim_returned');
        $this->assertSame([$before, 120000.0], [app(Partners::class)->balance($this->partner), app(LossCover::class)->left($this->partner)]);
    }

    public function test_others_cannot_claim(): void
    {
        $this->travelTo('2027-05-05 09:00:00');
        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))->post(route('accounting.partners.claim', [$this->partner, $this->loan]))->assertForbidden();
        $this->post(route('loans.categories.store'), ['name' => 'X'])->assertForbidden();

        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'))->post(route('accounting.partners.claim', [$this->partner, $this->loan]))->assertNotFound();
        $this->assertSame(0, PartnerClaim::withoutGlobalScopes()->count());
    }

    public function test_a_category_shows_how_its_loans_do(): void
    {
        $this->post(route('loans.categories.store'), ['name' => 'Farming'])->assertSessionHasNoErrors();
        $this->post(route('loans.categories.store'), ['name' => 'Farming'])->assertSessionHasErrors('name');
        $this->loan->product->update(['loan_category_id' => LoanCategory::sole()->id]);
        $this->travelTo('2027-05-05 09:00:00');

        $rows = $this->get(route('loans.categories'))->assertOk()->viewData('rows');

        $this->assertSame([1, 300000.0, 300000.0, 100.0], [$rows[0]['loans'], $rows[0]['lent'], $rows[0]['owed'], $rows[0]['risk']]);
        $this->assertCount(1, $rows);
        $this->get(route('loans.products.edit', $this->loan->product))->assertOk()->assertSee('Farming');
    }

    public function test_the_statement_shows_shares_and_credit_lines(): void
    {
        $client = $this->loan->client;
        $product = ShareProduct::create(['institution_id' => $this->institution->id, 'name' => 'Member shares', 'total_shares' => 1000, 'min_shares' => 1, 'is_active' => true]);
        $product->prices()->create(['starts_on' => '2020-01-01', 'price' => 1000]);
        $this->post(route('savings.shares.buy'), ['share_product_id' => $product->id, 'client_id' => $client->id, 'shares' => 37, 'moved_on' => '2027-02-20', 'payment_method' => 'Bank'])->assertSessionHasNoErrors();
        $this->post(route('loans.credit_lines.store'), ['client_id' => $client->id, 'product_id' => $this->loan->product_id, 'limit_amount' => 777000, 'starts_on' => '2027-03-01', 'ends_on' => '2028-02-28']);
        $this->post(route('loans.credit_lines.decide', 1), ['agreed' => 1]);

        $this->get(route('clients.statement', $client))->assertOk()->assertSee('Member shares')->assertSee('37')->assertSee('777,000');
        $this->get(route('clients.statement', [$client, 'pdf' => 1]))->assertOk();
    }
}

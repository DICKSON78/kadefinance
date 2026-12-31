<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Insurance\Claim;
use App\Models\Insurance\ClaimRule;
use App\Models\Insurance\Intermediary;
use App\Models\Insurance\Policy;
use App\Models\User;
use App\Services\Insurance\Claims;
use App\Services\Insurance\Closings;
use App\Services\Insurance\Premiums;
use App\Services\Insurance\Reinsurance;
use App\Services\Insurance\Settlements;
use App\Services\Insurance\Underwriting;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesInsuranceData;
use Tests\TestCase;

class InsuranceEngineTest extends TestCase
{
    use CreatesInsuranceData, RefreshDatabase;

    private Institution $insurer;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();

        // 2027 has 365 days, so a year of cover from here earns 1/365 a day.
        $this->travelTo('2027-01-01 09:00');
        $this->insurer = $this->createInsurer();
        $this->director = $this->createInsuranceStaff($this->insurer);
        $this->actingAs($this->director);
    }

    /** @param  callable(): mixed  $work */
    private function assertRefused(string $message, callable $work): void
    {
        try {
            $work();
        } catch (ValidationException $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }
        $this->fail("Expected to be refused: {$message}");
    }

    private function agent(array $attributes = []): Intermediary
    {
        return Intermediary::create(['institution_id' => $this->insurer->id, 'name' => 'Juma Agency', 'kind' => 'Agent', 'withholding_rate' => 5, ...$attributes]);
    }

    private function claim(Policy $policy, float $estimate, string $lossOn = '2027-01-01'): Claim
    {
        return app(Claims::class)->register($policy, [
            'loss_on' => $lossOn, 'notified_on' => today()->toDateString(), 'cause' => 'Accident', 'claimant_name' => 'Asha Mrema', 'estimate' => $estimate,
        ]);
    }

    /** Take a claim to the moment it can be paid. */
    private function approved(Claim $claim, float $assessed, ?float $amount = null): Claim
    {
        $claims = app(Claims::class);
        $today = today()->toDateString();
        foreach (['acknowledged_on', 'documents_on', 'assessor_on'] as $step) {
            $claims->step($claim, $step, $today);
        }
        $claims->step($claim, 'report_on', $today, ['assessed_amount' => $assessed]);
        $claims->approve($claim, $amount ?? $assessed, null);
        $claims->step($claim, 'voucher_on', $today);
        $claims->step($claim, 'signed_on', $today);

        return $claim->fresh('movements');
    }

    public function test_premium_is_sum_insured_times_rate_with_taxes_on_top(): void
    {
        $policy = $this->issuePolicy($this->insurer, ['intermediary_id' => $this->agent()->id]);
        $note = $policy->transactions()->sole();

        $this->assertSame(1200000.0, (float) $note->premium);
        $this->assertSame(216000.0, (float) $note->vat);
        $this->assertSame(18000.0, (float) $note->levy);
        $this->assertSame(1435000.0, (float) $note->total);
        $this->assertSame(120000.0, (float) $note->commission);
        $this->assertSame('2027-12-31', $policy->ends_on->toDateString());

        $this->assertSame(1435000.0, $this->accountBalance($this->insurer, '1560'));
        $this->assertSame(-1200000.0, $this->accountBalance($this->insurer, '4800'));
        $this->assertSame(-216000.0, $this->accountBalance($this->insurer, '2830'));
        $this->assertSame(-19000.0, $this->accountBalance($this->insurer, '2840'));
        $this->assertSame(-120000.0, $this->accountBalance($this->insurer, '2810'));
    }

    public function test_a_short_cover_pays_by_the_month_but_never_below_the_minimum(): void
    {
        $this->assertSame(600000.0, (float) $this->createQuote($this->insurer, ['months' => 6])->premium);
        $this->assertSame(100000.0, (float) $this->createQuote($this->insurer, ['months' => 1, 'items' => [['description' => 'Bajaj', 'sum_insured' => 5000000, 'rate' => 4]]])->premium);
    }

    public function test_a_large_or_cheap_risk_waits_for_a_director(): void
    {
        $large = $this->createQuote($this->insurer, ['items' => [['description' => 'Bus', 'sum_insured' => 60000000, 'rate' => 4]]]);
        $cheap = $this->createQuote($this->insurer, ['items' => [['description' => 'Car', 'sum_insured' => 10000000, 'rate' => 3]]]);
        $this->assertSame(['Referred', 'Referred'], [$large->status, $cheap->status]);

        $underwriting = app(Underwriting::class);
        $this->assertRefused('A director has to approve', fn () => $underwriting->issue($large));

        $underwriting->decide($large, true, 'Fleet customer');
        $this->assertSame('Active', $underwriting->issue($large)->status);
    }

    public function test_instalments_follow_the_total_and_show_what_is_late(): void
    {
        $policy = $this->issuePolicy($this->insurer, ['instalments' => 3]);
        $rows = $policy->instalmentPlan()->get();
        $this->assertSame([478333.33, 478333.33, 478333.34], $rows->map(fn ($row) => (float) $row->amount)->all());

        app(Premiums::class)->record($policy, 'Receipt', ['received_on' => '2027-01-01', 'amount' => 500000, 'method' => 'Bank']);
        $policy = $policy->fresh(['transactions', 'receipts', 'instalmentPlan']);
        $this->assertSame(935000.0, $policy->balance());
        $this->assertSame(0.0, $policy->overdueOn('2027-01-31'));
        $this->assertSame(456666.66, $policy->overdueOn('2027-02-01'));
        $this->assertSame(500000.0, $this->accountBalance($this->insurer, '1100'));

        $this->assertRefused('owes TZS 935,000.00 only', fn () => app(Premiums::class)->record($policy, 'Receipt', ['received_on' => '2027-01-01', 'amount' => 935001, 'method' => 'Cash']));
    }

    public function test_a_reversed_receipt_is_owed_again(): void
    {
        $policy = $this->issuePolicy($this->insurer);
        $receipt = app(Premiums::class)->record($policy, 'Receipt', ['received_on' => '2027-01-01', 'amount' => 1435000, 'method' => 'Cash']);
        app(Premiums::class)->reverse($receipt, 'Cheque bounced');

        $this->assertSame(1435000.0, $policy->fresh()->balance());
        $this->assertSame(0.0, $this->accountBalance($this->insurer, '1000'));
        $this->assertRefused('already reversed', fn () => app(Premiums::class)->reverse($receipt, 'Again'));
    }

    public function test_an_added_item_is_charged_for_the_days_left_only(): void
    {
        $policy = $this->issuePolicy($this->insurer);

        // 1 July 2027 leaves 184 of 365 days.
        $this->travelTo('2027-07-01 09:00');
        $note = app(Underwriting::class)->endorse($policy, ['action' => 'add', 'effective_on' => '2027-07-01', 'description' => 'Pickup', 'sum_insured' => 10000000, 'rate' => 4]);

        $this->assertSame(round(400000 * 184 / 365, 2), (float) $note->premium);
        $this->assertSame(0.0, (float) $note->stamp_duty);
        $this->assertSame(40000000.0, (float) $policy->fresh()->sum_insured);
        $this->assertSame($policy->fresh()->billed(), round((float) $policy->instalmentPlan()->sum('amount'), 2));
    }

    public function test_only_a_director_may_endorse_beyond_the_limit(): void
    {
        $policy = $this->issuePolicy($this->insurer);
        $change = ['action' => 'add', 'effective_on' => '2027-01-01', 'description' => 'Bus', 'sum_insured' => 25000000, 'rate' => 4];

        $this->actingAs($this->createInsuranceStaff($this->insurer, 'Underwriter'));
        $this->assertRefused('A director has to make this change', fn () => app(Underwriting::class)->endorse($policy, $change));

        $this->actingAs($this->director);
        $this->assertSame(1000000.0, (float) app(Underwriting::class)->endorse($policy, $change)->premium);
    }

    public function test_cancelling_gives_back_the_days_ahead_from_customer_agent_and_reinsurer(): void
    {
        $this->createTreaty($this->insurer, 'Quota share', ['ceded_rate' => 40, 'commission_rate' => 25]);
        $policy = $this->issuePolicy($this->insurer, ['intermediary_id' => $this->agent()->id]);
        app(Premiums::class)->record($policy, 'Receipt', ['received_on' => '2027-01-01', 'amount' => 1435000, 'method' => 'Bank']);

        $this->travelTo('2027-04-11 09:00'); // 100 days used, 265 left
        $note = app(Underwriting::class)->cancel($policy, '2027-04-11', 'Vehicle sold', true);
        $back = round(1200000 * 265 / 365, 2);

        $this->assertSame(-$back, (float) $note->premium);
        $this->assertSame(round(-$back * 0.1, 2), (float) $note->commission);
        $this->assertSame(round(-$back * 0.4, 2), (float) $note->cessions()->sole()->premium);

        $policy = $policy->fresh();
        $this->assertSame('Cancelled', $policy->status);
        $this->assertSame(round($back * 1.195, 2), round(-$policy->balance(), 2));
        app(Premiums::class)->record($policy, 'Refund', ['received_on' => '2027-04-11', 'amount' => -$policy->balance(), 'method' => 'Bank']);
        $this->assertSame(0.0, $this->accountBalance($this->insurer, '1560'));
        $this->assertSame(0.0, app(Closings::class)->levels($this->insurer->id, CarbonImmutable::parse('2027-04-30'))['unearned']);
    }

    public function test_a_policy_with_a_claim_is_cancelled_without_a_refund(): void
    {
        $policy = $this->issuePolicy($this->insurer);
        $this->claim($policy, 1000000);
        $this->travelTo('2027-02-01');

        $this->assertRefused('has a claim', fn () => app(Underwriting::class)->cancel($policy, '2027-02-01', 'Asked to', true));
        $this->assertSame(0.0, (float) app(Underwriting::class)->cancel($policy, '2027-02-01', 'Asked to', false)->premium);
        $this->assertSame(1435000.0, $policy->fresh()->balance());
    }

    public function test_surplus_and_quota_share_split_the_premium_and_the_claim(): void
    {
        $this->createTreaty($this->insurer, 'Surplus', ['retention' => 15000000, 'capacity' => 60000000, 'commission_rate' => 30]);
        $this->createTreaty($this->insurer, 'Quota share', ['ceded_rate' => 20, 'commission_rate' => 25]);
        $policy = $this->issuePolicy($this->insurer);

        // Half goes to the surplus treaty (15 of 30 million), then 20% of the other half to the quota share.
        $cessions = $policy->transactions()->sole()->cessions()->orderBy('id')->get();
        $this->assertSame([600000.0, 120000.0], $cessions->map(fn ($row) => (float) $row->premium)->all());
        $this->assertSame(720000.0, $this->accountBalance($this->insurer, '4820'));
        $this->assertSame(-(720000.0 - 180000 - 30000), $this->accountBalance($this->insurer, '2820'));

        $claim = $this->claim($policy, 10000000);
        $this->assertSame(6000000.0, $this->accountBalance($this->insurer, '1570'));
        $this->assertSame(4000000.0, round($this->accountBalance($this->insurer, '7000') + $this->accountBalance($this->insurer, '7010'), 2));

        $claim = $this->approved($claim, 8000000, 7000000);
        app(Claims::class)->pay($claim, ['moved_on' => '2027-01-01', 'amount' => 7000000, 'method' => 'Bank']);
        $this->assertSame('Settled', $claim->fresh()->status);
        $this->assertSame(0.0, $this->accountBalance($this->insurer, '2860'));
        $this->assertSame(4200000.0, (float) app(Reinsurance::class)->accounts($this->insurer->id)->sum('receivable'));
    }

    public function test_an_endorsement_moves_the_surplus_share_from_that_day(): void
    {
        $treaty = $this->createTreaty($this->insurer, 'Surplus', ['retention' => 30000000, 'capacity' => 60000000]);
        $policy = $this->issuePolicy($this->insurer);
        $this->assertSame(0, $treaty->cessions()->count());

        // 40 million is 10 over the retention: a quarter of all premium still ahead goes to the reinsurer.
        app(Underwriting::class)->endorse($policy, ['action' => 'add', 'effective_on' => '2027-01-01', 'description' => 'Pickup', 'sum_insured' => 10000000, 'rate' => 4]);
        $this->assertSame(400000.0, (float) $treaty->cessions()->sum('premium'));
    }

    public function test_excess_of_loss_pays_above_the_retention_on_what_the_company_keeps(): void
    {
        $this->createTreaty($this->insurer, 'Quota share', ['ceded_rate' => 50]);
        $this->createTreaty($this->insurer, 'Excess of loss', ['retention' => 5000000, 'capacity' => 8000000]);
        $policy = $this->issuePolicy($this->insurer);

        // Own half of 20 million is 10: 5 above the retention.
        $claim = $this->claim($policy, 20000000);
        $this->assertSame(15000000.0, (float) $claim->cessions()->sum('incurred'));

        // Set aside less, and the excess of loss reinsurer owes nothing.
        app(Claims::class)->reserve($claim, 8000000, 'Smaller than thought');
        $this->assertSame(4000000.0, (float) $claim->cessions()->sum('incurred'));
    }

    public function test_a_claim_moves_step_by_step_and_is_paid_only_when_signed(): void
    {
        $policy = $this->issuePolicy($this->insurer);
        $claims = app(Claims::class);
        $this->assertRefused('did not cover', fn () => $this->claim($policy, 1000000, '2026-12-31'));
        $this->assertRefused('above the sum insured', fn () => $this->claim($policy, 30000001));

        $claim = $this->claim($policy, 5000000);
        $this->assertSame('2027-01-03', $claim->nextStep()['due']->toDateString());
        $this->assertRefused('step before', fn () => $claims->step($claim, 'documents_on', '2027-01-01'));
        $this->assertRefused('assessor report', fn () => $claims->approve($claim, 100, null));

        foreach (['acknowledged_on', 'documents_on', 'assessor_on'] as $step) {
            $claims->step($claim, $step, '2027-01-01');
        }
        $claims->step($claim, 'report_on', '2027-01-01', ['assessed_amount' => 4000000]);
        $claim = $claim->fresh('movements');
        // The excess is 10% of the loss, so 3.6 million stays set aside.
        $this->assertSame(400000.0, (float) $claim->excess);
        $this->assertSame(3600000.0, $claim->reserve());

        $this->assertRefused('above TZS 4,000,000', fn () => $claims->approve($claim, 4000001, null));
        $claims->approve($claim, 3600000, null);
        $pay = ['moved_on' => '2027-01-01', 'amount' => 3600000, 'method' => 'Bank'];
        $this->assertRefused('voucher is signed', fn () => $claims->pay($claim, $pay));
        $claims->step($claim, 'voucher_on', '2027-01-01');
        $claims->step($claim, 'signed_on', '2027-01-01');
        $claims->pay($claim, $pay);

        $this->assertSame('Settled', $claim->fresh()->status);
        $this->assertSame(3600000.0, $this->accountBalance($this->insurer, '7000'));
        $this->assertSame(-3600000.0, $this->accountBalance($this->insurer, '1100'));
    }

    public function test_a_rejected_claim_frees_its_reserve_and_can_come_back(): void
    {
        $claim = $this->claim($this->issuePolicy($this->insurer), 2000000);
        app(Claims::class)->reject($claim, 'Driver had no licence');
        $this->assertSame(0.0, $this->accountBalance($this->insurer, '2860'));

        app(Claims::class)->reopen($claim, 1500000, 'Licence was found');
        $claim = $claim->fresh('movements');
        $this->assertSame(['Assessment', 1500000.0], [$claim->status, $claim->reserve()]);
    }

    public function test_commission_is_payable_as_premium_comes_in_less_tax_held_back(): void
    {
        $agent = $this->agent();
        $policy = $this->issuePolicy($this->insurer, ['intermediary_id' => $agent->id]);
        $settlements = app(Settlements::class);
        $pay = ['type' => 'Commission paid', 'intermediary_id' => $agent->id, 'settled_on' => '2027-01-01', 'method' => 'Bank', 'amount' => 60000];
        $this->assertRefused('Only TZS 0.00', fn () => $settlements->record($pay));

        app(Premiums::class)->record($policy, 'Receipt', ['received_on' => '2027-01-01', 'amount' => 717500, 'method' => 'Bank']);
        $settlements->record($pay);

        $this->assertSame(-60000.0, $this->accountBalance($this->insurer, '2810'));
        $this->assertSame(-3000.0, $this->accountBalance($this->insurer, '2500'));
        $this->assertSame(717500.0 - 57000, $this->accountBalance($this->insurer, '1100'));
    }

    public function test_reinsurance_accounts_can_be_set_off(): void
    {
        $treaty = $this->createTreaty($this->insurer, 'Quota share', ['ceded_rate' => 50]);
        $claim = $this->approved($this->claim($this->issuePolicy($this->insurer), 1000000), 1000000, 800000);
        app(Claims::class)->pay($claim, ['moved_on' => '2027-01-01', 'amount' => 800000, 'method' => 'Bank']);

        $reinsurerId = $treaty->shares()->value('reinsurer_id');
        app(Settlements::class)->record(['type' => 'Set off', 'reinsurer_id' => $reinsurerId, 'settled_on' => '2027-01-01', 'amount' => 400000]);

        $account = app(Reinsurance::class)->accounts($this->insurer->id)->sole();
        $this->assertSame([200000.0, 0.0], [$account['payable'], $account['receivable']]);
        $this->assertSame(0.0, $this->accountBalance($this->insurer, '1570'));
    }

    public function test_month_end_holds_back_premium_that_is_not_earned(): void
    {
        $this->createTreaty($this->insurer, 'Quota share', ['ceded_rate' => 40, 'commission_rate' => 25]);
        $this->issuePolicy($this->insurer, ['intermediary_id' => $this->agent()->id]);
        $closings = app(Closings::class);

        $january = $closings->close(CarbonImmutable::parse('2027-01-15'));
        $this->assertSame(round(1200000 * 334 / 365, 2), (float) $january->unearned);
        $this->assertSame(round(480000 * 334 / 365, 2), (float) $january->ceded_unearned);
        $this->assertSame(round(720000 * 31 / 365 * 0.05, 2), (float) $january->ibnr);
        $this->assertRefused('already closed', fn () => $closings->close(CarbonImmutable::parse('2027-01-31')));

        $closings->close(CarbonImmutable::parse('2027-12-01'));
        $this->assertSame(0.0, $this->accountBalance($this->insurer, '2850'));
        $this->assertSame(0.0, $this->accountBalance($this->insurer, '1590'));
        $this->assertSame(0.0, $this->accountBalance($this->insurer, '2880'));
    }

    public function test_renewal_starts_the_day_after_and_keeps_the_items(): void
    {
        $policy = $this->issuePolicy($this->insurer);
        $this->travelTo('2027-12-01');
        $renewal = app(Underwriting::class)->renew($policy);

        $this->assertSame(['2028-01-01', '2028-12-31', 1200000.0], [$renewal->starts_on->toDateString(), $renewal->ends_on->toDateString(), (float) $renewal->premium]);
        $this->assertRefused('already has a renewal', fn () => app(Underwriting::class)->renew($policy));
        app(Underwriting::class)->issue($renewal);
        $this->assertSame('Renewal', $renewal->transactions()->sole()->type);
    }

    private function rule(string $check, ?float $value, string $action = ClaimRule::FLAG, array $more = []): ClaimRule
    {
        return ClaimRule::create(['institution_id' => $this->insurer->id, 'check' => $check, 'value' => $value, 'action' => $action, 'is_active' => true, ...$more]);
    }

    public function test_a_claim_that_looks_odd_is_approved_only_with_a_reason(): void
    {
        $this->rule('early', 30);
        $claim = $this->claim($this->issuePolicy($this->insurer), 5000000);
        $this->assertSame(['early'], array_column($claim->fresh()->screening, 'check'));

        $this->assertRefused('Write why', fn () => $this->approved($claim, 5000000));
        app(Claims::class)->approve($claim->refresh(), 5000000, 'Police report seen');
        $this->assertSame('Approved', $claim->fresh()->status);
    }

    public function test_a_stop_keeps_a_claim_from_being_approved_until_the_check_passes(): void
    {
        $rule = $this->rule('documents', 1, ClaimRule::STOP);
        $claim = $this->claim($this->issuePolicy($this->insurer), 5000000);

        $this->assertRefused('check stops this approval', fn () => $this->approved($claim, 5000000));
        $rule->update(['is_active' => false]);
        app(Claims::class)->approve($claim->refresh(), 5000000, null);
        $this->assertNull($claim->fresh()->screening);
    }

    public function test_each_claim_check_finds_only_what_it_asks_for(): void
    {
        $policy = $this->issuePolicy($this->insurer);
        $this->rule('amount', 10000000);
        $this->rule('share_insured', 90);
        $this->rule('repeat', 2);
        $this->rule('twin', 3);
        $this->rule('late_report', 7);
        $this->rule('early', 30, more: ['product_id' => $this->createInsuranceProduct($this->insurer, ['code' => 'OTHER'])->id]);
        $found = fn (Claim $claim): array => collect($claim->fresh()->screening)->pluck('check')->sort()->values()->all();

        $this->travelTo('2027-03-01');
        $this->assertSame([], $found($this->claim($policy, 1000000, '2027-03-01')));
        $this->assertSame(['amount', 'late_report'], $found($this->claim($policy, 10000000, '2027-02-20')));
        $this->assertSame(['repeat', 'twin'], $found($this->claim($policy, 1000000, '2027-03-01')));
    }

    public function test_a_settled_claim_still_opens_with_its_voucher(): void
    {
        $claim = $this->approved($this->claim($this->issuePolicy($this->insurer), 5000000), 4000000, 3000000);
        app(Claims::class)->pay($claim, ['moved_on' => '2027-01-01', 'amount' => 3000000, 'method' => 'Bank']);

        $this->assertSame('Settled', $claim->fresh()->status);
        $this->get(route('ins.claims.show', $claim))->assertOk()->assertSee('data-look-url="'.route('ins.claims.voucher', $claim).'"', false);
        $this->get(route('ins.claims.voucher', $claim))->assertOk();
    }

    public function test_claim_checks_are_set_by_those_who_approve_claims(): void
    {
        $this->actingAs($this->createInsuranceStaff($this->insurer));
        $this->post(route('ins.claim_rules.store'), ['usual' => 1])->assertSessionHasNoErrors();
        $this->get(route('ins.claim_rules'))->assertOk()->assertSee('The loss was reported late');
        $claim = $this->claim($this->issuePolicy($this->insurer), 5000000);
        $this->get(route('ins.claims.show', $claim))->assertOk()->assertSee('The loss came 0 days after the policy started.');
        $this->get(route('ins.claims.index', ['status' => 'flagged']))->assertOk()->assertSee($claim->claim_no);
        $this->post(route('ins.claims.screen', $claim))->assertSessionHasNoErrors();

        $this->actingAs($this->createInsuranceStaff($this->insurer, 'Claims Officer'))->post(route('ins.claim_rules.store'), ['usual' => 1])->assertForbidden();
    }
}

<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Insurance\Claim;
use App\Models\Insurance\Customer;
use App\Models\Insurance\LossReport;
use App\Models\Insurance\Policy;
use App\Models\NotificationLog;
use App\Models\User;
use App\Services\Alerts;
use App\Services\Insurance\Claims;
use App\Services\Insurance\Closings;
use App\Services\Insurance\Premiums;
use App\Services\Insurance\Solvency;
use App\Services\Insurance\Underwriting;
use App\Services\SmsService;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\Concerns\CreatesInsuranceData;
use Tests\TestCase;

class InsurerRulesTest extends TestCase
{
    use CreatesInsuranceData, RefreshDatabase;

    private Institution $insurer;

    private User $director;

    private string $said = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-01 09:00');
        $this->insurer = $this->createInsurer();
        $this->director = $this->createInsuranceStaff($this->insurer);
        $this->actingAs($this->director);
    }

    private function claim(?Policy $policy = null, float $estimate = 800000): Claim
    {
        $claim = app(Claims::class)->register($policy ?? $this->issuePolicy($this->insurer), ['loss_on' => '2027-01-01', 'notified_on' => '2027-01-01', 'cause' => 'Theft', 'claimant_name' => 'Asha Mrema', 'estimate' => $estimate]);
        foreach (['acknowledged_on', 'documents_on'] as $step) {
            app(Claims::class)->step($claim, $step, '2027-01-01');
        }

        return $claim->fresh();
    }

    private function fast(Claim $claim, float $loss): mixed
    {
        return $this->post(route('ins.claims.fast', $claim), ['date' => '2027-01-01', 'assessed_amount' => $loss, 'report_note' => 'Repair invoice']);
    }

    /** Sign the customer in with the code that was sent to their phone. */
    private function signIn(Customer $customer): void
    {
        InstitutionSetting::setValue($this->insurer->id, 'portal_on', '1');
        auth()->logout();
        Tenant::clear();
        $this->mock(SmsService::class)->shouldReceive('send')->andReturnUsing(function (string $phone, string $message): NotificationLog {
            preg_match('/\d{6}/', $message, $code);
            $this->said = $code[0];

            return new NotificationLog(['status' => 'Sent']);
        });
        $this->post(route('insured.code', $this->insurer->code), ['phone' => $customer->phone])->assertRedirect(route('insured.sign_in', $this->insurer->code));
        $this->post(route('insured.enter', $this->insurer->code), ['code' => $this->said])->assertRedirect(route('insured.home', $this->insurer->code));
    }

    public function test_every_claim_needs_an_assessor_until_the_director_sets_a_limit(): void
    {
        $claim = $this->claim();
        $this->fast($claim, 800000)->assertSessionHasErrors('claim');
        $this->assertNull($claim->fresh()->report_on);

        $this->put(route('ins.claim_rules.fast'), ['limit' => 1000000])->assertSessionHasNoErrors();
        $this->fast($claim, 1000001)->assertSessionHasErrors('assessed_amount');
        $this->fast($claim, 800000)->assertSessionHasNoErrors();

        $claim->refresh();
        $this->assertTrue($claim->without_assessor);
        $this->assertSame('decided_on', $claim->nextStep()['key']);
        // Seven days after the papers, whatever day the loss was worked out.
        $this->assertSame('2027-01-08', collect($claim->steps())->firstWhere('key', 'voucher_on')['due']->toDateString());
        $this->assertNotContains('assessor_on', array_column($claim->steps(), 'key'));
        $this->assertSame(600000.0, $claim->load('movements')->reserve());

        app(Claims::class)->approve($claim, 600000, null);
        $this->assertSame('Approved', $claim->fresh()->status);
    }

    public function test_a_claims_officer_cannot_change_the_limit(): void
    {
        $this->actingAs($this->createInsuranceStaff($this->insurer, 'Claims Officer'));

        $this->put(route('ins.claim_rules.fast'), ['limit' => 1000000])->assertForbidden();
    }

    public function test_an_assessor_who_has_the_claim_is_not_passed_over(): void
    {
        InstitutionSetting::setValue($this->insurer->id, Claim::FAST_LIMIT, '1000000');
        $claim = $this->claim();
        app(Claims::class)->step($claim, 'assessor_on', '2027-01-01', ['assessor_name' => 'Juma']);

        $this->fast($claim, 500000)->assertSessionHasErrors('claim');
    }

    public function test_a_refused_claimant_is_told_in_writing_within_seven_days(): void
    {
        $claim = $this->claim();
        $this->post(route('ins.claims.decide', $claim), ['decision' => 'reject', 'reason' => 'late', 'note' => 'Reported after two months'])->assertSessionHasNoErrors();
        $claim->refresh();

        $this->assertSame('2027-01-08', collect($claim->steps())->firstWhere('key', 'refusal_told_on')['due']->toDateString());
        $this->assertContains('1 claimant', array_column(app(Alerts::class)->waitingFor($this->director), 'title'));
        $paper = fn (string $lang): string => view('insurer.claims.refusal_pdf', ['claim' => $claim, 'institution' => $this->insurer, 'sw' => $lang === 'sw'])->render();
        $this->assertStringContainsString('Hasara ilitolewa taarifa kwa kuchelewa', $paper('sw'));
        $this->assertStringContainsString('Tanzania Insurance Ombudsman', $paper('en'));
        $this->get(route('ins.claims.refusal', $claim))->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->post(route('ins.claims.told', $claim), ['told_how' => 'Letter given by hand', 'told_on' => '2026-12-31'])->assertSessionHasErrors('told_on');
        $this->post(route('ins.claims.told', $claim), ['told_how' => 'Letter given by hand', 'told_on' => '2027-01-01'])->assertSessionHasNoErrors();
        $this->assertFalse($claim->fresh()->isUntold());

        app(Claims::class)->reopen($claim->fresh(), 500000, 'New papers');
        $this->assertNull($claim->fresh()->refused_on);
    }

    public function test_solvency_needs_a_fifth_of_net_premium_above_what_is_owed(): void
    {
        $policy = $this->issuePolicy($this->insurer);
        $now = app(Solvency::class)->at($this->insurer->id, CarbonImmutable::today());

        // One day of 1,200,000 is earned. Taxes of 235,000 are owed, and the rest of the premium is held back.
        $held = app(Closings::class)->levels($this->insurer->id, CarbonImmutable::today());
        $this->assertSame(1200000.0, $now['net']);
        $this->assertSame(240000.0, $now['needed']);
        $this->assertEqualsWithDelta(1435000, $now['owned'], 0.01);
        $this->assertEqualsWithDelta(235000 + $held['unearned'] + $held['ibnr'], $now['owed'], 0.01);
        $this->assertFalse($now['passes']);

        app(Premiums::class)->record($policy, 'Premium', ['received_on' => '2027-01-01', 'amount' => 1435000, 'method' => 'Cash']);
        $this->put(route('ins.solvency.assets'), ['accounts' => ['1560']])->assertSessionHasNoErrors();
        $this->assertEqualsWithDelta(1435000, app(Solvency::class)->at($this->insurer->id, CarbonImmutable::today())['owned'], 0.01);
        $this->assertSame(['1560'], Solvency::leftOut($this->insurer->id));
    }

    public function test_closing_a_month_does_not_count_the_reserves_twice(): void
    {
        $this->issuePolicy($this->insurer);
        $this->travelTo('2027-02-10 09:00');
        $solvency = app(Solvency::class);
        $before = $solvency->at($this->insurer->id, CarbonImmutable::today())['over'];
        app(Closings::class)->close(CarbonImmutable::parse('2027-01-01'));

        $this->assertEqualsWithDelta($before, $solvency->at($this->insurer->id, CarbonImmutable::today())['over'], 0.02);
    }

    public function test_the_quarter_summary_comes_as_pdf_and_csv_to_those_who_see_the_books(): void
    {
        $this->issuePolicy($this->insurer);
        $this->travelTo('2027-04-05 09:00');

        $this->get(route('ins.solvency'))->assertOk()->assertSee('31 Mar 2027');
        $this->get(route('ins.solvency.quarter', ['end' => '2027-03-31', 'as' => 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('Motor,1,1200000', $this->get(route('ins.solvency.quarter', ['end' => '2027-03-31', 'as' => 'csv']))->assertOk()->streamedContent());
        $this->get(route('ins.solvency.quarter', ['end' => '2027-06-30', 'as' => 'pdf']))->assertSessionHasErrors('end');

        $this->actingAs($this->createInsuranceStaff($this->insurer, 'Claims Officer'));
        $this->get(route('ins.solvency'))->assertForbidden();
    }

    public function test_one_vehicle_is_not_covered_twice_at_the_same_time(): void
    {
        $item = ['description' => 'Toyota Hilux', 'identifier' => 'T 123 ABC', 'sum_insured' => 30000000, 'rate' => 4, 'chassis' => 'AHTFR22G-106'];
        $policy = $this->issuePolicy($this->insurer, ['items' => [$item]]);
        foreach ([['identifier' => 't123abc', 'chassis' => null], ['identifier' => 'T 999 ZZZ', 'chassis' => 'ahtfr22g106']] as $again) {
            try {
                $this->issuePolicy($this->insurer, ['items' => [$again + $item]]);
                $this->fail('The same vehicle was covered twice.');
            } catch (ValidationException $e) {
                $this->assertStringContainsString($policy->policy_no, $e->getMessage());
            }
        }

        app(Underwriting::class)->cancel($policy, '2027-01-01', 'Sold', false);
        $this->assertSame('Active', $this->issuePolicy($this->insurer, ['items' => [$item]])->status);
    }

    public function test_vehicle_papers_stay_through_a_change_and_the_sticker_ends_with_the_cover(): void
    {
        $policy = $this->issuePolicy($this->insurer);
        $item = $policy->items()->sole();
        $this->put(route('ins.policies.vehicle', [$policy, $item]), ['chassis' => 'AHT 22', 'make' => 'Toyota', 'model' => 'Hilux', 'made_in' => 2019, 'sticker_no' => 'ST-9', 'cover_note_no' => 'CN-4'])->assertSessionHasNoErrors();
        app(Underwriting::class)->endorse($policy, ['action' => 'change', 'effective_on' => '2027-01-01', 'item_id' => $item->id, 'sum_insured' => 32000000, 'rate' => 4]);

        $changed = $policy->items()->whereNull('removed_on')->sole();
        $this->assertSame(['AHT 22', 'ST-9', 'Toyota Hilux 2019'], [$changed->chassis, $changed->sticker_no, $changed->vehicle()]);
        $this->get(route('ins.policies.certificate', [$policy, $changed]))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('ins.policies.certificate', [$policy, $item]))->assertNotFound();

        $renewed = app(Underwriting::class)->renew($policy->fresh())->items()->sole();
        $this->assertSame('AHT 22', $renewed->chassis);
        $this->assertNull($renewed->sticker_no);
    }

    public function test_a_customer_signs_in_and_sees_only_their_own(): void
    {
        $policy = $this->issuePolicy($this->insurer, ['customer_id' => $this->createInsured($this->insurer, ['phone' => '+255 712 000 111'])->id]);
        $claim = $this->claim($policy);
        app(Claims::class)->reject($claim, 'No cover for this', 'not_covered');
        $other = $this->issuePolicy($this->insurer, ['customer_id' => $this->createInsured($this->insurer, ['name' => 'Juma Ally', 'phone' => '0754999999'])->id, 'items' => [['description' => 'Canter', 'identifier' => 'T 777 DEF', 'sum_insured' => 30000000, 'rate' => 4]]]);
        $otherClaim = $this->claim($other);
        $this->signIn($policy->customer);
        $code = $this->insurer->code;

        $this->get(route('insured.home', $code))->assertOk()->assertSee($policy->policy_no)->assertSee($claim->claim_no)->assertDontSee($other->policy_no);
        $this->get(route('insured.policy', [$code, $policy->id]))->assertOk()->assertSee('T 123 ABC');
        $this->get(route('insured.certificate', [$code, $policy->id, $policy->items()->value('id')]))->assertOk();
        $this->get(route('insured.claim', [$code, $claim->id]))->assertOk()->assertSee('No cover for this');
        $this->get(route('insured.letter', [$code, $claim->id]))->assertOk();
        $this->get(route('insured.report', $code))->assertOk();
        foreach ([['insured.policy', [$code, $other->id]], ['insured.claim', [$code, $otherClaim->id]], ['insured.certificate', [$code, $policy->id, $other->items()->value('id')]], ['insured.letter', [$code, $otherClaim->id]]] as [$route, $with]) {
            $this->get(route($route, $with))->assertNotFound();
        }

        $second = $this->createInsurer('IN2');
        InstitutionSetting::setValue($second->id, 'portal_on', '1');
        $this->get(route('insured.home', 'IN2'))->assertRedirect(route('insured.sign_in', 'IN2'));
    }

    public function test_the_page_is_closed_until_switched_on_and_is_not_for_lenders(): void
    {
        auth()->logout();
        $this->get(route('insured.sign_in', $this->insurer->code))->assertNotFound();
        InstitutionSetting::setValue($this->insurer->id, 'portal_on', '1');
        $this->get(route('insured.sign_in', $this->insurer->code))->assertOk()->assertSee('Ona bima na madai yako');
        $this->get(route('portal.sign_in', $this->insurer->code))->assertNotFound();

        $lender = Institution::create(['name' => 'Lender', 'code' => 'LND', 'mfi_tier' => 'Tier 2', 'is_active' => true]);
        InstitutionSetting::setValue($lender->id, 'portal_on', '1');
        $this->get(route('insured.sign_in', 'LND'))->assertNotFound();
    }

    public function test_a_reported_loss_costs_nothing_until_the_office_registers_it(): void
    {
        $policy = $this->issuePolicy($this->insurer);
        $officer = $this->createInsuranceStaff($this->insurer, 'Claims Officer');
        $this->signIn($policy->customer);
        $loss = ['policy_id' => $policy->id, 'loss_on' => '2027-01-01', 'cause' => 'Ajali', 'description' => 'Gari liligongwa', 'estimate' => 900000];
        $this->post(route('insured.report.send', $this->insurer->code), ['loss_on' => '2026-12-01'] + $loss)->assertSessionHasErrors('loss_on');
        $this->post(route('insured.report.send', $this->insurer->code), $loss)->assertRedirect(route('insured.home', $this->insurer->code));

        $report = LossReport::withoutGlobalScopes()->sole();
        $this->assertSame(0, Claim::withoutGlobalScopes()->count());
        $this->assertSame(0.0, $this->accountBalance($this->insurer, '2860'));

        Tenant::clear();
        $this->actingAs($officer);
        $this->assertContains('1 loss report', array_column(app(Alerts::class)->waitingFor($officer), 'title'));
        $this->get(route('ins.reported'))->assertOk()->assertSee('Gari liligongwa');
        $this->get(route('ins.claims.create', ['report' => $report->id]))->assertOk()->assertSee('Gari liligongwa');
        $form = ['report_id' => $report->id, 'loss_on' => '2027-01-01', 'notified_on' => '2027-01-01', 'cause' => 'Ajali', 'claimant_name' => 'Asha Mrema', 'estimate' => 900000];
        $this->post(route('ins.claims.store', $policy), $form)->assertSessionHasNoErrors();
        $this->assertSame([LossReport::REGISTERED, Claim::sole()->id], [$report->fresh()->status, $report->fresh()->claim_id]);
        $this->post(route('ins.claims.store', $policy), $form)->assertSessionHasErrors('report_id');
    }

    public function test_another_insurer_cannot_touch_a_report_or_a_vehicle(): void
    {
        $policy = $this->issuePolicy($this->insurer);
        $report = LossReport::create(['institution_id' => $this->insurer->id, 'policy_id' => $policy->id, 'loss_on' => '2027-01-01', 'cause' => 'Fire', 'description' => 'Burnt', 'estimate' => 1000]);
        $claim = $this->claim($policy);
        $other = $this->createInsuranceStaff($this->createInsurer('IN2'));
        Tenant::clear();
        $this->actingAs($other);

        $this->post(route('ins.reported.close', $report), ['answer' => 'No'])->assertNotFound();
        $this->put(route('ins.policies.vehicle', [$policy, $policy->items()->withoutGlobalScopes()->first()]), ['make' => 'X'])->assertNotFound();
        $this->get(route('ins.claims.refusal', $claim))->assertNotFound();
        $this->assertSame(LossReport::NEW, LossReport::withoutGlobalScopes()->sole()->status);
    }
}

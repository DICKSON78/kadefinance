<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Loan;
use App\Models\LoanClassChange;
use App\Models\LoanProvision;
use App\Models\ProvisioningRule;
use App\Services\RepaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class LoanClassTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private const REGULATOR = [['Current', 0, 1], ['Especially Mentioned', 6, 5], ['Substandard', 31, 25], ['Doubtful', 61, 50], ['Loss', 91, 100]];

    private Institution $institution;

    private Loan $loan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-01');
        $this->institution = $this->createInstitution();
        $this->institution->update(['mfi_tier' => 'Tier 2']);
        $this->loan = $this->createDisbursedLoan($this->institution); // 300,000 paid out 1 June; due 1 July, 1 August, 1 September
        $this->actingAs($this->createStaff($this->institution, 'Director'));
    }

    private function night(string $date): void
    {
        $this->travelTo($date);
        $this->artisan('portfolio:maintenance')->assertSuccessful();
    }

    /** @param  list<array{string, int|string, float|int}>  $ranges */
    private function saveRanges(array $ranges, bool $perClient = false): TestResponse
    {
        return $this->post(route('accounting.provisions.rules_store'), [
            'ranges' => array_map(fn (array $range) => ['name' => $range[0], 'from' => $range[1], 'rate' => $range[2]], $ranges), ...($perClient ? ['per_client' => '1'] : []),
        ]);
    }

    /** @return list<array{?string, string, string, int}> */
    private function story(?Loan $loan = null): array
    {
        return LoanClassChange::where('loan_id', ($loan ?? $this->loan)->id)->orderBy('id')->get()
            ->map(fn (LoanClassChange $change) => [$change->from_class, $change->to_class, $change->reason, $change->days_late])->all();
    }

    public function test_the_night_writes_down_a_change_once_and_says_why(): void
    {
        $this->night('2026-07-01');
        $this->night('2026-07-11');
        $this->night('2026-07-12');
        $service = app(RepaymentService::class);
        $service->record($this->loan->fresh(), 130000, today(), 'Cash');
        $this->night('2026-07-13');

        $this->assertSame([[null, 'Current', 'Nothing late', 0], ['Current', 'Especially Mentioned', 'Days late', 10], ['Especially Mentioned', 'Current', 'Nothing late', 0]], $this->story());
        $changes = LoanClassChange::orderBy('id')->get();
        $this->assertSame([false, true, false], $changes->pluck('is_worse')->all());
        $this->assertSame(['2026-07-11', 300000.0], [$changes[1]->changed_on->toDateString(), (float) $changes[1]->principal]);

        $this->get(route('loans.show', $this->loan))->assertOk()->assertSeeInOrder(['Class of risk', '13 Jul 2026', '11 Jul 2026', '10 days late']);
    }

    public function test_new_terms_are_written_down_with_the_person_and_keep_the_loan_watched(): void
    {
        $this->night('2026-07-11');
        $this->post(route('loans.restructure.store', $this->loan), ['type' => 'tenure_extension', 'reason' => 'Flood', 'new_tenor' => 6, 'new_interest_rate' => 10])->assertSessionHasNoErrors();
        $this->night('2026-07-12');

        $this->assertSame(['Especially Mentioned', 'Substandard', 'New terms', 10], $this->story()[1]);
        $this->assertCount(2, $this->story());
        $this->assertSame(auth()->id(), LoanClassChange::latest('id')->value('created_by'));
    }

    public function test_stricter_ranges_of_the_institution_are_used_by_the_night_provisions_and_the_return(): void
    {
        $this->saveRanges([['Good', 0, 2], ['Watch', 4, 10], ['Substandard', 8, 40], ['Loss', 61, 100]])->assertSessionHasNoErrors();
        $this->night('2026-07-11');

        $this->assertSame('Substandard', $this->loan->fresh()->classification);
        $this->post(route('accounting.provisions.calculate'))->assertSessionHasNoErrors();
        $this->assertSame(120000.0, (float) session('provision_preview')['total_provision']);
        $return = $this->get(route('compliance.classification'))->assertOk()->viewData('return');
        $this->assertSame(['Good', 'Watch', 'Substandard', 'Loss', 'TOTAL'], array_column($return['rows'], 0));
        $this->assertSame(300000.0, $return['npl']);
        $this->assertSame([[0, 3], [4, 7], [8, 60], [61, null]], ProvisioningRule::where('is_active', true)->orderBy('min_par_days')->get()->map(fn ($rule) => [$rule->min_par_days, $rule->max_par_days])->all());
    }

    /** @return array<string, array{list<array{string, int, float|int}>, string}> */
    public static function refusedRanges(): array
    {
        $with = fn (int $place, array $range) => array_replace(self::REGULATOR, [$place => $range]);

        return [
            'does not start at day 0' => [$with(0, ['Current', 1, 1]), 'has to start at day 0'],
            'same first day' => [$with(2, ['Substandard', 6, 25]), 'has to start later than'],
            'same name' => [$with(1, ['current', 6, 5]), 'the same name'],
            'lower percentage when later' => [$with(4, ['Loss', 91, 40]), 'cannot have a lower percentage'],
            'less than the regulator asks' => [$with(2, ['Substandard', 31, 20]), '31 days late needs at least 25%'],
            'starts later than the regulator allows' => [$with(4, ['Loss', 120, 100]), '91 days late needs at least 100%'],
            'non-performing too late' => [[['Current', 0, 100], ['Substandard', 40, 100]], 'has to start by day 31'],
        ];
    }

    /** @param  list<array{string, int, float|int}>  $ranges */
    #[DataProvider('refusedRanges')]
    public function test_ranges_that_leave_out_days_or_are_milder_than_the_regulator_are_refused(array $ranges, string $says): void
    {
        $this->saveRanges($ranges)->assertSessionHasErrors('ranges');

        $this->assertStringContainsString($says, session('errors')->first('ranges'));
        $this->assertSame(0, ProvisioningRule::count());
    }

    public function test_changed_ranges_keep_the_old_ones_for_provisions_already_posted(): void
    {
        $this->post(route('accounting.provisions.post'))->assertSessionHasNoErrors();
        $this->assertSame(5, ProvisioningRule::count());
        $old = LoanProvision::sole()->provisioning_rule_id;

        $this->saveRanges(array_replace(self::REGULATOR, [0 => ['Current', 0, 3]]))->assertSessionHasNoErrors();

        $this->assertSame([$old, 1.0, false], [LoanProvision::sole()->provisioning_rule_id, (float) ProvisioningRule::find($old)->provision_percentage, ProvisioningRule::find($old)->is_active]);
        $this->assertSame(5, ProvisioningRule::where('is_active', true)->count());
        $this->assertSame(6, ProvisioningRule::count());
        $this->get(route('accounting.provisions'))->assertOk()->assertSee('Earlier ranges (1)')->assertSee('Lowest allowed');
    }

    public function test_all_loans_of_a_client_can_take_the_worst_class(): void
    {
        $paid = $this->createDisbursedLoan($this->institution, ['client_id' => $this->loan->client_id, 'product_id' => $this->loan->product_id]);
        app(RepaymentService::class)->record($paid, 130000, today(), 'Cash');
        $stranger = $this->createDisbursedLoan($this->institution, ['product_id' => $this->loan->product_id]);
        app(RepaymentService::class)->record($stranger, 130000, today(), 'Cash');

        $this->night('2026-07-11');
        $this->assertSame(['Especially Mentioned', 'Current'], [$this->loan->fresh()->classification, $paid->fresh()->classification]);

        $this->saveRanges(self::REGULATOR, perClient: true)->assertSessionHasNoErrors();
        $this->night('2026-07-12');
        $this->night('2026-07-13');

        $this->assertSame(['Especially Mentioned', 'Current'], [$paid->fresh()->classification, $stranger->fresh()->classification]);
        $this->assertSame([[null, 'Current', 'Nothing late', 0], ['Current', 'Especially Mentioned', 'Another loan of the client', 0]], $this->story($paid));
        $return = $this->get(route('compliance.classification'))->viewData('return');
        $this->assertSame([1, 2], [$return['rows'][0][1], $return['rows'][1][1]]);
    }

    public function test_the_report_follows_the_principal_from_class_to_class(): void
    {
        $paidOff = $this->createDisbursedLoan($this->institution, ['product_id' => $this->loan->product_id]);
        $service = app(RepaymentService::class);
        $this->night('2026-07-05');
        $service->record($paidOff->fresh(), $service->payoffAmount($paidOff->fresh(), today()), today(), 'Cash');
        $this->night('2026-08-05');

        $response = $this->get(route('reports.loan_classes', ['from' => '2026-07-02', 'to' => '2026-08-05']))->assertOk()->assertSee($this->loan->loan_no);
        $moves = $response->viewData('moves');
        $this->assertSame([600000.0, 300000.0], [$moves['start'], $moves['end']]);
        $this->assertSame(['Current', 600000.0, 300000.0, 300000.0, 0.0], [$moves['rows'][0]['class'], $moves['rows'][0]['start'], $moves['rows'][0]['to'][2], $moves['rows'][0]['paid'], $moves['rows'][0]['off']]);
        $this->assertSame([1, 0, 0.0, 300000.0], [$moves['worse']['loans'], $moves['better']['loans'], $moves['badStart'], $moves['badEnd']]);

        $this->assertCount(1, $this->get(route('reports.loan_classes', ['from' => '2026-07-02', 'to' => '2026-08-05', 'way' => 'worse']))->viewData('changes'));
        $csv = $this->get(route('reports.loan_classes', ['from' => '2026-07-02', 'to' => '2026-08-05', 'view' => 'csv']))->assertOk()->streamedContent();
        $this->assertStringContainsString($this->loan->loan_no, $csv);
        $this->assertStringContainsString('Current,Substandard,35,300000', $csv);
    }

    public function test_changes_of_another_institution_are_not_shown(): void
    {
        $this->night('2026-07-11');
        $other = $this->createInstitution('OTH');
        $this->actingAs($this->createStaff($other, 'Director'));
        app()->forgetScopedInstances();

        $response = $this->get(route('reports.loan_classes', ['from' => '2026-07-01', 'to' => '2026-07-11']))->assertOk();
        $this->assertCount(0, $response->viewData('changes'));
        $this->assertSame(0.0, $response->viewData('moves')['end']);
    }

    public function test_a_loan_officer_cannot_change_the_ranges(): void
    {
        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'));

        $this->saveRanges(self::REGULATOR)->assertForbidden();
    }
}

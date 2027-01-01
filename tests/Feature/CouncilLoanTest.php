<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Group;
use App\Models\Institution;
use App\Models\VicobaLoan;
use App\Models\VicobaLoanRepayment;
use App\Services\GroupReadiness;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class CouncilLoanTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private const PROFILE = [
        'category' => 'women', 'council' => 'Kinondoni', 'registration_no' => 'R-1', 'tin' => '100-200-300',
        'bank_name' => 'NMB', 'bank_account_no' => '2241', 'constitution' => true, 'activity' => 'Soap making',
        'loan_purpose' => 'Buy a mixer', 'amount_requested' => 600000, 'owes_council' => false,
    ];

    /** Five members who meet everything, unless told otherwise. */
    private function createGroup(Institution $institution, array $profile = [], array $member = [], int $members = 5): Group
    {
        $group = Group::create([
            'name' => 'Umoja '.$institution->code, 'code' => 'VG-'.$institution->code, 'institution_id' => $institution->id,
            'is_vicoba' => true, 'is_active' => true, 'cycle_status' => 'Active', 'cycle_number' => 1,
            'council_profile' => array_merge(self::PROFILE, $profile),
        ]);

        foreach (range(1, $members) as $number) {
            $client = Client::create([
                'client_no' => "C-{$institution->code}-{$number}", 'first_name' => 'Member', 'last_name' => (string) $number,
                'gender' => 'Female', 'phone' => '0712000'.$number, 'date_of_birth' => today()->subYears(30), 'id_type' => 'NIDA', 'id_number' => "ID{$number}",
                'has_disability' => false, 'is_formally_employed' => false, 'institution_id' => $institution->id, 'is_active' => true,
                ...($number === 1 ? $member : []),
            ]);
            $group->members()->attach($client->id, [
                'role' => ['Chairperson', 'Secretary', 'Treasurer'][$number - 1] ?? 'Member',
                'member_no' => "M{$number}", 'share_capital' => 0, 'social_fund' => 0, 'joined_at' => today(), 'institution_id' => $institution->id,
            ]);
        }

        return $group;
    }

    private function state(Group $group, string $label): string
    {
        return collect(app(GroupReadiness::class)->assess($group->refresh())['requirements'])->firstWhere('label', $label)['state'];
    }

    public function test_group_that_meets_every_requirement_is_ready(): void
    {
        $assessment = app(GroupReadiness::class)->assess($this->createGroup($this->createInstitution()));

        $this->assertSame('ready', $assessment['status']);
        $this->assertSame(count($assessment['requirements']), $assessment['met']);
    }

    /** @return array<string, array{array<string, mixed>, array<string, mixed>, string, string, string}> */
    public static function shortfalls(): array
    {
        return [
            'employed member' => [[], ['is_formally_employed' => true], 'Members are not in formal employment', 'not_met', 'not_yet'],
            'employment never asked' => [[], ['is_formally_employed' => null], 'Members are not in formal employment', 'missing', 'incomplete'],
            'member without an ID' => [[], ['id_number' => null], 'Identity number for every member', 'missing', 'incomplete'],
            'man in a women group' => [[], ['gender' => 'Male'], 'Members are women', 'review', 'ready'],
            'youth aged 45' => [['category' => 'youth'], ['date_of_birth' => '-45 years'], 'Members are aged 18 to 45', 'met', 'ready'],
            'youth aged 46' => [['category' => 'youth'], ['date_of_birth' => '-46 years'], 'Members are aged 18 to 45', 'not_met', 'not_yet'],
            'youth without a birth date' => [['category' => 'youth'], ['date_of_birth' => null], 'Members are aged 18 to 45', 'missing', 'incomplete'],
            'disability never asked' => [['category' => 'disability'], ['has_disability' => null], 'Members are persons with disabilities', 'missing', 'incomplete'],
            'no category' => [['category' => null], [], 'Group category chosen', 'missing', 'incomplete'],
            'earlier council loan unpaid' => [['owes_council' => true], [], 'No unpaid council loan', 'not_met', 'not_yet'],
            'council debt never asked' => [['owes_council' => null], [], 'No unpaid council loan', 'missing', 'incomplete'],
            'bank without an account number' => [['bank_account_no' => null], [], 'Group bank account', 'missing', 'incomplete'],
        ];
    }

    #[DataProvider('shortfalls')]
    public function test_shortfall_decides_the_status(array $profile, array $member, string $label, string $state, string $status): void
    {
        if (is_string($member['date_of_birth'] ?? null)) {
            $member['date_of_birth'] = today()->modify($member['date_of_birth']);
        }
        $group = $this->createGroup($this->createInstitution(), $profile, $member);

        $this->assertSame($state, $this->state($group, $label));
        $this->assertSame($status, app(GroupReadiness::class)->assess($group)['status']);
    }

    public function test_institution_sets_the_limits_its_council_uses(): void
    {
        $institution = $this->createInstitution();
        $group = $this->createGroup($institution, ['category' => 'youth'], ['date_of_birth' => today()->subYears(40)], members: 4);
        $this->assertSame('not_met', $this->state($group, 'Enough members'));

        $this->actingAs($this->createStaff($institution, 'Director'))
            ->post(route('vicoba.council.limits'), ['min_members' => 4, 'youth_max_age' => 39])->assertSessionHasNoErrors();

        $this->assertSame('met', $this->state($group, 'Enough members'));
        $this->assertSame('not_met', $this->state($group, 'Members are aged 18 to 39'));
        $this->assertSame(5, app(GroupReadiness::class)->limits($this->createInstitution('OTH')->id)['min_members']);
    }

    public function test_two_persons_with_disabilities_are_enough(): void
    {
        $profile = ['category' => 'disability'];
        $group = $this->createGroup($this->createInstitution(), $profile, members: 2);

        $this->assertSame('met', $this->state($group, 'Enough members'));
        $group->update(['council_profile' => ['category' => 'women'] + self::PROFILE]);
        $this->assertSame('not_met', $this->state($group, 'Enough members'));
    }

    public function test_a_group_is_measured_by_how_often_it_agreed_to_meet(): void
    {
        $group = $this->createGroup($this->createInstitution());
        $group->update(['vicoba_config' => ['meeting_every' => 'month']]);
        foreach ([95, 65, 35, 5] as $at => $ago) {
            $group->meetings()->create(['institution_id' => $group->institution_id, 'meeting_no' => 'M-'.$at, 'meeting_date' => today()->subDays($ago), 'status' => 'Closed', 'cycle_number' => 1]);
        }

        $measure = collect(app(GroupReadiness::class)->assess($group->refresh())['performance'])->firstWhere('label', 'Meets every month');
        $this->assertSame(['good', '100%'], [$measure['grade'], $measure['value']]);
    }

    public function test_results_come_from_meetings_and_internal_loans(): void
    {
        $group = $this->createGroup($this->createInstitution());
        $member = $group->vicobaMembers()->first();
        foreach (range(0, 11) as $week) {
            $group->meetings()->create([
                'institution_id' => $group->institution_id, 'meeting_no' => "M{$week}", 'meeting_date' => today()->subWeeks($week), 'status' => 'Closed',
                'shares_collected' => 25000, 'social_fund_collected' => 0, 'fines_collected' => 0, 'loan_repayments_collected' => 0, 'loans_disbursed' => 0, 'cash_in' => 25000, 'cash_out' => 0,
            ]);
        }
        $group->meetings()->first()->items()->create(['institution_id' => $group->institution_id, 'member_id' => $member->id, 'client_id' => $member->client_id, 'shares' => 5, 'share_amount' => 25000, 'social_fund' => 0, 'fine' => 0, 'loan_repayment' => 0, 'loan_disbursed' => 0]);
        $loan = VicobaLoan::create([
            'institution_id' => $group->institution_id, 'group_id' => $group->id, 'member_id' => $member->id, 'client_id' => $member->client_id, 'loan_no' => 'VL-1',
            'principal' => 100000, 'interest_rate' => 0, 'interest_amount' => 0, 'total_payable' => 100000, 'balance' => 80000, 'term_weeks' => 10, 'weekly_installment' => 10000,
            'status' => 'Open', 'disbursed_at' => today()->subWeeks(4), 'due_at' => today()->addWeeks(6),
        ]);
        VicobaLoanRepayment::create(['institution_id' => $group->institution_id, 'group_id' => $group->id, 'loan_id' => $loan->id, 'member_id' => $member->id, 'client_id' => $member->client_id, 'amount' => 20000, 'paid_at' => today()]);

        $assessment = app(GroupReadiness::class)->assess($group);
        $results = collect($assessment['performance'])->mapWithKeys(fn (array $row) => [$row['label'] => [$row['value'], $row['grade']]]);

        $this->assertSame(['100%', 'good'], $results['Meets every week']);
        $this->assertSame(['20%', 'weak'], $results['Members who save']);
        $this->assertSame(['—', 'none'], $results['Savings keep up']);
        $this->assertSame(['50%', 'weak'], $results['Members repay the group']);
        $this->assertSame(['3 of 3', 'good'], $results['Leaders in place']);
        // 300,000 over 77 days.
        $this->assertEqualsWithDelta(300000 / (77 / 30), $assessment['savings']['monthly'], 0.01);
        $this->assertSame(6, $assessment['savings']['months']);
    }

    public function test_director_records_the_details_and_answers(): void
    {
        $institution = $this->createInstitution();
        $group = $this->createGroup($institution, ['constitution' => null], ['is_formally_employed' => null]);
        $client = $group->members()->first();
        $outsider = $this->createClient($institution);
        $this->actingAs($this->createStaff($institution, 'Director'));

        $this->put(route('vicoba.council.update', $group), [...self::PROFILE, 'constitution' => '1', 'owes_council' => '0'])->assertSessionHasNoErrors();
        $this->put(route('vicoba.council.members', $group), ['members' => [
            $client->id => ['has_disability' => '', 'is_formally_employed' => '0'],
            $outsider->id => ['has_disability' => '1', 'is_formally_employed' => '1'],
        ]])->assertSessionHasNoErrors();

        $this->assertFalse($group->fresh()->council_profile['owes_council']);
        $this->assertFalse($client->fresh()->is_formally_employed);
        $this->assertNull($client->fresh()->has_disability);
        $this->assertNull($outsider->fresh()->is_formally_employed);
        $this->assertSame('ready', app(GroupReadiness::class)->assess($group->fresh())['status']);
    }

    public function test_report_and_list_open_for_the_council(): void
    {
        $institution = $this->createInstitution();
        $group = $this->createGroup($institution, ['council' => '=HYPERLINK("x")']);
        $this->createGroup($this->createInstitution('OTH'));
        $this->actingAs($this->createStaff($institution, 'Director'));

        $this->get(route('vicoba.council.show', $group))->assertOk()->assertSee('Local Government Finances Act');
        $this->assertStringStartsWith('%PDF', $this->get(route('vicoba.council.show', [$group, 'view' => 'pdf']))->assertHeader('Content-Type', 'application/pdf')->getContent());
        $csv = $this->get(route('vicoba.council.index', ['view' => 'csv']))->streamedContent();
        $this->assertStringContainsString('Umoja TST', $csv);
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringNotContainsString('Umoja OTH', $csv);
    }

    public function test_other_institutions_and_roles_are_kept_out(): void
    {
        $institution = $this->createInstitution();
        $group = $this->createGroup($institution);

        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));
        $this->get(route('vicoba.council.show', $group))->assertNotFound();
        $this->put(route('vicoba.council.update', $group), ['council' => 'X'])->assertNotFound();

        Tenant::clear();
        $this->actingAs($this->createStaff($institution, 'Cashier'))->get(route('vicoba.council.show', $group))->assertForbidden();
    }

    public function test_renaming_a_group_keeps_its_rules(): void
    {
        $institution = $this->createInstitution();
        $group = $this->createGroup($institution);
        $group->update(['vicoba_config' => ['share_value' => 5000, 'interest_rate' => 7]]);

        $this->actingAs($this->createStaff($institution, 'Director'))
            ->put(route('vicoba.update', $group), ['name' => 'New name', 'description' => ''])->assertSessionHasNoErrors();

        $this->assertSame('New name', $group->fresh()->name);
        $this->assertEquals(5000, $group->fresh()->config['share_value']);
        $this->assertEquals(7, $group->fresh()->config['interest_rate']);
    }
}

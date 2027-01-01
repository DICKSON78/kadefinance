<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Coa;
use App\Models\Group;
use App\Models\Institution;
use App\Models\JournalEntryLine;
use App\Models\User;
use App\Models\VicobaFundLedger;
use App\Models\VicobaLoan;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class VicobaLoanManagementTest extends TestCase
{
    use RefreshDatabase;

    private function makeGroup(array $members): Group
    {
        $institution = Institution::create(['name' => 'VIC MFI', 'code' => 'VCM', 'is_active' => true]);
        $user = User::create([
            'name' => 'VIC Admin', 'username' => 'vic-admin', 'email' => 'vic@test.co.tz',
            'password' => bcrypt('password'), 'account_type' => 'Director', 'institution_id' => $institution->id, 'is_active' => true,
        ]);
        $this->actingAs($user);

        $group = Group::create([
            'name' => 'Usalama VICOBA', 'code' => 'VG-001', 'description' => 'test',
            'institution_id' => $institution->id, 'is_vicoba' => true, 'is_active' => true,
            'loan_fund' => 6000, 'social_fund' => 500,
            'vicoba_config' => ['share_value' => 1000, 'cycle_months' => 18, 'cycle_weeks' => 52, 'interest_rate' => 10, 'fine_amount' => 500, 'max_loan_multiple' => 3],
            'cycle_number' => 1, 'cycle_status' => 'Active', 'cycle_started_at' => '2026-09-01',
        ]);

        Coa::create(['code' => '1000', 'name' => 'Cash in Hand', 'type' => 'Asset', 'normal_balance' => 'Debit', 'institution_id' => $institution->id]);
        Coa::create(['code' => '1500', 'name' => 'Loans Portfolio', 'type' => 'Asset', 'normal_balance' => 'Debit', 'institution_id' => $institution->id]);
        Coa::create(['code' => '3000', 'name' => 'Share Capital', 'type' => 'Equity', 'normal_balance' => 'Credit', 'institution_id' => $institution->id]);

        foreach ($members as $i => $shares) {
            $client = Client::create([
                'client_no' => 'CUS-VCM-'.str_pad((string) $i + 1, 4, '0', STR_PAD_LEFT),
                'first_name' => 'Member', 'last_name' => (string) ($i + 1),
                'gender' => 'Male', 'phone' => '+255700000'.str_pad((string) $i + 1, 3, '0', STR_PAD_LEFT),
                'institution_id' => $institution->id, 'is_active' => true,
            ]);
            $group->members()->attach($client->id, [
                'role' => 'Member',
                'member_no' => 'MB-001-'.str_pad((string) $i + 1, 2, '0', STR_PAD_LEFT),
                'share_capital' => $shares,
                'social_fund' => 100,
                'joined_at' => today(),
                'institution_id' => $institution->id,
            ]);
        }

        return $group;
    }

    private function pivotId(Group $group, int $index): int
    {
        return (int) $group->members()->withPivot('id')->get()[$index]->pivot->id;
    }

    /** One meeting a day, in the order they are held. */
    private function meetingPost(Group $group, array $items, array $extra = [])
    {
        return $this->post(route('vicoba.meeting.store', $group->id), array_merge([
            'meeting_date' => CarbonImmutable::parse('2026-09-24')->addDays($group->meetings()->count())->toDateString(),
            'items' => $items,
        ], $extra));
    }

    public function test_loan_account_created_on_disbursement_with_interest_and_installment(): void
    {
        $group = $this->makeGroup([4000, 2000]);
        $pid = $this->pivotId($group, 0);

        $r = $this->meetingPost($group, [$pid => ['shares' => 1, 'social_fund' => 1000, 'fine' => 0, 'loan_repayment' => 0, 'loan_disbursed' => 5000]]);
        $r->assertStatus(302);

        $this->assertDatabaseHas('vicoba_loans', [
            'group_id' => $group->id, 'member_id' => $pid, 'principal' => '5000.00', 'status' => 'Open',
        ]);

        $loan = VicobaLoan::where('member_id', $pid)->first();
        $this->assertEquals('500.00', $loan->interest_amount);
        $this->assertEquals('5500.00', $loan->total_payable);
        $this->assertEquals('5500.00', $loan->balance);
        $this->assertEquals(52, $loan->term_weeks);
        $this->assertEquals('105.77', $loan->weekly_installment);

        $this->assertDatabaseHas('vicoba_fund_ledger', [
            'group_id' => $group->id, 'type' => 'Loan_Given', 'direction' => 'out', 'amount' => '5000.00',
        ]);

        $this->assertEquals('2000.00', (string) $group->fresh()->loan_fund);
    }

    public function test_repayment_reduces_loan_balance_and_closes_when_paid(): void
    {
        $group = $this->makeGroup([4000, 2000]);
        $pid = $this->pivotId($group, 0);

        $this->meetingPost($group, [$pid => ['shares' => 1, 'social_fund' => 0, 'fine' => 0, 'loan_repayment' => 0, 'loan_disbursed' => 3000]])->assertStatus(302);

        $this->meetingPost($group, [$pid => ['shares' => 0, 'social_fund' => 0, 'fine' => 0, 'loan_repayment' => 3000, 'loan_disbursed' => 0]])->assertStatus(302);
        $this->meetingPost($group, [$pid => ['shares' => 0, 'social_fund' => 0, 'fine' => 0, 'loan_repayment' => 300, 'loan_disbursed' => 0]])->assertStatus(302);

        $loan = VicobaLoan::where('member_id', $pid)->first();
        $this->assertSame('Closed', $loan->fresh()->status);
        $this->assertEquals('0.00', $loan->fresh()->balance);
        $this->assertDatabaseHas('vicoba_fund_ledger', [
            'group_id' => $group->id, 'type' => 'Loan_Returned', 'amount' => '3000.00',
        ]);
    }

    public function test_repayments_apply_fifo_across_multiple_open_loans(): void
    {
        $group = $this->makeGroup([4000, 2000]);
        $pid = $this->pivotId($group, 0);

        $this->meetingPost($group, [$pid => ['shares' => 1, 'social_fund' => 0, 'fine' => 0, 'loan_repayment' => 0, 'loan_disbursed' => 3000]])->assertStatus(302);
        $this->meetingPost($group, [$pid => ['shares' => 0, 'social_fund' => 0, 'fine' => 0, 'loan_repayment' => 0, 'loan_disbursed' => 2000]])->assertStatus(302);

        $this->meetingPost($group, [$pid => ['shares' => 0, 'social_fund' => 0, 'fine' => 0, 'loan_repayment' => 4000, 'loan_disbursed' => 0]])->assertStatus(302);

        $loans = VicobaLoan::where('member_id', $pid)->orderBy('id')->get();
        $this->assertSame('Closed', $loans[0]->fresh()->status);
        $this->assertEquals('1500.00', $loans[1]->fresh()->balance);
    }

    public function test_disbursement_over_share_ceiling_is_rejected(): void
    {
        $group = $this->makeGroup([4000, 2000]);
        $pid = $this->pivotId($group, 0);

        $r = $this->meetingPost($group, [$pid => ['shares' => 0, 'social_fund' => 0, 'fine' => 0, 'loan_repayment' => 0, 'loan_disbursed' => 13000]]);

        $r->assertSessionHasErrors('items');
        $this->assertDatabaseMissing('vicoba_loans', ['group_id' => $group->id]);
        $this->assertEquals('6000.00', (string) $group->fresh()->loan_fund);
    }

    public function test_auto_fine_applied_for_absent_members(): void
    {
        $group = $this->makeGroup([4000, 2000]);
        $pid = $this->pivotId($group, 0);
        $absentId = $this->pivotId($group, 1);

        $r = $this->meetingPost($group, [$pid => ['shares' => 1, 'social_fund' => 1000, 'fine' => 0, 'loan_repayment' => 0, 'loan_disbursed' => 0]], ['auto_fine_absent' => '1']);

        $r->assertStatus(302);

        $this->assertDatabaseHas('vicoba_fines', ['group_id' => $group->id, 'member_id' => $absentId, 'amount' => '500.00', 'paid' => 0, 'status' => 'Open']);
        $this->assertDatabaseHas('vicoba_attendances', ['member_id' => $absentId, 'status' => 'Absent']);
        // A fine is owed, not received: no money came in for it.
        $this->assertDatabaseMissing('vicoba_fund_ledger', ['group_id' => $group->id, 'type' => 'Fine']);
        $this->assertEquals(500 + 1000, (float) $group->fresh()->social_fund);
    }

    public function test_other_money_in_and_out_updates_ledger_and_balance(): void
    {
        $group = $this->makeGroup([4000, 2000]);
        $money = ['group_id' => $group->id, 'day' => today()->toDateString(), 'note' => 'top-up'];

        $this->post(route('vicoba.money.store'), $money + ['fund' => 'loan_fund', 'direction' => 'in', 'category' => 'Grant or gift', 'amount' => 1000])->assertSessionHasNoErrors();
        $this->assertEquals('7000.00', (string) $group->fresh()->loan_fund);
        $this->assertDatabaseHas('vicoba_fund_ledger', ['group_id' => $group->id, 'type' => 'Adjustment', 'direction' => 'in', 'amount' => '1000.00']);

        $this->post(route('vicoba.money.store'), $money + ['fund' => 'social_fund', 'direction' => 'out', 'category' => 'Transport', 'amount' => 5000])->assertSessionHasErrors('general');
        $this->assertEquals('500.00', (string) $group->fresh()->social_fund);
    }

    public function test_help_from_the_social_fund_leaves_what_the_member_paid_in(): void
    {
        $group = $this->makeGroup([4000, 2000]);

        $this->post(route('vicoba.social.help'), ['member_id' => $this->pivotId($group, 0), 'amount' => 100, 'reason' => 'Sickness', 'day' => today()->toDateString()])->assertSessionHasNoErrors();

        $this->assertEquals('400.00', (string) $group->fresh()->social_fund);
        $this->assertDatabaseHas('vicoba_fund_ledger', ['group_id' => $group->id, 'type' => 'Social_Fund_Out', 'direction' => 'out', 'amount' => '100.00']);
    }

    public function test_member_update_changes_role_and_status(): void
    {
        $group = $this->makeGroup([4000, 2000]);
        $pid = $this->pivotId($group, 0);

        $this->patch(route('vicoba.member.update', [$group->id, $pid]), ['role' => 'Treasurer'])->assertStatus(302);
        $this->assertSame('Treasurer', $group->members()->withPivot('role')->find($group->members()->first()->id)->pivot->role);

        $this->patch(route('vicoba.member.update', [$group->id, $pid]), ['is_active' => '0'])->assertSessionHasErrors('general');
        $group->vicobaMembers()->whereKey($pid)->update(['share_capital' => 0]);
        $this->patch(route('vicoba.member.update', [$group->id, $pid]), ['is_active' => '0'])->assertSessionHasNoErrors();
        $this->assertFalse((bool) $group->members()->withPivot('is_active')->get()[0]->pivot->is_active);
    }

    public function test_group_settings_update_saves_new_rules(): void
    {
        $group = $this->makeGroup([0, 0]);

        $this->put(route('vicoba.update', $group->id), [
            'name' => $group->name, 'description' => 'new desc', 'branch_id' => '', 'center_id' => '',
            'share_value' => 1500, 'social_fund_amount' => 500, 'fine_amount' => 750,
            'max_loan_multiple' => 4, 'interest_rate' => 12, 'cycle_months' => 6, 'cycle_weeks' => 26, 'meeting_day' => 'Sunday',
        ])->assertStatus(302);

        $config = $group->fresh()->config;
        $this->assertEquals(1500, $config['share_value']);
        $this->assertEquals(26, $config['cycle_weeks']);
        $this->assertEquals(12, $config['interest_rate']);
        $this->assertEquals(4, $config['max_loan_multiple']);
    }

    public function test_the_value_of_a_share_stays_while_members_hold_shares(): void
    {
        $group = $this->makeGroup([4000, 2000]);

        $this->put(route('vicoba.update', $group), ['name' => $group->name, 'share_value' => 1500, 'social_fund_amount' => 500])->assertSessionHasErrors('share_value');
        $this->assertEquals(1000, $group->fresh()->config['share_value']);
    }

    public function test_cycle_report_renders_and_pdf_available(): void
    {
        $group = $this->makeGroup([4000, 2000]);
        $pid = $this->pivotId($group, 0);
        $this->meetingPost($group, [$pid => ['shares' => 1, 'social_fund' => 1000, 'fine' => 0, 'loan_repayment' => 0, 'loan_disbursed' => 3000]])->assertStatus(302);

        $this->get(route('vicoba.reports', $group->id))
            ->assertStatus(200)
            ->assertSee($group->code);

        $this->get(route('vicoba.reports', [$group->id, 'view' => 'pdf']))
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_fund_ledger_pages_long_lists_but_prints_and_exports_everything(): void
    {
        $group = $this->makeGroup([4000]);

        foreach (range(1, 30) as $i) {
            VicobaFundLedger::create([
                'institution_id' => $group->institution_id, 'group_id' => $group->id,
                'type' => 'Social_Fund', 'direction' => 'in', 'amount' => 100, 'note' => "Entry-{$i}-end",
            ]);
        }

        $this->get(route('vicoba.fund', $group->id))
            ->assertOk()
            ->assertSee('Entry-30-end')
            ->assertDontSee('Entry-5-end')
            ->assertSee('TZS 3,000.00');

        $this->get(route('vicoba.fund', [$group->id, 'view' => 'print']))
            ->assertOk()
            ->assertSee('Entry-1-end');

        $csv = $this->get(route('vicoba.fund', [$group->id, 'view' => 'csv']))->assertOk();
        $this->assertSame(30, substr_count($csv->baseResponse instanceof StreamedResponse ? $csv->streamedContent() : $csv->getContent(), 'Social Fund'));
    }

    public function test_a_member_cannot_borrow_past_the_ceiling_by_taking_two_loans(): void
    {
        $group = $this->makeGroup([1000]);
        $id = $this->pivotId($group, 0);

        $this->meetingPost($group, [$id => ['loan_disbursed' => 2000]])->assertSessionHasNoErrors();
        // 2,200 is owed; the ceiling is 3,000.
        $this->meetingPost($group, [$id => ['loan_disbursed' => 1000]])->assertSessionHasErrors('items');
        $this->meetingPost($group, [$id => ['loan_disbursed' => 1000, 'loan_repayment' => 500]])->assertSessionHasNoErrors();
        $this->assertSame(2, VicobaLoan::count());
    }

    public function test_a_repayment_above_what_is_owed_is_refused(): void
    {
        $group = $this->makeGroup([1000]);

        $this->meetingPost($group, [$this->pivotId($group, 0) => ['loan_repayment' => 500]])->assertSessionHasErrors('items');
        $this->assertEquals(6000, $group->fresh()->loan_fund);
    }

    public function test_shares_bought_today_can_be_lent_today_but_not_in_a_closed_cycle_or_the_future(): void
    {
        $group = $this->makeGroup([1000, 4000]);
        $group->update(['loan_fund' => 0]);
        $items = [$this->pivotId($group, 0) => ['shares' => 5], $this->pivotId($group, 1) => ['loan_disbursed' => 5000]];

        $this->meetingPost($group, $items, ['meeting_date' => today()->addDay()->toDateString()])->assertSessionHasErrors('meeting_date');
        $this->meetingPost($group, $items)->assertSessionHasNoErrors();
        $this->assertEquals(0, $group->fresh()->loan_fund);

        $group->update(['cycle_status' => 'ShareOut']);
        $this->meetingPost($group, [$this->pivotId($group, 0) => ['shares' => 1]])->assertSessionHasErrors('items');
    }

    public function test_the_latest_meeting_can_be_taken_back(): void
    {
        $group = $this->makeGroup([1000, 2000]);
        [$first, $second] = [$this->pivotId($group, 0), $this->pivotId($group, 1)];
        $this->meetingPost($group, [$first => ['loan_disbursed' => 2000]])->assertSessionHasNoErrors();
        $before = [$group->fresh()->only('loan_fund', 'social_fund'), $group->vicobaMembers()->orderBy('id')->get()->map->only('share_capital', 'social_fund')->all()];

        $this->meetingPost($group, [$first => ['loan_repayment' => 2200, 'shares' => 2, 'social_fund' => 100], $second => ['loan_disbursed' => 3000, 'fine' => 500]])->assertSessionHasNoErrors();
        [$old, $latest] = $group->meetings()->orderBy('id')->get()->all();

        $this->post(route('vicoba.meeting.reverse', $old), ['reversal_reason' => 'Wrong member'])->assertSessionHasErrors('general');
        $this->post(route('vicoba.meeting.reverse', $latest), ['reversal_reason' => 'Wrong member'])->assertSessionHasNoErrors();

        $this->assertEquals($before, [$group->fresh()->only('loan_fund', 'social_fund'), $group->vicobaMembers()->orderBy('id')->get()->map->only('share_capital', 'social_fund')->all()]);
        $loan = VicobaLoan::sole();
        $this->assertEquals([2200, 'Open'], [$loan->balance, $loan->status]);
        $this->assertEquals(0, JournalEntryLine::whereHas('journal', fn ($journal) => $journal->whereIn('reference_type', ['vicoba_meeting', 'vicoba_meeting_reversal'])->where('reference_id', $latest->id))
            ->whereHas('coa', fn ($account) => $account->where('code', '1521'))->sum(DB::raw('debit - credit')));
        $this->get(route('vicoba.show', $group))->assertOk();
        $this->meetingPost($group, [$first => ['shares' => 1]])->assertSessionHasNoErrors();
    }
}

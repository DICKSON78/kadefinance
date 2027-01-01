<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\Institution;
use App\Models\JournalEntryLine;
use App\Models\VicobaAttendance;
use App\Models\VicobaFine;
use App\Models\VicobaLoan;
use App\Models\VicobaLoanRequest;
use App\Models\VicobaMeeting;
use App\Models\VicobaMember;
use App\Models\VicobaShareOut;
use App\Models\VicobaTerm;
use App\Services\VicobaReports;
use App\Support\Tenant;
use App\Support\VicobaRules;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class VicobaCompleteTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private Group $group;

    /** @var list<VicobaMember> */
    private array $members;

    protected function setUp(): void
    {
        parent::setUp();
        $this->institution = $this->createInstitution();
        $this->actingAs($this->createStaff($this->institution, 'Director'));
        $this->group = VicobaRules::newGroup($this->institution->id, 'Umoja', ['share_value' => 1000, 'max_shares' => 10, 'interest_rate' => 10]);
        $this->members = array_map(fn () => VicobaRules::join($this->group, $this->createClient($this->institution)), [1, 2, 3]);
    }

    /**
     * A group meets once a day, so a second meeting is held the day after.
     *
     * @param  array<int, array<string, mixed>>  $rows  By the order of the members.
     */
    private function meet(array $rows, array $more = []): VicobaMeeting
    {
        if (VicobaMeeting::whereDate('meeting_date', today())->exists()) {
            $this->travel(1)->days();
        }
        $this->post(route('vicoba.meeting.store', $this->group), ['meeting_date' => today()->toDateString(), 'items' => $this->items($rows), ...$more])->assertSessionHasNoErrors()->assertRedirect();

        return VicobaMeeting::latest('id')->first();
    }

    /** @return array<int, array<string, mixed>> */
    private function items(array $rows): array
    {
        return collect($rows)->mapWithKeys(fn (array $row, int $at) => [$this->members[$at]->id => $row])->all();
    }

    private function account(string $code): float
    {
        $lines = JournalEntryLine::whereHas('coa', fn ($query) => $query->where('code', $code))->get();

        return round((float) $lines->sum('debit') - (float) $lines->sum('credit'), 2);
    }

    /** What the group says it has must be what the books say, wherever the money is kept. */
    private function assertBooksAgree(): void
    {
        $group = $this->group->refresh();
        $loans = VicobaLoan::where('status', 'Open')->get();
        $principal = $loans->sum(fn (VicobaLoan $loan) => $loan->balance - ($loan->interest_amount - $loan->interest_paid));

        $this->assertEqualsWithDelta($group->box_money, $this->account('1521'), 0.01, 'Box');
        $this->assertEqualsWithDelta((float) $group->bank_money, $this->account('1522'), 0.01, 'Bank');
        $this->assertEqualsWithDelta((float) $group->mobile_money, $this->account('1523'), 0.01, 'Phone');
        $this->assertSame([0.0, 0.0, 0.0], [$this->account('1000'), $this->account('1100'), $this->account('1400')], 'The money of the institution');
        $this->assertEqualsWithDelta($principal, $this->account('1520'), 0.01, 'Loans');
        $this->assertEqualsWithDelta((float) VicobaMember::sum('share_capital'), -$this->account('2710'), 0.01, 'Shares');
        $this->assertEqualsWithDelta((float) $group->social_fund, -$this->account('2700'), 0.01, 'Social fund');
        $this->assertEqualsWithDelta((float) $group->borrowed, -$this->account('2730'), 0.01, 'Borrowed');

        // Third Schedule: what the group earned is what its fund and loans hold above shares and debts.
        $report = app(VicobaReports::class)->quarter($group, CarbonImmutable::today());
        $this->assertEqualsWithDelta((float) $group->loan_fund + $principal - (float) VicobaMember::sum('share_capital') - (float) $group->borrowed, $report['earnings']['Net earnings'][2], 0.01, 'Net earnings');
        $this->assertEqualsWithDelta($principal, $report['values']['Males'][4], 0.01, 'Loans in the report');
    }

    public function test_a_member_buys_no_more_and_no_fewer_shares_than_the_rules_say(): void
    {
        $this->post(route('vicoba.meeting.store', $this->group), ['meeting_date' => today()->toDateString(), 'items' => $this->items([['shares' => 11]])])->assertSessionHasErrors('items');
        $this->group->update(['vicoba_config' => ['min_shares' => 2] + $this->group->config]);
        $this->post(route('vicoba.meeting.store', $this->group), ['meeting_date' => today()->toDateString(), 'items' => $this->items([['shares' => 1]])])->assertSessionHasErrors('items');

        $this->assertSame(0, VicobaMeeting::count());
    }

    public function test_attendance_gives_fines_that_are_owed_until_paid_or_let_go(): void
    {
        $this->group->update(['vicoba_config' => ['fine_amount' => 500, 'late_fine' => 200] + $this->group->config]);
        $meeting = $this->meet([['shares' => 5, 'attendance' => 'Present'], ['shares' => 1, 'attendance' => 'Late'], ['attendance' => 'Absent']], ['auto_fine_absent' => '1', 'minutes' => 'Tulikubaliana', 'cash_counted' => 5000]);

        $this->assertSame(['Present', 'Late', 'Absent'], VicobaAttendance::orderBy('member_id')->pluck('status')->all());
        $this->assertSame(-1000.0, (float) $meeting->cash_difference);
        [$late, $absent] = [VicobaFine::where('member_id', $this->members[1]->id)->sole(), VicobaFine::where('member_id', $this->members[2]->id)->sole()];
        $this->assertEquals(6000, $this->group->refresh()->loan_fund);

        $this->post(route('vicoba.fines.pay', $late), ['amount' => 300, 'day' => today()->toDateString()])->assertSessionHasErrors('general');
        $this->post(route('vicoba.fines.pay', $late), ['amount' => 200, 'day' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->post(route('vicoba.fines.waive', $absent), ['reason' => 'Alikuwa mgonjwa'])->assertSessionHasNoErrors();

        $this->assertSame(['Paid', 'Waived'], [$late->refresh()->status, $absent->refresh()->status]);
        $this->assertEquals(6200, $this->group->refresh()->loan_fund);
        $this->assertBooksAgree();
    }

    public function test_a_loan_is_asked_for_agreed_to_given_and_taken_back_with_the_meeting(): void
    {
        $this->group->update(['vicoba_config' => ['loans_need_request' => true, 'guarantors_needed' => 1] + $this->group->config]);
        $this->meet([['shares' => 10], ['shares' => 10]]);
        $this->travel(1)->days();
        $loanRow = ['meeting_date' => today()->toDateString(), 'items' => $this->items([['loan_disbursed' => 9000]])];
        $this->post(route('vicoba.meeting.store', $this->group), $loanRow)->assertSessionHasErrors('items');

        $ask = ['member_id' => $this->members[0]->id, 'amount' => 9000, 'weeks' => 8, 'purpose' => 'Biashara'];
        $this->post(route('vicoba.loans.ask'), $ask + ['guarantors' => [$this->members[0]->id]])->assertSessionHasErrors('general');
        $this->post(route('vicoba.loans.ask'), $ask)->assertSessionHasNoErrors();
        $request = VicobaLoanRequest::sole();
        $this->post(route('vicoba.loans.decide', $request), ['decision' => 'Approved'])->assertSessionHasErrors('general');
        $request->update(['guarantors' => [$this->members[1]->id]]);
        $this->post(route('vicoba.loans.decide', $request), ['decision' => 'Approved'])->assertSessionHasNoErrors();
        $this->get(route('vicoba.meeting.create', $this->group))->assertOk()->assertSee('Loan of 9,000 agreed');

        $meeting = $this->meet([['loan_disbursed' => 9000]]);
        $loan = VicobaLoan::sole();
        $this->assertSame([8, 'Biashara', 'Given'], [$loan->term_weeks, $loan->purpose, $request->refresh()->status]);
        $this->assertBooksAgree();

        $this->post(route('vicoba.meeting.reverse', $meeting), ['reversal_reason' => 'Typed wrongly'])->assertSessionHasNoErrors();
        $this->assertSame([0, 'Approved'], [VicobaLoan::count(), $request->refresh()->status]);
        $this->assertBooksAgree();
    }

    public function test_a_loan_is_paid_between_meetings_gets_more_time_and_is_written_off(): void
    {
        $this->meet([['shares' => 10], ['shares' => 10]]);
        $this->meet([['loan_disbursed' => 10000]]);
        $loan = VicobaLoan::sole();

        $this->post(route('vicoba.loans.pay', $loan), ['amount' => 5500, 'day' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertEquals(500, $loan->refresh()->interest_paid);
        $this->assertBooksAgree();

        $this->post(route('vicoba.loans.time', $loan), ['weeks' => 4, 'with_interest' => 1, 'reason' => 'Mavuno yamechelewa'])->assertSessionHasNoErrors();
        $this->assertEquals([16, 6050], [$loan->refresh()->term_weeks, (float) $loan->balance]);
        $this->assertBooksAgree();

        $this->post(route('vicoba.loans.writeoff', $loan), ['reason' => 'Amehama mkoa'])->assertSessionHasNoErrors();
        $this->assertSame('Written_Off', $loan->refresh()->status);
        $this->post(route('vicoba.loans.pay', $loan), ['amount' => 100, 'day' => today()->toDateString()])->assertSessionHasErrors('general');
        $this->assertBooksAgree();
    }

    public function test_shares_are_paid_back_given_and_taken_when_a_member_leaves(): void
    {
        $this->meet([['shares' => 10], ['shares' => 10], ['shares' => 4]]);
        $this->meet([['loan_disbursed' => 9000], ['loan_disbursed' => 2000]]);

        // Owes 9,900, and a loan may be three times the shares: at least four of the ten must stay.
        $this->post(route('vicoba.shares.withdraw'), ['member_id' => $this->members[0]->id, 'shares' => 8, 'reason' => 'Ada'])->assertSessionHasErrors('general');
        $this->post(route('vicoba.shares.withdraw'), ['member_id' => $this->members[1]->id, 'shares' => 2, 'reason' => 'Ada'])->assertSessionHasNoErrors();
        $this->post(route('vicoba.shares.give'), ['member_id' => $this->members[0]->id, 'to_member_id' => $this->members[2]->id, 'shares' => 1, 'reason' => 'Zawadi'])->assertSessionHasNoErrors();
        $this->assertSame([9000.0, 8000.0, 5000.0], VicobaMember::orderBy('id')->pluck('share_capital')->map(fn ($shares) => (float) $shares)->all());
        $this->assertBooksAgree();

        // Owes 9,900 against shares of 9,000.
        $this->post(route('vicoba.members.leave', $this->members[0]), ['reason' => 'Amehama'])->assertSessionHasErrors('general');
        // Shares 8,000, owes 2,200: the rest is paid.
        $this->post(route('vicoba.members.leave', $this->members[1]), ['reason' => 'Amehama'])->assertSessionHasNoErrors()->assertSessionHas('success', fn (string $text) => str_contains($text, '5,800'));
        $this->assertFalse($this->members[1]->refresh()->is_active);
        $this->assertBooksAgree();
    }

    public function test_money_goes_to_the_bank_and_only_the_box_can_pay(): void
    {
        $this->meet([['shares' => 10, 'social_fund' => 2000]]);
        $move = ['group_id' => $this->group->id, 'from_place' => 'box', 'to_place' => 'bank', 'day' => today()->toDateString()];
        $this->post(route('vicoba.box.move'), $move + ['amount' => 13000])->assertSessionHasErrors('general');
        $this->post(route('vicoba.box.move'), $move + ['amount' => 11000])->assertSessionHasNoErrors();
        $this->assertEquals(1000, $this->group->refresh()->box_money);

        $help = ['member_id' => $this->members[2]->id, 'reason' => 'Sickness', 'day' => today()->toDateString()];
        $this->post(route('vicoba.social.help'), $help + ['amount' => 1500])->assertSessionHasErrors('general');
        $this->post(route('vicoba.social.help'), $help + ['amount' => 800])->assertSessionHasNoErrors();
        $this->assertBooksAgree();

        $this->travel(1)->days();
        $this->post(route('vicoba.meeting.store', $this->group), ['meeting_date' => today()->toDateString(), 'items' => $this->items([['loan_disbursed' => 5000]])])->assertSessionHasErrors('items');
    }

    public function test_the_cycle_ends_with_profit_by_shares_after_lenders_and_debts_are_paid(): void
    {
        $this->meet([['shares' => 10], ['shares' => 5], ['shares' => 5]]);
        $other = ['group_id' => $this->group->id, 'fund' => 'loan_fund', 'day' => today()->toDateString(), 'note' => 'Mfano'];
        $this->post(route('vicoba.money.store'), $other + ['direction' => 'in', 'category' => 'Loan from a lender', 'amount' => 50000])->assertSessionHasErrors('general');
        $this->post(route('vicoba.money.store'), $other + ['direction' => 'in', 'category' => 'Loan from a lender', 'amount' => 50000, 'collateral' => 60000])->assertSessionHasNoErrors();
        $this->post(route('vicoba.money.store'), $other + ['direction' => 'in', 'category' => 'Income of the group’s business', 'amount' => 4000])->assertSessionHasNoErrors();
        $this->meet([[], [], ['loan_disbursed' => 1000]]);
        $this->assertBooksAgree();

        $this->post(route('vicoba.shareout.execute', $this->group), ['take_debts' => 1, 'early' => 1])->assertSessionHasErrors('cycle');
        $this->post(route('vicoba.money.store'), $other + ['direction' => 'out', 'category' => 'Lender paid back', 'amount' => 50000])->assertSessionHasNoErrors();
        $this->post(route('vicoba.shareout.execute', $this->group), ['early' => 1])->assertSessionHasErrors('cycle');
        $this->post(route('vicoba.shareout.execute', $this->group), ['take_debts' => 1, 'early' => 1])->assertSessionHasNoErrors();

        // Fund 23,000 over shares of 18,900 left (5,000 less the debt of 1,100).
        $shareOut = VicobaShareOut::with('lines')->sole();
        $this->assertSame(23000.0, (float) $shareOut->lines->sum('paid'));
        $this->assertSame([12169.0, 6085.0, 4746.0], $shareOut->lines->sortBy('member_id')->map(fn ($line) => (float) $line->paid)->values()->all());
        $this->assertSame('ShareOut', $this->group->refresh()->cycle_status);
        $this->assertBooksAgree();
        $this->get(route('vicoba.shareout', $this->group))->assertOk()->assertSee('12,169');
    }

    public function test_a_running_group_starts_with_its_balances_once(): void
    {
        $data = ['day' => today()->toDateString(), 'social' => 3000, 'profit' => 1000, 'members' => [
            $this->members[0]->id => ['shares' => 10, 'social' => 1500, 'loan' => 6000, 'weeks' => 5], $this->members[1]->id => ['shares' => 5, 'social' => 1500],
        ]];
        $this->post(route('vicoba.start.store', $this->group), ['members' => [$this->members[0]->id => ['shares' => 1, 'loan' => 9000]]] + $data)->assertSessionHasErrors('general');
        $this->post(route('vicoba.start.store', $this->group), $data)->assertRedirect(route('vicoba.show', $this->group));

        $this->assertEquals([10000, 3000], [(float) $this->group->refresh()->loan_fund, (float) $this->group->social_fund]);
        $this->assertBooksAgree();
        $this->post(route('vicoba.start.store', $this->group), $data)->assertSessionHasErrors('general');
        $this->get(route('vicoba.start', $this->group))->assertOk()->assertSee('already has records');
    }

    public function test_members_are_registered_and_leaders_take_over_from_each_other(): void
    {
        $this->post(route('vicoba.members.store', $this->group), ['people' => [['first_name' => 'Neema', 'last_name' => 'Moshi', 'gender' => 'Female', 'phone' => '0711 000 111']]])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('clients', ['first_name' => 'Neema', 'phone' => '0711000111', 'institution_id' => $this->institution->id]);
        $this->assertSame(4, $this->group->vicobaMembers()->count());

        foreach ([0, 1] as $at) {
            $this->post(route('vicoba.leaders.appoint'), ['member_id' => $this->members[$at]->id, 'role' => 'Chairperson', 'day' => today()->toDateString()])->assertSessionHasNoErrors();
        }
        $this->assertSame($this->members[1]->id, VicobaTerm::whereNull('ended_on')->sole()->member_id);
        $this->assertSame('Member', $this->members[0]->refresh()->role);
    }

    public function test_the_constitution_follows_the_rules_until_the_group_writes_its_own_words(): void
    {
        $this->get(route('vicoba.paper', [$this->group, 'constitution']))->assertOk()->assertSee('TZS 1,000')->assertSee('Umoja Community Microfinance Group');
        $this->put(route('vicoba.constitution', $this->group), ['sections' => ['objectives' => 'Kuinuana', 'unknown' => 'x']])->assertSessionHasNoErrors();
        $this->assertSame(['objectives' => 'Kuinuana'], $this->group->refresh()->constitution);
        $this->get(route('vicoba.paper', [$this->group, 'constitution']))->assertSee('Kuinuana')->assertSee('TZS 1,000');
    }

    /** @return array<string, array{0: bool}> */
    public static function stages(): array
    {
        return ['before any meeting' => [false], 'with work done' => [true]];
    }

    #[DataProvider('stages')]
    public function test_every_page_opens(bool $isUsed): void
    {
        if ($isUsed) {
            $this->meet([['shares' => 10, 'social_fund' => 1000], ['shares' => 5, 'fine' => 0], ['attendance' => 'Absent']], ['auto_fine_absent' => '1', 'cash_counted' => 16000]);
            $this->post(route('vicoba.loans.ask'), ['member_id' => $this->members[1]->id, 'amount' => 1000, 'weeks' => 4]);
            $this->meet([['loan_disbursed' => 5000]]);
            $this->post(route('vicoba.social.help'), ['member_id' => $this->members[2]->id, 'reason' => 'Sickness', 'day' => today()->toDateString(), 'amount' => 200]);
            $this->post(route('vicoba.box.move'), ['group_id' => $this->group->id, 'from_place' => 'box', 'to_place' => 'mobile', 'amount' => 500, 'day' => today()->toDateString()]);
            $this->post(route('vicoba.money.store'), ['group_id' => $this->group->id, 'direction' => 'out', 'fund' => 'loan_fund', 'category' => 'Transport', 'amount' => 100, 'note' => 'Nauli', 'day' => today()->toDateString()]);
            $this->get(route('vicoba.meetings.show', VicobaMeeting::first()))->assertOk();
            $this->get(route('vicoba.loans.show', VicobaLoan::sole()))->assertOk()->assertSee('Receive payment');
        }

        foreach (['index', 'groups', 'create', 'members', 'leaders', 'meetings', 'attendance', 'shares', 'loans', 'fines', 'social', 'box', 'money', 'share_outs', 'papers', 'quarter', 'control', 'council.index'] as $page) {
            $this->get(route('vicoba.'.$page))->assertOk();
        }
        foreach (['requests', 'late', 'closed'] as $show) {
            $this->get(route('vicoba.loans', ['show' => $show]))->assertOk();
        }
        foreach (['show', 'edit', 'members.add', 'meeting.create', 'fund', 'reports', 'shareout', 'start', 'council.show'] as $page) {
            $this->get(route('vicoba.'.$page, $this->group))->assertOk();
        }
        foreach (['resolution', 'application', 'consent'] as $paper) {
            $this->get(route('vicoba.paper', [$this->group, $paper]))->assertOk();
        }
        $this->get(route('vicoba.passbook', $this->members[0]))->assertOk();
        $this->get(route('vicoba.quarter', ['view' => 'pdf', 'quarter' => '2026-1']))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_another_institution_cannot_see_or_change_the_group(): void
    {
        $this->meet([['shares' => 10]]);
        $this->meet([['loan_disbursed' => 1000]]);
        $loan = VicobaLoan::sole();
        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));

        $this->get(route('vicoba.members.add', $this->group->id))->assertNotFound();
        $this->get(route('vicoba.loans.show', $loan->id))->assertNotFound();
        $this->post(route('vicoba.loans.pay', $loan->id), ['amount' => 100, 'day' => today()->toDateString()])->assertNotFound();
        $this->post(route('vicoba.shares.withdraw'), ['member_id' => $this->members[0]->id, 'shares' => 1, 'reason' => 'Jaribio'])->assertSessionHasErrors('member_id');
        $this->post(route('vicoba.box.move'), ['group_id' => $this->group->id, 'from_place' => 'box', 'to_place' => 'bank', 'amount' => 100, 'day' => today()->toDateString()])->assertSessionHasErrors('group_id');
        $this->get(route('vicoba.members'))->assertOk()->assertDontSee('Umoja');
    }

    public function test_a_cashier_may_not_open_the_app_or_move_its_money(): void
    {
        $this->actingAs($this->createStaff($this->institution, 'Cashier'));

        $this->get(route('vicoba.shares'))->assertForbidden();
        $this->post(route('vicoba.shares.withdraw'), ['member_id' => $this->members[0]->id, 'shares' => 1, 'reason' => 'Jaribio'])->assertForbidden();
    }

    public function test_no_reminder_is_said_to_be_sent_before_sms_is_connected(): void
    {
        $this->post(route('vicoba.remind', $this->group), ['message' => 'Habari {name}'])->assertSessionHas('error')->assertSessionMissing('success');
        $this->assertDatabaseCount('notification_logs', 0);
    }

    public function test_every_institution_numbers_its_groups_from_one(): void
    {
        $other = VicobaRules::newGroup($this->createInstitution('OTH')->id, 'Upendo');

        $this->assertSame(['VG-001', 'VG-001'], [$this->group->code, $other->code]);
        $this->assertSame('VG-002', VicobaRules::newGroup($this->institution->id, 'Umoja B')->code);
    }

    public function test_a_code_is_refused_only_when_the_same_institution_uses_it(): void
    {
        $form = ['name' => 'Kikundi', 'code' => 'VG-001'];
        $this->post(route('clients.groups.store'), $form)->assertSessionHasErrors('code');

        Tenant::clear();
        $other = $this->createInstitution('OTH');
        $this->actingAs($this->createStaff($other, 'Director'));
        $this->post(route('clients.groups.store'), $form)->assertSessionHasNoErrors();
        $this->assertSame(1, Group::where('institution_id', $other->id)->where('code', 'VG-001')->count());
    }
}

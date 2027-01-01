<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\VicobaFine;
use App\Models\VicobaFundLedger;
use App\Models\VicobaLoan;
use App\Models\VicobaLoanRequest;
use App\Models\VicobaRuleChange;
use App\Models\VicobaShareMove;
use App\Models\VicobaTransfer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\RunsVicobaGroup;
use Tests\TestCase;

/** Money of a group that could be lost or written wrongly, and who may do what. */
class VicobaInOrderTest extends TestCase
{
    use RefreshDatabase, RunsVicobaGroup;

    protected function setUp(): void
    {
        parent::setUp();
        $this->startGroup();
    }

    /** Shares of 10,000, 10,000 and 5,000; the third took 5,000 that never came back, so a share of 1,000 is worth 800. */
    private function loseFiveThousand(): VicobaLoan
    {
        $this->meet([['shares' => 10], ['shares' => 10], ['shares' => 5]], 20);
        $this->meet([[], [], ['loan_disbursed' => 5000]], 19);
        $loan = VicobaLoan::sole();
        $this->post(route('vicoba.loans.writeoff', $loan), ['reason' => 'Hapatikani'])->assertSessionHasNoErrors();

        return $loan->refresh();
    }

    public function test_whoever_takes_shares_out_after_a_loss_bears_their_part_of_it(): void
    {
        $this->loseFiveThousand();
        $this->get(route('vicoba.shares'))->assertOk()->assertSee('800 after a loss');

        $this->post(route('vicoba.shares.withdraw'), ['member_id' => $this->members[0]->id, 'shares' => 5, 'reason' => 'Ada'])->assertSessionHasNoErrors()->assertSessionHas('success', fn (string $text) => str_contains($text, '4,000'));
        $this->assertSame(1000.0, (float) VicobaShareMove::sole()->loss);
        $this->post(route('vicoba.members.leave', $this->members[1]), ['reason' => 'Amehama'])->assertSessionHasNoErrors()->assertSessionHas('success', fn (string $text) => str_contains($text, '8,000'));

        // What is left is worth the same for those who stay.
        $this->assertSame([8000.0, 10000.0], [(float) $this->group->refresh()->loan_fund, (float) $this->group->vicobaMembers()->sum('share_capital')]);
        $this->assertBooksAgree();
    }

    public function test_profit_is_not_paid_to_someone_who_leaves_early(): void
    {
        $this->meet([['shares' => 10], ['shares' => 10]], 5);
        $this->post(route('vicoba.money.store'), ['group_id' => $this->group->id, 'direction' => 'in', 'fund' => 'loan_fund', 'category' => 'Grant or gift', 'amount' => 20000, 'note' => 'Zawadi', 'day' => today()->toDateString()])->assertSessionHasNoErrors();

        $this->post(route('vicoba.members.leave', $this->members[0]), ['reason' => 'Amehama'])->assertSessionHas('success', fn (string $text) => str_contains($text, '10,000'));
        $this->assertBooksAgree();
    }

    public function test_money_of_a_loan_written_off_can_come_back_and_the_write_off_can_be_undone(): void
    {
        $loan = $this->loseFiveThousand();
        $this->post(route('vicoba.loans.recover', $loan), ['amount' => 2000, 'day' => today()->toDateString(), 'place' => 'mobile', 'reference' => 'ABC1'])->assertSessionHasNoErrors();
        $this->assertSame([22000.0, 2000.0], [(float) $this->group->refresh()->loan_fund, (float) $this->group->mobile_money]);
        $this->assertBooksAgree();

        $this->post(route('vicoba.loans.restore', $loan), ['reason' => 'Alikosewa jina'])->assertSessionHasErrors('general');
        $this->post(route('vicoba.fund.undo', VicobaFundLedger::where('type', 'Loan_Recovered')->sole()), ['reason' => 'Si yake'])->assertSessionHasNoErrors();
        $this->post(route('vicoba.loans.restore', $loan), ['reason' => 'Alikosewa jina'])->assertSessionHasNoErrors();
        $this->assertSame(['Open', 5500.0], [$loan->refresh()->status, (float) $loan->balance]);
        $this->assertBooksAgree();
    }

    public function test_a_guarantor_stays_until_the_loan_is_paid(): void
    {
        $this->group->update(['vicoba_config' => ['loans_need_request' => true, 'guarantors_needed' => 1] + $this->group->config]);
        $this->meet([['shares' => 10], ['shares' => 10]], 10);
        $this->post(route('vicoba.loans.ask'), ['member_id' => $this->members[0]->id, 'amount' => 5000, 'weeks' => 8, 'guarantors' => [$this->members[1]->id]])->assertSessionHasNoErrors();
        $this->post(route('vicoba.loans.decide', VicobaLoanRequest::sole()), ['decision' => 'Approved'])->assertSessionHasNoErrors();
        $this->meet([['loan_disbursed' => 5000]], 9);

        $this->post(route('vicoba.members.leave', $this->members[1]), ['reason' => 'Amehama'])->assertSessionHasErrors('general');
        $this->post(route('vicoba.shares.withdraw'), ['member_id' => $this->members[1]->id, 'shares' => 10, 'reason' => 'Ada'])->assertSessionHasErrors('general');
        $this->post(route('vicoba.loans.pay', VicobaLoan::sole()), ['amount' => 5500, 'day' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->post(route('vicoba.members.leave', $this->members[1]), ['reason' => 'Amehama'])->assertSessionHasNoErrors();
        $this->assertBooksAgree();
    }

    public function test_what_was_written_wrongly_between_meetings_is_taken_back(): void
    {
        $this->meet([['shares' => 10, 'social_fund' => 3000], ['shares' => 10]], 20);
        $this->meet([['loan_disbursed' => 5000]], 19);
        $loan = VicobaLoan::sole();
        $this->post(route('vicoba.fines.store'), ['member_id' => $this->members[1]->id, 'reason' => 'Kelele', 'amount' => 500, 'day' => today()->toDateString()]);
        $fine = VicobaFine::sole();
        $before = $this->group->refresh()->only('loan_fund', 'social_fund', 'bank_money', 'mobile_money');
        $day = ['day' => today()->toDateString()];

        $this->post(route('vicoba.loans.pay', $loan), $day + ['amount' => 2000, 'place' => 'bank', 'reference' => 'SLIP 9'])->assertSessionHasNoErrors();
        $this->post(route('vicoba.fines.pay', $fine), $day + ['amount' => 500])->assertSessionHasNoErrors();
        $this->post(route('vicoba.social.help'), $day + ['member_id' => $this->members[2]->id, 'amount' => 1000, 'reason' => 'Sickness'])->assertSessionHasNoErrors();
        $this->post(route('vicoba.shares.withdraw'), ['member_id' => $this->members[1]->id, 'shares' => 2, 'reason' => 'Ada'])->assertSessionHasNoErrors();
        $this->assertBooksAgree();
        // The same slip cannot be written twice.
        $this->post(route('vicoba.loans.pay', $loan), $day + ['amount' => 2000, 'place' => 'bank', 'reference' => 'SLIP 9'])->assertSessionHasErrors('general');

        foreach (VicobaFundLedger::whereNull('meeting_id')->latest('id')->get() as $entry) {
            $this->post(route('vicoba.fund.undo', $entry), ['reason' => 'Iliandikwa vibaya'])->assertSessionHasNoErrors();
        }
        $this->assertEquals($before, $this->group->refresh()->only('loan_fund', 'social_fund', 'bank_money', 'mobile_money'));
        $this->assertSame([5500.0, 'Open', 10000.0], [(float) $loan->refresh()->balance, $fine->refresh()->status, (float) $this->members[1]->refresh()->share_capital]);
        $this->assertBooksAgree();
        // Kept to be seen, but counted no more.
        $this->get(route('vicoba.fund', $this->group))->assertOk()->assertSee('Iliandikwa vibaya');
        $this->assertSame(4, VicobaFundLedger::withoutGlobalScope('not_reversed')->whereNotNull('reversed_at')->count());
        $this->post(route('vicoba.fund.undo', $entry->id), ['reason' => 'Mara ya pili'])->assertNotFound();
    }

    public function test_a_move_and_a_gift_of_shares_are_taken_back(): void
    {
        $this->meet([['shares' => 10], ['shares' => 5]], 3);
        $this->post(route('vicoba.box.move'), ['group_id' => $this->group->id, 'from_place' => 'box', 'to_place' => 'bank', 'amount' => 4000, 'day' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->post(route('vicoba.shares.give'), ['member_id' => $this->members[0]->id, 'to_member_id' => $this->members[1]->id, 'shares' => 2, 'reason' => 'Zawadi'])->assertSessionHasNoErrors();

        $this->post(route('vicoba.box.undo', VicobaTransfer::sole()), ['reason' => 'Haikuwekwa'])->assertSessionHasNoErrors();
        $this->post(route('vicoba.shares.undo', VicobaShareMove::sole()), ['reason' => 'Amekataa'])->assertSessionHasNoErrors();
        $this->assertSame([0.0, 10000.0], [(float) $this->group->refresh()->bank_money, (float) $this->members[0]->refresh()->share_capital]);
        $this->assertBooksAgree();
    }

    public function test_meetings_are_held_once_a_day_in_order_and_inside_the_cycle(): void
    {
        $this->meet([['shares' => 1]], 10);
        $row = ['items' => [$this->members[0]->id => ['shares' => 1]]];
        foreach ([10, 11, 31] as $ago) {
            $this->post(route('vicoba.meeting.store', $this->group), $row + ['meeting_date' => today()->subDays($ago)->toDateString()])->assertSessionHasErrors('items');
        }
        $this->meet([['shares' => 1]], 9);
        $this->assertSame(2, $this->group->meetings()->count());
    }

    public function test_a_loan_ends_with_the_cycle_and_waits_for_late_ones(): void
    {
        $this->meet([['shares' => 10], ['shares' => 10]], 29);
        $this->meet([['loan_disbursed' => 2000]], 28);
        $late = ['meeting_date' => today()->toDateString(), 'items' => [$this->members[0]->id => ['loan_disbursed' => 1000]]];
        $this->post(route('vicoba.meeting.store', $this->group), $late)->assertSessionHasErrors(['items' => $this->members[0]->name.' is late with TZS 733 of an earlier loan. That is paid before a new loan is given.']);

        $this->post(route('vicoba.loans.ask'), ['member_id' => $this->members[1]->id, 'amount' => 1000, 'weeks' => 52])->assertSessionHasErrors('general');
        $this->post(route('vicoba.loans.time', VicobaLoan::sole()), ['weeks' => 50, 'reason' => 'Mavuno'])->assertSessionHasErrors('general');
        $this->post(route('vicoba.loans.pay', VicobaLoan::sole()), ['amount' => 100, 'day' => today()->subDays(29)->toDateString()])->assertSessionHasErrors('general');
    }

    public function test_nobody_agrees_to_the_loan_they_wrote_when_somebody_else_can(): void
    {
        $this->meet([['shares' => 10]], 3);
        $this->post(route('vicoba.loans.ask'), ['member_id' => $this->members[0]->id, 'amount' => 1000, 'weeks' => 4])->assertSessionHasNoErrors();
        $asker = auth()->user();
        $other = $this->createStaff($this->institution, 'Director');

        $this->actingAs($asker)->post(route('vicoba.loans.decide', VicobaLoanRequest::sole()), ['decision' => 'Approved'])->assertSessionHasErrors('general');
        $this->actingAs($other)->post(route('vicoba.loans.decide', VicobaLoanRequest::sole()), ['decision' => 'Approved'])->assertSessionHasNoErrors();
        $this->assertSame('Approved', VicobaLoanRequest::sole()->status);
    }

    public function test_a_loan_officer_records_meetings_but_moves_no_money_out(): void
    {
        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'));
        $this->meet([['shares' => 10, 'social_fund' => 500]], 2);
        $day = ['day' => today()->toDateString()];

        $this->get(route('vicoba.social'))->assertOk()->assertDontSee('Help a member');
        $this->post(route('vicoba.social.help'), $day + ['member_id' => $this->members[0]->id, 'amount' => 100, 'reason' => 'Sickness'])->assertForbidden();
        $this->post(route('vicoba.money.store'), $day + ['group_id' => $this->group->id, 'direction' => 'out', 'fund' => 'loan_fund', 'category' => 'Transport', 'amount' => 100, 'note' => 'Nauli'])->assertForbidden();
        $this->put(route('vicoba.update', $this->group), ['name' => 'Umoja', 'interest_rate' => 1])->assertForbidden();
        $this->post(route('vicoba.meeting.reverse', $this->group->meetings()->sole()), ['reversal_reason' => 'Jaribio la kwanza'])->assertForbidden();
        foreach (['show', 'edit', 'fund', 'shareout'] as $page) {
            $this->get(route('vicoba.'.$page, $this->group))->assertOk();
        }
    }

    public function test_a_changed_rule_is_kept_with_what_it_was(): void
    {
        $this->meet([['shares' => 1]], 3);
        $this->put(route('vicoba.update', $this->group), ['name' => 'Umoja', 'interest_rate' => 5, 'meeting_place' => 'Shuleni'])->assertSessionHasNoErrors();

        $changes = VicobaRuleChange::sole()->changes;
        $this->assertEquals(['from' => 10, 'to' => 5], $changes['interest_rate']);
        $this->assertTrue(AuditLog::where('summary', 'like', '%interest (%)% 10 to 5%')->exists());
        $this->get(route('vicoba.edit', $this->group))->assertOk()->assertSee('Changes of the rules')->assertSee('Shuleni');
    }

    public function test_two_people_are_needed_for_a_money_rule_of_a_running_group(): void
    {
        $this->createStaff($this->institution, 'Director');
        $this->meet([['shares' => 1]], 3);
        $this->put(route('vicoba.update', $this->group), ['name' => 'Umoja', 'interest_rate' => 5]);
        $this->assertSame(0, VicobaRuleChange::count());
        $this->assertDatabaseHas('approval_requests', ['action' => 'vicoba.update']);

        // The place of a meeting is not about money.
        $this->put(route('vicoba.update', $this->group), ['name' => 'Umoja', 'meeting_place' => 'Shuleni'])->assertSessionHasNoErrors();
        $this->assertSame('Shuleni', $this->group->refresh()->config['meeting_place']);
    }

    public function test_the_pages_of_ordinary_groups_do_not_change_a_vicoba_group(): void
    {
        $client = $this->createClient($this->institution);
        $this->post(route('clients.groups.members.add', $this->group), ['client_id' => $client->id]);
        $this->delete(route('clients.groups.members.remove', [$this->group, $this->members[0]->client_id]));
        $this->put(route('clients.groups.update', $this->group), ['name' => 'Jina jingine']);

        $this->assertSame([3, 'Umoja'], [$this->group->vicobaMembers()->count(), $this->group->refresh()->name]);
        $this->get(route('clients.groups.show', $this->group))->assertOk()->assertSee('Open in VICOBA');
    }

    public function test_an_emergency_loan_comes_from_the_social_fund_and_goes_back_to_it(): void
    {
        $this->meet([['shares' => 10, 'social_fund' => 5000], ['shares' => 10, 'social_fund' => 5000]], 10);
        $loan = ['member_id' => $this->members[2]->id, 'amount' => 4000, 'weeks' => 4, 'purpose' => 'Ugonjwa', 'day' => today()->subDays(5)->toDateString()];
        $this->post(route('vicoba.loans.emergency'), $loan)->assertSessionHasErrors('general');
        $this->group->update(['vicoba_config' => ['emergency_max' => 5000, 'emergency_weeks' => 8, 'emergency_rate' => 5] + $this->group->config]);
        $this->post(route('vicoba.loans.emergency'), $loan)->assertSessionHasNoErrors();
        $this->assertSame([6000.0, 20000.0], [(float) $this->group->refresh()->social_fund, (float) $this->group->loan_fund]);
        $this->assertBooksAgree();

        $this->meet([[], [], ['loan_repayment' => 4200]], 1);
        $this->assertSame([10200.0, 20000.0, 'Closed'], [(float) $this->group->refresh()->social_fund, (float) $this->group->loan_fund, VicobaLoan::sole()->status]);
        $this->assertBooksAgree();
        $this->post(route('vicoba.meeting.reverse', $this->group->meetings()->latest('id')->first()), ['reversal_reason' => 'Jaribio la kwanza'])->assertSessionHasNoErrors();
        $this->assertSame(6000.0, (float) $this->group->refresh()->social_fund);
        $this->assertBooksAgree();
    }

    public function test_the_social_fund_is_divided_equally_when_the_group_says_so(): void
    {
        $this->meet([['shares' => 10, 'social_fund' => 3000], ['shares' => 5]], 10);
        $this->get(route('vicoba.shareout', [$this->group, 'social' => 'share']))->assertOk()->assertSee('1,000 for each active member');
        $this->post(route('vicoba.shareout.execute', $this->group), ['early' => 1, 'social' => 'share'])->assertSessionHasNoErrors();

        $shareOut = $this->group->shareOuts()->with('lines')->sole();
        $this->assertSame([3000.0, [1000.0, 1000.0, 1000.0], 0.0], [(float) $shareOut->social_paid, $shareOut->lines->map(fn ($line) => (float) $line->social)->all(), (float) $this->group->refresh()->social_fund]);
        $this->assertBooksAgree();
        $this->get(route('vicoba.shareout.paper', $shareOut))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
}

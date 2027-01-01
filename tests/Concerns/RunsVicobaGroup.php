<?php

namespace Tests\Concerns;

use App\Models\Group;
use App\Models\Institution;
use App\Models\JournalEntryLine;
use App\Models\VicobaLoan;
use App\Models\VicobaMeeting;
use App\Models\VicobaMember;
use App\Support\VicobaRules;

/** A group of three that began its cycle thirty days ago, with money in it, run by a director. */
trait RunsVicobaGroup
{
    use CreatesLendingData;

    private Institution $institution;

    private Group $group;

    /** @var list<VicobaMember> */
    private array $members;

    /** @param  array<string, mixed>  $rules */
    private function startGroup(array $rules = []): void
    {
        $this->institution = $this->createInstitution();
        $this->actingAs($this->createStaff($this->institution, 'Director'));
        $this->group = VicobaRules::newGroup($this->institution->id, 'Umoja', ['share_value' => 1000, 'max_shares' => 10, 'interest_rate' => 10] + $rules, ['cycle_started_at' => today()->subDays(30)]);
        $this->members = array_map(fn () => VicobaRules::join($this->group, $this->createClient($this->institution)), [1, 2, 3]);
        $this->group->vicobaMembers()->update(['joined_at' => today()->subDays(30)]);
    }

    /** @param  array<int, array<string, mixed>>  $rows  By the order of the members. */
    private function meet(array $rows, int $daysAgo = 0, array $more = []): VicobaMeeting
    {
        $this->post(route('vicoba.meeting.store', $this->group), ['meeting_date' => today()->subDays($daysAgo)->toDateString(), 'items' => collect($rows)->mapWithKeys(fn (array $row, int $at) => [$this->members[$at]->id => $row])->all(), ...$more])
            ->assertSessionHasNoErrors();

        return VicobaMeeting::latest('id')->first();
    }

    private function account(string $code): float
    {
        $lines = JournalEntryLine::whereHas('coa', fn ($query) => $query->where('code', $code))->get();

        return round((float) $lines->sum('debit') - (float) $lines->sum('credit'), 2);
    }

    /** What the group says it has is what the books say, in each place, and nothing of it is in the accounts of the institution. */
    private function assertBooksAgree(float $withUs = 0): void
    {
        $group = $this->group->refresh();
        $loans = VicobaLoan::where('status', 'Open')->get();
        $left = fn (string $fund): float => (float) $loans->where('fund', $fund)->sum(fn (VicobaLoan $loan) => $loan->balance - ($loan->interest_amount - $loan->interest_paid));

        $this->assertEquals([
            'box' => $group->box_money, 'bank' => (float) $group->bank_money, 'phone' => (float) $group->mobile_money, 'institution phone' => $withUs, 'institution cash' => 0.0,
            'loans' => $left('loan_fund') + $left('social_fund'), 'shares' => (float) VicobaMember::sum('share_capital'), 'social' => (float) $group->social_fund + $left('social_fund'),
        ], [
            'box' => $this->account('1521'), 'bank' => $this->account('1522'), 'phone' => $this->account('1523'), 'institution phone' => $this->account('1400'), 'institution cash' => $this->account('1000') + $this->account('1100'),
            'loans' => $this->account('1520'), 'shares' => -$this->account('2710'), 'social' => -$this->account('2700'),
        ]);
    }
}

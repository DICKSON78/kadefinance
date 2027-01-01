<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Coa;
use App\Models\Group;
use App\Models\Institution;
use App\Models\User;
use App\Models\VicobaFundLedger;
use App\Models\VicobaLoan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VicobaShareOutTest extends TestCase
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
            'vicoba_config' => ['share_value' => 1000, 'cycle_months' => 12],
            'cycle_number' => 1, 'cycle_status' => 'Active', 'cycle_started_at' => today(),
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

    public function test_shareout_is_blocked_when_internal_loans_outstanding(): void
    {
        $group = $this->makeGroup([4000, 2000]);
        VicobaFundLedger::create([
            'institution_id' => $group->institution_id, 'group_id' => $group->id,
            'type' => 'Loan_Given', 'direction' => 'out', 'amount' => 2500, 'note' => 'test loan',
        ]);

        $response = $this->post(route('vicoba.shareout.execute', $group->id), ['early' => 1]);

        $response->assertSessionHasErrors('cycle');
        $this->assertSame('Active', $group->fresh()->cycle_status);
    }

    public function test_shareout_pays_members_and_closes_cycle(): void
    {
        $group = $this->makeGroup([4000, 2000]);

        // The cycle has eleven more months: the group has to say that it agreed.
        $this->post(route('vicoba.shareout.execute', $group->id))->assertSessionHasErrors('cycle');
        $this->post(route('vicoba.shareout.execute', $group->id), ['early' => 1])->assertSessionHasNoErrors();

        $this->assertSame('ShareOut', $group->fresh()->cycle_status);
        $this->assertNotNull($group->fresh()->last_share_out_at);

        $this->assertSame('0', (string) $group->fresh()->vicobaMembers()->where('share_capital', '>', 0)->count());
        $this->assertDatabaseHas('vicoba_fund_ledger', [
            'group_id' => $group->id, 'type' => 'Share_Out', 'direction' => 'out', 'amount' => 4000,
        ]);
        $this->assertDatabaseHas('vicoba_fund_ledger', [
            'group_id' => $group->id, 'type' => 'Share_Out', 'direction' => 'out', 'amount' => 2000,
        ]);
        $this->assertDatabaseHas('journal_entries', ['reference_type' => 'vicoba_shareout', 'status' => 'Posted']);
    }

    public function test_shareout_records_surplus_and_new_cycle_can_start(): void
    {
        $group = $this->makeGroup([4000, 2000]);
        $group->increment('loan_fund', 800);

        $this->post(route('vicoba.shareout.execute', $group->id), ['early' => 1])->assertSessionHasNoErrors();

        // The profit of 800 follows the shares, two to one.
        foreach ([4533, 2267] as $paid) {
            $this->assertDatabaseHas('vicoba_fund_ledger', ['group_id' => $group->id, 'type' => 'Share_Out', 'direction' => 'out', 'amount' => $paid]);
        }

        $this->post(route('vicoba.cycle.start', $group->id))->assertStatus(302);
        $this->assertSame('Active', $group->fresh()->cycle_status);
        $this->assertSame(2, $group->fresh()->cycle_number);
    }

    public function test_interest_paid_by_others_does_not_hide_an_open_loan(): void
    {
        $group = $this->makeGroup([0, 2000]);
        $member = $group->vicobaMembers()->orderBy('id')->first();
        $ledger = ['institution_id' => $group->institution_id, 'group_id' => $group->id, 'note' => 'test'];

        VicobaFundLedger::create($ledger + ['type' => 'Loan_Given', 'direction' => 'out', 'amount' => 5100]);
        VicobaFundLedger::create($ledger + ['type' => 'Loan_Returned', 'direction' => 'in', 'amount' => 5500]);
        VicobaLoan::create([
            'institution_id' => $group->institution_id, 'group_id' => $group->id, 'member_id' => $member->id,
            'client_id' => $member->client_id, 'loan_no' => 'VL-TEST-001', 'principal' => 100,
            'interest_amount' => 10, 'total_payable' => 110, 'balance' => 110, 'status' => 'Open',
            'disbursed_at' => today(),
        ]);

        $this->post(route('vicoba.shareout.execute', $group->id), ['early' => 1])->assertSessionHasErrors('cycle');
        $this->assertSame('Active', $group->fresh()->cycle_status);

        $this->delete(route('vicoba.member.destroy', [$group->id, $member->id]));
        $this->assertDatabaseHas('group_members', ['id' => $member->id]);
        $this->assertDatabaseHas('vicoba_loans', ['loan_no' => 'VL-TEST-001', 'status' => 'Open']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\Center;
use App\Models\CenterMeeting;
use App\Models\Institution;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class CenterCollectionTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private Loan $loan;

    private SavingsAccount $account;

    private CenterMeeting $meeting;

    protected function setUp(): void
    {
        parent::setUp();
        $this->institution = $this->createInstitution();
        $this->loan = $this->createDisbursedLoan($this->institution);
        $product = SavingsProduct::create(['name' => 'Ordinary', 'code' => 'ORD', 'type' => 'savings', 'interest_rate' => 5, 'institution_id' => $this->institution->id, 'is_active' => true]);
        $this->account = SavingsAccount::create(['account_no' => 'ACC-1', 'client_id' => $this->loan->client_id, 'product_id' => $product->id, 'balance' => 0, 'status' => 'Active', 'opened_at' => now()->subYear(), 'institution_id' => $this->institution->id]);

        $this->actingAs($this->createStaff($this->institution, 'Cashier'));
        $center = Center::create(['name' => 'Mwenge', 'code' => 'CTR-1', 'institution_id' => $this->institution->id, 'is_active' => true]);
        $center->members()->attach($this->loan->client_id);
        $this->meeting = CenterMeeting::create(['center_id' => $center->id, 'meeting_date' => today(), 'status' => 'Scheduled']);
    }

    private function collect(array $data)
    {
        return $this->post(route('centers.collect', $this->meeting), ['payment_method' => 'Cash', 'collected_before' => 0, ...$data]);
    }

    public function test_sheet_shows_what_is_due_by_the_meeting(): void
    {
        $row = $this->get(route('centers.attendance', $this->meeting))->assertOk()->viewData('sheet')->sole();

        $this->assertSame([130000.0, 0.0], [$row['loans'][0]['due'], $row['loans'][0]['late']]);
    }

    public function test_money_collected_reaches_the_loan_the_savings_and_the_books(): void
    {
        $this->collect(['loans' => [$this->loan->id => 130000], 'savings' => [$this->account->id => 5000]])->assertSessionHasNoErrors();

        $this->assertEquals(260000, $this->loan->fresh()->outstandingBalance);
        $this->assertEquals(5000, $this->account->fresh()->balance);
        $this->assertJournal(['1000' => 130000, '1500' => -100000, '4000' => -30000], 'loan_repayment');
        $this->assertJournal(['1000' => 5000, '2000' => -5000], 'savings_deposit');
        $this->assertDatabaseHas('center_meeting_attendance', ['client_id' => $this->loan->client_id, 'collected_amount' => 135000, 'present' => true]);
        $this->assertSame('Completed', $this->meeting->fresh()->status);
    }

    public function test_the_same_sheet_sent_twice_posts_once(): void
    {
        $this->collect(['loans' => [$this->loan->id => 50000]])->assertSessionHasNoErrors();
        $this->collect(['loans' => [$this->loan->id => 50000]])->assertSessionHasErrors('loans');

        $this->assertSame(1, $this->loan->repayments()->count());
    }

    public function test_one_wrong_line_posts_nothing(): void
    {
        $stranger = $this->createDisbursedLoan($this->institution, ['product_id' => $this->loan->product_id]);

        $this->collect(['loans' => [$this->loan->id => 50000, $stranger->id => 50000]])->assertSessionHasErrors('loans');
        $this->collect(['loans' => [$this->loan->id => 9000000], 'savings' => [$this->account->id => 5000]])->assertSessionHasErrors('loans');

        $this->assertSame(0, JournalEntry::withoutGlobalScopes()->count());
        $this->assertEquals(0, $this->account->fresh()->balance);
    }

    public function test_a_loan_officer_marks_attendance_but_does_not_post_money(): void
    {
        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'));

        $this->collect(['loans' => [$this->loan->id => 50000]])->assertForbidden();
        $this->post(route('centers.attendance.save', $this->meeting), ['attendance' => [$this->loan->client_id => ['present' => 0]]])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('center_meeting_attendance', ['client_id' => $this->loan->client_id, 'present' => false]);

        $outsider = $this->createClient($this->institution);
        $this->post(route('centers.attendance.save', $this->meeting), ['attendance' => [$outsider->id => ['present' => 1]]])->assertSessionHasErrors('attendance');
    }
}

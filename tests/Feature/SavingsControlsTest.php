<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\Charge;
use App\Models\FixedDeposit;
use App\Models\Institution;
use App\Models\InterestPosting;
use App\Models\OutgoingMessage;
use App\Models\RecurringDeposit;
use App\Models\SavingsAccount;
use App\Models\SavingsPerson;
use App\Models\SavingsProduct;
use App\Models\SavingsTransaction;
use App\Models\StandingOrder;
use App\Models\User;
use App\Services\SavingsFees;
use App\Services\SavingsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** Ways around the rules of savings that were found when the module was looked at again, and stay closed. */
class SavingsControlsTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private SavingsProduct $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-01 10:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->createStaff($this->institution, 'Director');
        $this->actingAs($this->director);
        $this->product = SavingsProduct::create(['name' => 'Ordinary', 'code' => 'ORD', 'type' => 'savings', 'interest_rate' => 10, 'days_in_year' => '365', 'institution_id' => $this->institution->id, 'is_active' => true]);
    }

    private function account(float $amount = 0, array $attributes = []): SavingsAccount
    {
        $account = SavingsAccount::create(['account_no' => 'ACC-'.fake()->unique()->numerify('#####'), 'client_id' => $this->createClient($this->institution)->id, 'product_id' => $this->product->id, 'balance' => 0, 'status' => 'Active', 'opened_at' => now(), 'institution_id' => $this->institution->id, ...$attributes]);
        if ($amount > 0) {
            app(SavingsService::class)->deposit($account, $amount, 'Cash', null, $this->director->id);
        }

        return $account->refresh();
    }

    private function joint(float $amount): SavingsAccount
    {
        $account = $this->account($amount, ['kind' => 'joint', 'signs_needed' => 2]);
        SavingsPerson::create(['institution_id' => $this->institution->id, 'savings_account_id' => $account->id, 'role' => 'owner', 'full_name' => 'Asha Mrema', 'id_number' => 'T-1', 'may_sign' => true]);

        return $account;
    }

    public function test_paying_a_loan_from_a_sleeping_account_needs_a_second_person_and_does_not_end_the_watch(): void
    {
        $account = $this->account(500000);
        $loan = $this->createDisbursedLoan($this->institution, ['client_id' => $account->client_id]);
        $account->update(['is_dormant' => true, 'dormant_date' => '2026-06-01']);

        $this->post(route('savings.pay_loan', $account), ['loan_id' => $loan->id, 'amount' => 1000]);
        $this->assertSame(1, ApprovalRequest::count());
        $this->assertEquals(500000, $account->refresh()->balance);

        app(SavingsService::class)->payLoan($account, $loan, 1000, $this->director->id);
        $this->assertTrue($account->refresh()->isWatched());
        $this->post(route('savings.withdraw', $account), ['amount' => 1000]);
        $this->assertSame(2, ApprovalRequest::count());
        $this->assertEquals(499000, $account->refresh()->balance);
        $this->assertSame(1, OutgoingMessage::where('client_id', $account->client_id)->where('text', 'like', '%which nobody used for a long time%')->count());
    }

    public function test_nobody_changes_who_signs_for_an_account_alone(): void
    {
        $account = $this->joint(10000);
        $this->post(route('savings.owners', $account), ['kind' => 'single', 'signs_needed' => 1]);

        $this->assertSame(1, ApprovalRequest::count());
        $this->assertSame('joint', $account->refresh()->kind);
    }

    public function test_signatures_are_asked_for_every_way_money_leaves(): void
    {
        $account = $this->joint(2000000);
        $loan = $this->createDisbursedLoan($this->institution, ['client_id' => $account->client_id]);

        $this->post(route('savings.pay_loan', $account), ['loan_id' => $loan->id, 'amount' => 1000, 'signed_by' => [0]])->assertSessionHasErrors();
        $this->post(route('savings.pay_loan', $account), ['loan_id' => $loan->id, 'amount' => 1000, 'signed_by' => [0, SavingsPerson::sole()->id]])->assertSessionHasNoErrors();
        $this->post(route('savings.fixed_deposits.store'), ['client_id' => $account->client_id, 'savings_account_id' => $account->id, 'payment_method' => 'Savings', 'principal_amount' => 1000000, 'interest_rate' => 7, 'tenor_days' => 100])->assertSessionHasErrors();
        $this->assertDatabaseCount('fixed_deposits', 0);
        $order = ['savings_account_id' => $account->id, 'pays' => 'account', 'to_account_id' => $this->account()->id, 'every' => 'month', 'amount' => 1000, 'next_on' => '2026-07-05'];
        $this->post(route('savings.standing_orders.store'), $order)->assertSessionHasErrors('all_signed');
        $this->post(route('savings.standing_orders.store'), $order + ['all_signed' => 1])->assertSessionHasNoErrors();

        $this->assertSame(1, StandingOrder::count());
        $this->assertEquals(1999000, $account->refresh()->balance);
    }

    public function test_the_first_interest_reaches_back_to_the_day_the_account_was_opened(): void
    {
        $account = $this->account(3650000);
        $this->travelTo('2026-10-01');
        $this->post(route('savings.post_interest.post'), ['as_of_date' => '2026-10-01'])->assertSessionHasErrors('as_of_date');
        $this->post(route('savings.post_interest.post'), ['as_of_date' => '2026-09-30'])->assertOk();

        // 1,000 a day for July, August and September.
        $this->assertSame('2026-07-01', InterestPosting::sole()->period_start->toDateString());
        $this->assertEquals(3650000 + 92000, $account->refresh()->balance);
    }

    public function test_a_blocked_account_is_left_alone_until_two_people_agree(): void
    {
        $account = $this->account(50000);
        $other = $this->account(50000);
        $this->post(route('savings.block', $account), ['blocked' => 'out', 'block_reason' => 'Order of the court'])->assertSessionHasNoErrors();

        $this->post(route('savings.withdraw', $account), ['amount' => 1000])->assertSessionHasErrors();
        $this->post(route('savings.close', $account), ['payment_method' => 'Cash'])->assertSessionHasErrors();
        $this->post(route('savings.deposit', $account), ['amount' => 1000])->assertSessionHasNoErrors();
        $this->assertEquals(51000, $account->refresh()->balance);
        $this->get(route('savings.show', $account))->assertOk()->assertSee('Order of the court');

        $this->post(route('savings.reverse', $account->transactions()->oldest('id')->first()), ['reversal_reason' => 'Typed by mistake'])->assertSessionHasErrors();
        $this->assertEquals(51000, $account->refresh()->balance);

        $this->post(route('savings.block', $account), ['blocked' => 'all', 'block_reason' => 'Order of the court'])->assertSessionHasNoErrors();
        $this->post(route('savings.deposit', $account), ['amount' => 1000])->assertSessionHasErrors();
        $this->post(route('savings.transfer.post', $other), ['to_account_id' => $account->id, 'amount' => 1000])->assertSessionHasErrors();

        $this->post(route('savings.unblock', $account), ['reason' => 'The court ended it']);
        $this->assertSame('all', $account->refresh()->blocked);
        $this->actingAs($this->createStaff($this->institution, 'Director'))->post(route('approvals.agree', ApprovalRequest::sole()))->assertSessionHasNoErrors();
        $this->assertNull($account->refresh()->blocked);
    }

    public function test_savers_hear_of_a_higher_fee_thirty_days_before_it_begins(): void
    {
        $account = $this->account(100000);
        $form = ['name' => 'Withdrawal fee', 'code' => 'WD', 'charge_type' => 'flat', 'amount' => 500, 'collection_type' => 'withdrawal', 'module' => 'savings', 'is_active' => 1];
        $this->post(route('accounting.charges.store'), $form)->assertSessionHasNoErrors();
        $charge = Charge::sole();
        $this->assertSame('2026-07-31', $charge->starts_on->toDateString());
        $this->assertDatabaseHas('outgoing_messages', ['client_id' => $account->client_id]);
        $this->post(route('savings.withdraw', $account), ['amount' => 1000])->assertSessionHasNoErrors();
        $this->assertEquals(99000, $account->refresh()->balance);

        $this->travelTo('2026-08-01');
        $this->post(route('accounting.charges.store'), ['id' => $charge->id, 'amount' => 800] + $form)->assertSessionHasNoErrors();
        $this->post(route('savings.withdraw', $account), ['amount' => 1000])->assertSessionHasNoErrors();
        $this->assertEquals(97500, $account->refresh()->balance);
        // Saving another detail does not take the announced price away.
        $this->post(route('accounting.charges.store'), ['id' => $charge->id, 'description' => 'At the counter'] + $form)->assertSessionHasNoErrors();
        $this->assertEquals(800, $charge->refresh()->next_amount);

        $this->travelTo('2026-08-31');
        app(SavingsFees::class)->refresh(CarbonImmutable::today());
        $this->assertEquals(800, $charge->refresh()->amount);
        $this->assertNull($charge->next_from);
        // A lower fee needs no notice.
        $this->post(route('accounting.charges.store'), ['id' => $charge->id, 'amount' => 100] + $form)->assertSessionHasNoErrors();
        $this->assertEquals(100, $charge->refresh()->amount);
    }

    public function test_the_cash_report_holds_every_deposit_and_only_real_cash(): void
    {
        $client = $this->createClient($this->institution);
        $deposit = ['client_id' => $client->id, 'product_id' => null, 'principal_amount' => 30000000, 'interest_rate' => 5, 'tenor_days' => 90, 'start_date' => '2026-07-01', 'maturity_date' => '2026-09-29', 'expected_interest' => 0, 'maturity_amount' => 30000000, 'institution_id' => $this->institution->id];
        foreach (['Cash' => 'Active', 'Savings' => 'Active', 'Opening' => 'Active', 'Bank' => 'Cancelled'] as $method => $status) {
            FixedDeposit::create(['deposit_no' => 'FD-'.$method, 'payment_method' => $method, 'status' => $status] + $deposit);
        }
        FixedDeposit::create(['deposit_no' => 'FD-OLD', 'payment_method' => 'Cash', 'status' => 'Closed', 'closed_date' => '2026-07-01', 'paid_into' => 'Cash', 'interest_paid' => 1000000, 'interest_paid_out' => 400000, 'tax_withheld' => 100000, 'start_date' => '2026-01-01'] + $deposit);
        $recurring = RecurringDeposit::create(['deposit_no' => 'RD-1', 'client_id' => $client->id, 'installment_amount' => 5000000, 'interest_rate' => 5, 'installment_frequency' => 'monthly', 'total_installments' => 6, 'paid_installments' => 1, 'balance' => 5000000, 'start_date' => '2026-07-01', 'maturity_date' => '2027-01-01', 'status' => 'Active', 'institution_id' => $this->institution->id]);
        $recurring->installments()->create(['installment_no' => 1, 'amount' => 5000000, 'due_date' => '2026-07-01', 'paid_date' => '2026-07-01', 'status' => 'Paid', 'payment_method' => 'Cash']);

        $rows = collect($this->get(route('compliance.ctr', ['from' => '2026-07-01', 'to' => '2026-07-01']))->assertOk()->viewData('rows'));

        // 30,000,000 in, 30,540,000 paid back and a contribution of 5,000,000.
        $this->assertCount(1, $rows);
        $this->assertStringContainsString('65,540,000', $this->get(route('compliance.ctr', ['from' => '2026-07-01', 'to' => '2026-07-01']))->getContent());
    }

    public function test_no_account_is_opened_for_somebody_nobody_knows(): void
    {
        $client = $this->createClient($this->institution);
        $client->update(['id_number' => null]);
        $this->post(route('savings.store'), ['client_id' => $client->id, 'product_id' => $this->product->id])->assertSessionHasErrors('general');
        $client->update(['id_number' => 'T-9']);
        $this->post(route('savings.store'), ['client_id' => $client->id, 'product_id' => $this->product->id, 'kind' => 'joint', 'signs_needed' => 1, 'people' => [['full_name' => 'Asha Mrema', 'may_sign' => 1]]])->assertSessionHasErrors('general');

        $this->assertDatabaseCount('savings_accounts', 0);
    }

    public function test_a_planned_rate_is_taken_back_and_the_savers_hear_of_it(): void
    {
        $account = $this->account(10000);
        $this->put(route('savings.products.update', $this->product), ['name' => 'Ordinary', 'type' => 'savings', 'interest_rate' => 2, 'days_in_year' => 365, 'is_active' => 1, 'rate_from' => '2026-07-31'])->assertSessionHasNoErrors();
        $this->get(route('savings.products.show', $this->product))->assertOk()->assertSee('Cancel the new rate');
        $this->post(route('savings.products.cancel_rate', $this->product))->assertSessionHasNoErrors();

        $this->assertSame(0, $this->product->rates()->whereDate('from_date', '>', today())->count());
        $this->assertSame(2, OutgoingMessage::where('client_id', $account->client_id)->count());
        $this->post(route('savings.products.cancel_rate', $this->product))->assertSessionHasErrors('general');
    }

    public function test_savers_hear_of_movements_only_when_the_institution_wants_it(): void
    {
        $account = $this->account(10000);
        $this->assertSame(0, OutgoingMessage::count());
        $this->post(route('savings.messages'), ['savings_notices' => 'on', 'savings_alerts' => 'out'])->assertSessionHasNoErrors();
        $this->post(route('savings.deposit', $account), ['amount' => 1000])->assertSessionHasNoErrors();
        $this->assertSame(0, OutgoingMessage::count());
        $this->post(route('savings.withdraw', $account), ['amount' => 1000])->assertSessionHasNoErrors();
        $this->assertStringContainsString('Balance TZS 10,000', OutgoingMessage::sole()->text);
    }

    public function test_the_signed_form_is_kept_with_the_account_and_a_cashier_cannot_delete_it(): void
    {
        Storage::fake('local');
        $account = $this->account(10000);
        $cashier = $this->createStaff($this->institution, 'Cashier');
        $this->actingAs($cashier)->post(route('documents.store', ['savings', $account->id]), ['type' => 'Signed account form', 'file' => UploadedFile::fake()->image('form.jpg')])->assertSessionHasNoErrors();

        $paper = $account->documents()->sole();
        $this->delete(route('documents.destroy', $paper))->assertForbidden();
        $this->actingAs($this->director)->delete(route('documents.destroy', $paper))->assertSessionHasNoErrors();
        $this->assertSame(0, $account->documents()->count());
    }

    public function test_every_movement_has_its_own_number(): void
    {
        $account = $this->account(10000);
        $this->post(route('savings.deposit', $account), ['amount' => 1000]);

        $this->assertSame(SavingsTransaction::pluck('id')->map(fn (int $id): string => 'DEP-'.str_pad((string) $id, 6, '0', STR_PAD_LEFT))->all(), SavingsTransaction::pluck('reference')->all());
    }
}

<?php

namespace Tests\Feature;

use App\Models\ClientRefund;
use App\Models\FixedDeposit;
use App\Models\Institution;
use App\Models\JournalEntryLine;
use App\Models\Loan;
use App\Models\LoanGuarantee;
use App\Models\MoneySending;
use App\Models\NotificationLog;
use App\Models\OutgoingMessage;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\User;
use App\Services\Campaigns;
use App\Services\SavingsService;
use App\Services\TermDeposits;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** Saving for a goal, statements by email, a fixed deposit behind a loan, and loans in the report of large cash. */
class SavingsGoalsAndSecurityTest extends TestCase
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
        $this->actingAs($this->director);
        $this->product = SavingsProduct::create(['name' => 'Ordinary', 'code' => 'ORD', 'type' => 'savings', 'interest_rate' => 0, 'institution_id' => $this->institution->id, 'is_active' => true]);
    }

    private function account(float $amount = 0, array $attributes = []): SavingsAccount
    {
        $account = SavingsAccount::create(['account_no' => 'ACC-'.fake()->unique()->numerify('#####'), 'client_id' => $attributes['client_id'] ?? $this->createClient($this->institution)->id, 'product_id' => $this->product->id, 'balance' => 0, 'status' => 'Active', 'opened_at' => now(), 'institution_id' => $this->institution->id, ...$attributes]);
        if ($amount > 0) {
            app(SavingsService::class)->deposit($account, $amount, 'Cash', null, $this->director->id);
        }

        return $account->refresh();
    }

    private function fixed(int $clientId, array $data = []): FixedDeposit
    {
        $this->post(route('savings.fixed_deposits.store'), ['client_id' => $clientId, 'principal_amount' => 500000, 'interest_rate' => 0, 'tenor_days' => 90, ...$data])->assertSessionHasNoErrors();

        return FixedDeposit::latest('id')->first();
    }

    private function hold(Loan $loan, FixedDeposit $deposit, float $amount = 300000): LoanGuarantee
    {
        $this->post(route('loans.guarantees.store', $loan), ['fixed_deposit_id' => $deposit->id, 'amount' => $amount])->assertSessionHasNoErrors();

        return LoanGuarantee::latest('id')->first();
    }

    public function test_money_saved_for_a_locked_goal_leaves_only_when_the_goal_is_reached(): void
    {
        $account = $this->account(20000);
        $this->post(route('savings.goal', $account), ['goal_name' => 'School fees', 'goal_amount' => 50000, 'goal_date' => '2026-10-01', 'goal_locked' => 1])->assertSessionHasNoErrors();
        $this->assertEquals(10000, $account->refresh()->goalMonthly());
        $this->get(route('savings.show', $account))->assertOk()->assertSee('School fees')->assertSee('40%');
        $this->post(route('savings.withdraw', $account), ['amount' => 1000])->assertSessionHasErrors();
        $this->post(route('savings.close', $account), ['payment_method' => 'Cash'])->assertSessionHasErrors();

        // A cashier cannot take the lock off, but may still add to what is saved for.
        $cashier = $this->createStaff($this->institution, 'Cashier');
        $this->actingAs($cashier)->post(route('savings.goal', $account), [])->assertSessionHasErrors('general');
        $this->post(route('savings.goal', $account), ['goal_name' => 'School fees', 'goal_amount' => 10000, 'goal_date' => '2026-10-01', 'goal_locked' => 1])->assertSessionHasErrors('general');
        $this->assertTrue($account->refresh()->isKeptForGoal());

        $this->post(route('savings.deposit', $account), ['amount' => 30000])->assertSessionHasNoErrors();
        $this->assertSame('2026-07-01', $account->refresh()->goal_reached_on->toDateString());
        $this->assertStringContainsString('School fees', OutgoingMessage::sole()->text);
        $this->post(route('savings.withdraw', $account), ['amount' => 1000])->assertSessionHasNoErrors();
    }

    public function test_a_locked_goal_opens_on_its_day(): void
    {
        $account = $this->account(20000, ['goal_name' => 'Rent', 'goal_amount' => 50000, 'goal_date' => '2026-08-01', 'goal_locked' => true]);
        $this->travelTo('2026-08-01');
        $this->post(route('savings.withdraw', $account), ['amount' => 1000])->assertSessionHasNoErrors();
        $this->assertEquals(19000, $account->refresh()->balance);
    }

    public function test_statements_of_the_month_go_by_email_once_and_only_when_wanted(): void
    {
        Storage::fake('local');
        $account = $this->account(20000);
        $account->client->update(['email' => 'saver@test.example']);
        $this->account(5000);
        $this->travelTo('2026-08-01 01:00');
        $this->artisan('portfolio:maintenance');
        $this->assertSame(0, OutgoingMessage::withoutGlobalScopes()->whereNotNull('savings_account_id')->count());

        $this->post(route('savings.messages'), ['savings_notices' => 'on', 'savings_alerts' => 'off', 'savings_statements' => 'on'])->assertSessionHasNoErrors();
        $this->artisan('portfolio:maintenance');
        $this->travelTo('2026-08-02 01:00');
        $this->artisan('portfolio:maintenance');
        $message = OutgoingMessage::withoutGlobalScopes()->whereNotNull('savings_account_id')->sole();
        $this->assertSame([$account->id, '2026-07-01', 'email'], [$message->savings_account_id, $message->statement_month->toDateString(), $message->channel]);

        Tenant::clear();
        app(Campaigns::class)->send();
        $sent = NotificationLog::withoutGlobalScopes()->where('recipient', 'saver@test.example')->sole();
        $this->assertSame(['Sent', ["statement-{$account->account_no}-2026-07.pdf"]], [$sent->status, $sent->files]);
        $this->assertStringStartsWith('%PDF', $sent->attached()->withoutGlobalScopes()->sole()->contents());
        $this->assertSame('Sent', $message->refresh()->status);
    }

    public function test_a_fixed_deposit_behind_a_loan_is_not_paid_out_and_stays_held_in_the_savings(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $account = $this->account(0, ['client_id' => $loan->client_id]);
        $deposit = $this->fixed($loan->client_id, ['savings_account_id' => $account->id]);
        $this->post(route('loans.guarantees.store', $loan), ['fixed_deposit_id' => $deposit->id, 'amount' => 600000])->assertSessionHasErrors('general');
        $guarantee = $this->hold($loan, $deposit);
        $this->get(route('loans.show', $loan))->assertOk()->assertSee($deposit->deposit_no);
        $this->get(route('savings.fixed_deposits.show', $deposit))->assertOk()->assertSee('Behind loans');

        $this->post(route('savings.fixed_deposits.close', $deposit), ['payment_method' => 'Cash'])->assertSessionHasErrors('general');
        $this->post(route('savings.fixed_deposits.cancel', $deposit), ['reason' => 'Typed by mistake'])->assertSessionHasErrors('general');
        $this->assertSame('Active', $deposit->refresh()->status);

        $this->post(route('savings.fixed_deposits.close', $deposit), ['payment_method' => 'Savings'])->assertSessionHasNoErrors();
        $this->assertSame([$account->id, null], [$guarantee->refresh()->savings_account_id, $guarantee->fixed_deposit_id]);
        $this->assertEquals(500000, $account->refresh()->balance);
        $this->assertEquals(300000, $account->guaranteed());
        $this->post(route('savings.withdraw', $account), ['amount' => 250000])->assertSessionHasErrors();
        $this->post(route('savings.withdraw', $account), ['amount' => 200000])->assertSessionHasNoErrors();
    }

    public function test_a_deposit_that_starts_again_goes_on_standing_behind_the_loan(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $deposit = $this->fixed($loan->client_id, ['tenor_days' => 30, 'at_maturity' => 'renew']);
        $guarantee = $this->hold($loan, $deposit);
        $this->travelTo('2026-07-31');
        app(TermDeposits::class)->mature($deposit);

        $renewal = FixedDeposit::where('renewed_from_id', $deposit->id)->sole();
        $this->assertSame($renewal->id, $guarantee->refresh()->fixed_deposit_id);
        $this->assertEquals(300000, $renewal->guaranteed());
    }

    public function test_a_late_loan_is_paid_from_the_deposit_and_the_rest_stays_in_savings(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $guarantor = $this->createClient($this->institution);
        $deposit = $this->fixed($guarantor->id);
        $guarantee = $this->hold($loan, $deposit);
        $this->post(route('loans.guarantees.take', $guarantee), ['amount' => 130000])->assertSessionHasErrors('general');

        $this->travelTo('2026-07-02');
        $this->post(route('loans.guarantees.take', $guarantee), ['amount' => 130000])->assertSessionHasErrors('general');
        $this->assertSame('Active', $deposit->refresh()->status);
        $account = $this->account(0, ['client_id' => $guarantor->id]);
        $this->post(route('loans.guarantees.take', $guarantee), ['amount' => 130000])->assertSessionHasNoErrors();

        $this->assertSame('Closed', $deposit->refresh()->status);
        $this->assertEquals(370000, $account->refresh()->balance);
        $this->assertEquals(130000, $loan->repayments()->sum('amount'));
        $this->assertEqualsWithDelta(0, (float) JournalEntryLine::sum('debit') - (float) JournalEntryLine::sum('credit'), 0.01);
    }

    public function test_another_institution_cannot_hold_a_deposit_of_this_one(): void
    {
        $deposit = $this->fixed($this->createClient($this->institution)->id);
        $other = $this->createInstitution('OTH');
        $loan = $this->createDisbursedLoan($other);
        Tenant::clear();
        $this->actingAs($this->createStaff($other, 'Director'))->post(route('loans.guarantees.store', $loan), ['fixed_deposit_id' => $deposit->id, 'amount' => 1000])->assertSessionHasErrors('fixed_deposit_id');
        $this->assertDatabaseCount('loan_guarantees', 0);
    }

    public function test_the_cash_report_shows_loans_paid_out(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $sending = ['institution_id' => $this->institution->id, 'loan_id' => $loan->id, 'client_id' => $loan->client_id, 'sent_on' => '2026-07-01', 'method' => 'Cash'];
        MoneySending::create($sending + ['amount' => 9000000, 'status' => MoneySending::RECEIVED]);
        MoneySending::create($sending + ['amount' => 50000000, 'status' => MoneySending::TAKEN_BACK]);
        ClientRefund::create(['institution_id' => $this->institution->id, 'loan_id' => $loan->id, 'amount' => 2000000, 'paid_on' => '2026-07-01', 'payment_method' => 'Cash']);

        $rows = $this->get(route('compliance.ctr', ['from' => '2026-07-01', 'to' => '2026-07-01']))->assertOk()->viewData('rows');

        $this->assertCount(1, $rows);
        $this->assertSame(11000000.0, $rows[0]['amount']);
        $this->assertStringContainsString('Loan payout', $rows[0]['type']);
    }
}

<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\FamilyMember;
use App\Models\FixedDeposit;
use App\Models\Institution;
use App\Models\JournalEntryLine;
use App\Models\OutgoingMessage;
use App\Models\RecurringDeposit;
use App\Models\SavingsAccount;
use App\Models\SavingsPerson;
use App\Models\SavingsProduct;
use App\Models\SavingsTransaction;
use App\Models\User;
use App\Services\DepositLaw;
use App\Services\SavingsService;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** Who may take savings, who may sign for them, what happens to deposits typed by mistake, and what the heirs get. */
class SavingsRulesOfLawTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private SavingsProduct $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-01');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->actingAs($this->director);
        $this->product = $this->product();
    }

    private function product(array $attributes = []): SavingsProduct
    {
        return SavingsProduct::create(['name' => 'Ordinary', 'code' => fake()->unique()->bothify('P####'), 'type' => 'savings', 'interest_rate' => 0, 'institution_id' => $this->institution->id, 'is_active' => true, ...$attributes]);
    }

    private function account(float $amount = 0, array $attributes = []): SavingsAccount
    {
        $account = SavingsAccount::create(['account_no' => 'ACC-'.fake()->unique()->numerify('#####'), 'client_id' => $this->createClient($this->institution)->id, 'product_id' => $this->product->id, 'balance' => 0, 'status' => 'Active', 'opened_at' => now(), 'institution_id' => $this->institution->id, ...$attributes]);
        if ($amount > 0) {
            app(SavingsService::class)->deposit($account, $amount, 'Cash', null, $this->director->id);
        }

        return $account->refresh();
    }

    private function balance(string $code): float
    {
        return round((float) JournalEntryLine::whereHas('coa', fn ($query) => $query->where('code', $code))->sum(DB::raw('debit - credit')), 2);
    }

    private function openFixed(array $data = []): FixedDeposit
    {
        $this->post(route('savings.fixed_deposits.store'), ['client_id' => $this->createClient($this->institution)->id, 'principal_amount' => 1000000, 'interest_rate' => 7.3, 'tenor_days' => 100, ...$data])->assertSessionHasNoErrors();

        return FixedDeposit::latest('id')->first();
    }

    public function test_a_tier_two_lender_takes_only_compulsory_savings_until_it_has_a_permission(): void
    {
        $account = $this->account();
        $this->institution->update(['mfi_tier' => 'Tier 2']);
        $client = $this->createClient($this->institution);

        $this->post(route('savings.store'), ['client_id' => $client->id, 'product_id' => $this->product->id])->assertSessionHasErrors('general');
        $this->post(route('savings.deposit', $account), ['amount' => 5000])->assertSessionHasErrors();
        $this->post(route('savings.fixed_deposits.store'), ['client_id' => $client->id, 'principal_amount' => 1000000, 'interest_rate' => 7, 'tenor_days' => 100])->assertSessionHasErrors('general');
        $this->assertDatabaseCount('savings_transactions', 0);

        $this->post(route('savings.store'), ['client_id' => $client->id, 'product_id' => $this->product(['is_compulsory' => true])->id])->assertSessionHasNoErrors();
        $this->post(route('savings.licence'), ['deposit_licence' => 'BOT/77/2026'])->assertSessionHasNoErrors();
        $this->post(route('savings.deposit', $account), ['amount' => 5000])->assertSessionHasNoErrors();
        $this->assertEquals(5000, $account->refresh()->balance);
    }

    public function test_a_saccos_sees_what_it_must_hold_for_its_savers(): void
    {
        $this->institution->update(['mfi_tier' => 'Tier 3']);
        $this->account(1000000);

        $liquidity = app(DepositLaw::class)->liquidity($this->institution);
        $this->assertEquals(1000000, $liquidity['owe']);
        $this->assertEquals(max(0, 150000 - $liquidity['have']), $liquidity['needed']);
        $this->get(route('savings.dashboard'))->assertOk()->assertSee('15% of what savers have');
        $this->institution->update(['mfi_tier' => 'Tier 2']);
        $this->assertNull(app(DepositLaw::class)->liquidity($this->institution));
    }

    public function test_compulsory_savings_stay_until_the_loan_is_paid(): void
    {
        $account = $this->account(50000, ['product_id' => $this->product(['is_compulsory' => true])->id]);
        $loan = $this->createDisbursedLoan($this->institution, ['client_id' => $account->client_id]);

        $this->post(route('savings.withdraw', $account), ['amount' => 1000])->assertSessionHasErrors();
        $this->assertCount(0, app(DepositLaw::class)->toGiveBack($this->institution->id));

        $loan->update(['status' => 'Paid']);
        $this->assertSame([$account->id], app(DepositLaw::class)->toGiveBack($this->institution->id)->modelKeys());
        $this->get(route('savings.dashboard'))->assertOk()->assertSee('give these savings back');
        $this->post(route('savings.withdraw', $account), ['amount' => 1000])->assertSessionHasNoErrors();
    }

    public function test_a_joint_account_pays_out_only_with_enough_signatures(): void
    {
        $client = $this->createClient($this->institution);
        $this->post(route('savings.store'), ['client_id' => $client->id, 'product_id' => $this->product->id, 'kind' => 'joint', 'signs_needed' => 3, 'people' => [['full_name' => 'Asha Mrema', 'id_number' => 'T-1', 'may_sign' => 1]]])->assertSessionHasErrors('general');
        $this->assertDatabaseCount('savings_accounts', 0);

        $this->post(route('savings.store'), ['client_id' => $client->id, 'product_id' => $this->product->id, 'kind' => 'joint', 'signs_needed' => 2, 'people' => [['full_name' => 'Asha Mrema', 'id_number' => 'T-1', 'may_sign' => 1]]])->assertSessionHasNoErrors();
        $account = SavingsAccount::sole();
        $this->post(route('savings.deposit', $account), ['amount' => 20000])->assertSessionHasNoErrors();
        $this->post(route('savings.withdraw', $account), ['amount' => 5000, 'signed_by' => [0]])->assertSessionHasErrors();
        $this->post(route('savings.withdraw', $account), ['amount' => 5000, 'signed_by' => [0, SavingsPerson::sole()->id]])->assertSessionHasNoErrors();

        $this->assertSame([$client->full_name, 'Asha Mrema'], SavingsTransaction::where('type', 'Withdrawal')->sole()->signed_by);
        $this->get(route('savings.show', $account))->assertOk()->assertSee('Asha Mrema');
        $this->get(route('savings.transfer', $account))->assertOk()->assertSee('Who signed');
    }

    public function test_a_child_has_an_account_only_with_a_guardian(): void
    {
        $child = $this->createClient($this->institution);
        $child->update(['date_of_birth' => '2015-01-01']);
        $data = ['client_id' => $child->id, 'product_id' => $this->product->id];

        $this->post(route('savings.store'), $data)->assertSessionHasErrors('general');
        $this->post(route('savings.store'), $data + ['kind' => 'minor'])->assertSessionHasErrors('general');
        $this->post(route('savings.store'), $data + ['kind' => 'minor', 'people' => [['full_name' => 'Asha Mrema', 'relationship' => 'Mother', 'id_number' => 'T-1', 'may_sign' => 1]]])->assertSessionHasNoErrors();

        $this->assertSame(['Asha Mrema'], array_values(SavingsAccount::sole()->signers()));
        $this->assertSame('guardian', SavingsPerson::sole()->role);
    }

    public function test_a_fixed_deposit_starts_near_today_and_one_from_before_moves_no_cash(): void
    {
        $data = ['client_id' => $this->createClient($this->institution)->id, 'principal_amount' => 1000000, 'interest_rate' => 7.3, 'tenor_days' => 100];
        $this->post(route('savings.fixed_deposits.store'), [...$data, 'start_date' => '2026-05-01'])->assertSessionHasErrors('general');
        $this->post(route('savings.fixed_deposits.store'), [...$data, 'payment_method' => 'Bank'])->assertSessionHasErrors('reference');

        $cash = $this->balance('1000');
        $deposit = $this->openFixed(['start_date' => '2026-05-01', 'brought_over' => 1]);
        $this->assertSame('2026-05-01', $deposit->start_date->toDateString());
        $this->assertSame($cash, $this->balance('1000'));
        $this->assertEqualsWithDelta(0, DB::table('journal_entry_lines')->sum(DB::raw('debit - credit')), 0.001);
    }

    public function test_a_fixed_deposit_typed_by_mistake_is_cancelled_with_its_journal(): void
    {
        $deposit = $this->openFixed();
        $this->assertEquals(-1000000, $this->balance('2100'));
        $this->get(route('savings.fixed_deposits.show', $deposit))->assertOk()->assertSee('Certificate');

        $this->post(route('savings.fixed_deposits.cancel', $deposit), ['reason' => 'Typed on the wrong client'])->assertSessionHasNoErrors();
        $this->assertSame('Cancelled', $deposit->refresh()->status);
        $this->assertEquals(0, $this->balance('2100'));
        $this->get(route('savings.fixed_deposits.certificate', $deposit))->assertNotFound();
        $this->get(route('savings.fixed_deposits.show', $deposit))->assertOk()->assertSee('Typed on the wrong client');
        $this->post(route('savings.fixed_deposits.cancel', $deposit), ['reason' => 'Once more'])->assertForbidden();
    }

    public function test_a_late_contribution_costs_its_fee_and_can_be_taken_back_and_paid_again(): void
    {
        $product = $this->product(['type' => 'recurring_deposit', 'interest_rate' => 5, 'grace_days' => 3, 'missed_fee' => 500]);
        $this->post(route('savings.recurring_deposits.store'), ['client_id' => $this->createClient($this->institution)->id, 'product_id' => $product->id, 'installment_amount' => 10000, 'total_installments' => 6])->assertSessionHasNoErrors();
        $deposit = RecurringDeposit::sole();

        $this->travelTo('2026-07-04');
        $this->post(route('savings.recurring_deposits.pay', $deposit), ['payment_method' => 'Cash'])->assertSessionHas('success', 'Received TZS 10,000.');
        $this->travelTo('2026-08-05');
        $this->artisan('portfolio:maintenance', ['--as-of' => '2026-08-05'])->assertSuccessful();
        $this->assertSame('Late', $deposit->installments()->where('installment_no', 2)->value('status'));
        $this->assertSame(1, OutgoingMessage::where('text', 'like', '%'.$deposit->deposit_no.'%')->count());
        $this->get(route('savings.recurring_deposits.show', $deposit))->assertOk();

        foreach (['Received TZS 10,500.', 'Received TZS 10,500.'] as $round => $message) {
            $this->post(route('savings.recurring_deposits.pay', $deposit), ['payment_method' => 'Cash'])->assertSessionHas('success', $message);
            $this->assertEquals([20000, -20000], [$deposit->refresh()->balance, $this->balance('2200')]);
            if ($round === 0) {
                $this->post(route('savings.recurring_deposits.undo', $deposit), ['reason' => 'Typed by mistake'])->assertSessionHasNoErrors();
                $this->assertEquals([10000, -10000], [$deposit->refresh()->balance, $this->balance('2200')]);
            }
        }
        $this->assertEqualsWithDelta(0, DB::table('journal_entry_lines')->sum(DB::raw('debit - credit')), 0.001);
    }

    public function test_money_leaves_a_sleeping_account_only_when_a_second_person_agrees(): void
    {
        $account = $this->account(80000);
        $account->update(['is_dormant' => true, 'dormant_date' => '2026-06-01']);
        $cashier = $this->createStaff($this->institution, 'Cashier');

        $this->actingAs($cashier)->post(route('savings.wake', $account));
        $this->assertTrue($account->refresh()->is_dormant);
        $this->assertSame(1, ApprovalRequest::count());

        $this->actingAs($this->director)->post(route('approvals.agree', ApprovalRequest::sole()))->assertSessionHasNoErrors();
        $this->assertFalse($account->refresh()->is_dormant);
        $this->assertFalse($account->isWatched());
    }

    public function test_the_money_of_a_client_who_died_goes_to_the_heirs_by_their_shares(): void
    {
        $account = $this->account(900000);
        $client = $account->client;
        $fixed = $this->openFixed(['client_id' => $client->id, 'principal_amount' => 100000, 'interest_rate' => 0]);
        $this->post(route('savings.estate.store', $client), ['died_on' => '2026-06-20', 'death_certificate_no' => 'DC-1'])->assertRedirect(route('savings.estate', $client));
        $this->post(route('savings.withdraw', $account), ['amount' => 1000])->assertSessionHasErrors();

        $heir = fn (string $name, float $share) => $this->post(route('clients.family.store', $client), ['full_name' => $name, 'relationship' => 'Child', 'heir_share' => $share]);
        $heir('Juma', 60)->assertSessionHasNoErrors();
        $heir('Neema', 50)->assertSessionHasErrors();
        $heir('Neema', 40)->assertSessionHasNoErrors();
        [$juma, $neema] = FamilyMember::orderBy('id')->pluck('id')->all();
        $this->get(route('savings.estate', $client))->assertOk()->assertSee(['Juma', 'Neema', $fixed->deposit_no]);
        $this->get(route('clients.show', $client))->assertOk()->assertSee('Open the estate');

        $this->post(route('savings.estate.gather', $client))->assertSessionHasNoErrors();
        $this->assertEquals([1000000, 'Closed'], [$account->refresh()->balance, $fixed->refresh()->status]);

        $pay = ['estate_letter_no' => 'COURT-9', 'ways' => [$juma => ['method' => 'Cash'], $neema => ['method' => 'Bank']]];
        $cashier = $this->createStaff($this->institution, 'Cashier');
        $this->actingAs($cashier)->post(route('savings.estate.pay', [$client, $account]), $pay)->assertSessionHasErrors('ways.'.$neema.'.reference');
        $pay['ways'][$neema]['reference'] = 'NMB-55';
        $this->actingAs($cashier)->post(route('savings.estate.pay', [$client, $account]), $pay);
        $this->assertEquals(1000000, $account->refresh()->balance);
        $this->actingAs($this->director)->post(route('approvals.agree', ApprovalRequest::sole()))->assertSessionHasNoErrors();

        $this->assertEquals([600000, 400000], SavingsTransaction::where('savings_account_id', $account->id)->where('type', 'Withdrawal')->orderBy('id')->pluck('amount')->map(fn ($amount) => (float) $amount)->all());
        $this->assertSame('Closed', $account->refresh()->status);
        $this->assertEquals(0, $this->balance('2000'));
        $this->get(route('savings.estate', $client))->assertOk()->assertSee('Paid out');
    }

    public function test_an_estate_waits_while_a_loan_is_owed_and_other_institutions_never_see_it(): void
    {
        $account = $this->account(100000);
        $client = $account->client;
        $this->createDisbursedLoan($this->institution, ['client_id' => $client->id]);
        $this->post(route('savings.estate.store', $client), ['died_on' => '2026-06-20', 'death_certificate_no' => 'DC-1']);
        $member = FamilyMember::create(['client_id' => $client->id, 'full_name' => 'Juma', 'relationship' => 'Child', 'heir_share' => 100, 'institution_id' => $this->institution->id]);

        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->post(route('savings.estate.pay', [$client, $account]), ['estate_letter_no' => 'X-1', 'ways' => [$member->id => ['method' => 'Cash']]])->assertSessionHasErrors('general');
        $this->assertEquals(100000, $account->refresh()->balance);

        $stranger = $this->createStaff($this->createInstitution('OTH'), 'Director');
        Tenant::clear();
        $this->actingAs($stranger)->get(route('savings.estate', $client))->assertNotFound();
        $this->get(route('savings.opening_form', $account))->assertNotFound();
        $this->get(route('savings.receipt', SavingsTransaction::withoutGlobalScopes()->first()->id))->assertNotFound();
    }

    public function test_every_paper_of_savings_and_deposits_opens(): void
    {
        $account = $this->account(20000);
        $this->post(route('savings.withdraw', $account), ['amount' => 5000])->assertSessionHasNoErrors()->assertSessionHas('receipt');
        $fixed = $this->openFixed();
        $this->post(route('savings.recurring_deposits.store'), ['client_id' => $account->client_id, 'interest_rate' => 5, 'installment_amount' => 10000, 'total_installments' => 6])->assertSessionHasNoErrors();
        $papers = [
            route('savings.opening_form', $account), route('savings.passbook', $account), route('savings.transactions', [$account, 'pdf' => 1]), route('savings.fixed_deposits.certificate', $fixed),
            route('savings.recurring_deposits.certificate', RecurringDeposit::sole()), ...SavingsTransaction::pluck('id')->map(fn (int $id) => route('savings.receipt', $id)),
        ];
        foreach ($papers as $paper) {
            $this->get($paper)->assertOk()->assertHeader('content-type', 'application/pdf');
        }
    }

    public function test_the_pages_of_savings_open_for_those_who_work_there(): void
    {
        $account = $this->account(20000);
        $recurring = $this->product(['type' => 'recurring_deposit', 'missed_fee' => 500]);
        foreach ([route('savings.index', ['sleep' => 'dormant']), route('savings.create'), route('savings.post_interest'), route('savings.interest_history'), route('savings.products.create'), route('savings.products.edit', $this->product), route('savings.products.show', $recurring), route('savings.show', $account)] as $page) {
            $this->get($page)->assertOk();
        }
    }
}

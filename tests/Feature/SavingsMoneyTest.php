<?php

namespace Tests\Feature;

use App\Models\ApprovalRequest;
use App\Models\ChargeApplication;
use App\Models\Institution;
use App\Models\InterestPosting;
use App\Models\InterestTax;
use App\Models\JournalEntryLine;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\SavingsTransaction;
use App\Models\User;
use App\Services\InterestOwed;
use App\Services\SavingsRates;
use App\Services\SavingsService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** What savings pay and cost, when accounts close, rates change and movements are taken back. */
class SavingsMoneyTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private SavingsProduct $product;

    private SavingsService $savings;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-01');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->actingAs($this->director);
        // At 10% a year 3,650,000 earns 1,000 a day.
        $this->product = SavingsProduct::create(['name' => 'Ordinary', 'code' => 'ORD', 'type' => 'savings', 'interest_rate' => 10, 'days_in_year' => '365', 'institution_id' => $this->institution->id, 'is_active' => true]);
        $this->savings = app(SavingsService::class);
    }

    private function account(float $amount = 0, array $attributes = []): SavingsAccount
    {
        $account = SavingsAccount::create(['account_no' => 'ACC-'.fake()->unique()->numerify('#####'), 'client_id' => $this->createClient($this->institution)->id, 'product_id' => $this->product->id, 'balance' => 0, 'status' => 'Active', 'opened_at' => now(), 'institution_id' => $this->institution->id, ...$attributes]);
        if ($amount > 0) {
            $this->savings->deposit($account, $amount, 'Cash', null, $this->director->id);
        }

        return $account->refresh();
    }

    private function postInterest(string $until, ?string $first = null): array
    {
        return $this->savings->postInterest($this->product->refresh()->unsetRelations(), CarbonImmutable::parse($until), $first ? CarbonImmutable::parse($first) : null, $this->director->id);
    }

    private function balance(string $code): float
    {
        return round((float) JournalEntryLine::whereHas('coa', fn ($query) => $query->where('code', $code))->sum(DB::raw('debit - credit')), 2);
    }

    private function assertBooksBalance(): void
    {
        $this->assertEqualsWithDelta(0, DB::table('journal_entry_lines')->sum(DB::raw('debit - credit')), 0.001);
        $this->assertEqualsWithDelta(-(float) DB::table('savings_accounts')->sum('balance'), $this->balance('2000'), 0.01);
    }

    private function taxed(): void
    {
        $this->post(route('savings.interest_tax.rate'), ['rate' => 10])->assertSessionHasNoErrors();
    }

    public function test_closing_pays_the_interest_since_the_last_posting_less_its_tax(): void
    {
        $this->taxed();
        $account = $this->account(3650000);
        $this->travelTo('2026-07-11');
        $this->postInterest('2026-07-10', '2026-07-01');
        $this->assertEquals(3659000, $account->refresh()->balance);

        $this->travelTo('2026-07-21');
        $this->post(route('savings.close', $account), ['payment_method' => 'Cash'])->assertSessionHasNoErrors();

        // Ten more days on 3,659,000: 10,024.66, of which 1,002 is tax.
        $paid = (float) SavingsTransaction::where('type', 'Withdrawal')->sole()->amount;
        $this->assertEqualsWithDelta(3659000 + 10024.66 - 1002, $paid, 0.01);
        $this->assertEquals([0.0, 'Closed'], [(float) $account->refresh()->balance, $account->status]);
        $this->assertEqualsWithDelta(2002, InterestTax::sum('tax'), 0.01);
        $this->assertBooksBalance();
    }

    public function test_an_account_opened_and_closed_the_same_day_earns_nothing(): void
    {
        $account = $this->account(100000);
        $this->post(route('savings.close', $account), ['payment_method' => 'Cash'])->assertSessionHasNoErrors();
        $this->assertEquals(100000, SavingsTransaction::where('type', 'Withdrawal')->sole()->amount);
        $this->assertDatabaseMissing('savings_transactions', ['type' => 'Interest']);
    }

    public function test_a_new_rate_leaves_the_days_before_it_alone_and_savers_hear_of_it_first(): void
    {
        $account = $this->account(3650000);
        $url = route('savings.products.update', $this->product);
        $form = ['name' => 'Ordinary', 'type' => 'savings', 'interest_rate' => 2, 'days_in_year' => 365, 'is_active' => 1];

        $this->put($url, $form)->assertSessionHasErrors('rate_from');
        $this->assertEquals(10, $this->product->refresh()->interest_rate);
        $this->put($url, $form + ['rate_from' => '2026-07-31'])->assertSessionHasNoErrors();
        $this->assertEquals(10, $this->product->refresh()->interest_rate);
        $this->assertDatabaseHas('outgoing_messages', ['client_id' => $account->client_id, 'status' => 'Waiting']);

        $this->travelTo('2026-08-10');
        app(SavingsRates::class)->refresh(CarbonImmutable::today());
        $this->assertEquals(2, $this->product->refresh()->interest_rate);
        $this->assertEquals(2, $account->refresh()->interest_rate);
        // Thirty days at 1,000 and ten at 200.
        $this->postInterest('2026-08-09', '2026-07-01');
        $this->assertEquals(3650000 + 30000 + 2000, $account->refresh()->balance);
    }

    public function test_a_better_rate_may_begin_today_but_never_yesterday(): void
    {
        $account = $this->account(3650000);
        $this->travelTo('2026-07-11');
        $form = ['name' => 'Ordinary', 'type' => 'savings', 'interest_rate' => 20, 'days_in_year' => 365, 'is_active' => 1];
        $this->put(route('savings.products.update', $this->product), $form + ['rate_from' => '2026-07-05'])->assertSessionHasErrors('rate_from');
        $this->put(route('savings.products.update', $this->product), $form + ['rate_from' => '2026-07-11'])->assertSessionHasNoErrors();
        $this->postInterest('2026-07-11', '2026-07-01');
        $this->assertEquals(3650000 + 10000 + 2000, $account->refresh()->balance);
    }

    public function test_a_reversed_deposit_earns_nothing_and_gives_back_what_it_earned(): void
    {
        $this->taxed();
        $account = $this->account(3650000);
        $wrong = $this->savings->deposit($account, 3650000, 'Cash', null, $this->director->id);
        $this->travelTo('2026-07-11');
        $this->postInterest('2026-07-10', '2026-07-01');
        $this->assertEquals(7300000 + 18000, $account->refresh()->balance);

        $this->post(route('savings.reverse', $wrong), ['reversal_reason' => 'Wrong account'])->assertSessionHasNoErrors();
        $this->assertEquals(3650000 + 9000, $account->refresh()->balance);
        $this->assertEquals(1000, InterestTax::sum('tax'));
        $this->assertEquals([10000.0, -1000.0, -3659000.0], [$this->balance('5000'), $this->balance('2510'), $this->balance('2000')]);

        $fresh = $this->savings->deposit($account, 1000000, 'Cash', null, $this->director->id);
        $this->travelTo('2026-07-16');
        $this->savings->reverse($fresh, 'Wrong account', $this->director->id);
        $this->travelTo('2026-07-21');
        $this->postInterest('2026-07-20');
        $this->assertEqualsWithDelta(3659000 + 10024.66 - 1002, $account->refresh()->balance, 0.01);
        $this->assertBooksBalance();
    }

    public function test_a_reversed_withdrawal_gives_back_its_fee_and_the_interest_it_cost(): void
    {
        $this->post(route('accounting.charges.store'), ['name' => 'Withdrawal', 'code' => 'WDR', 'charge_type' => 'flat', 'amount' => 1000, 'module' => 'savings', 'collection_type' => 'withdrawal', 'is_active' => 1])->assertSessionHasNoErrors();
        $account = $this->account(7301000);
        $wrong = $this->savings->withdraw($account, 3650000, 'Cash', null, $this->director->id);
        $this->travelTo('2026-07-11');
        $this->postInterest('2026-07-10', '2026-07-01');
        $this->assertEquals(3650000 + 10000, $account->refresh()->balance);

        $this->savings->reverse($wrong, 'Typed twice', $this->director->id);
        // As if it had stayed: ten days on 7,301,000.
        $this->assertEqualsWithDelta(7301000 + 20002.74, $account->refresh()->balance, 0.01);
        $this->assertSame('Returned', ChargeApplication::sole()->status);
        $this->assertSame(0.0, $this->balance('4200'));
        $this->assertBooksBalance();
    }

    public function test_a_deposit_behind_a_hold_is_not_reversed(): void
    {
        $account = $this->account();
        $deposit = $this->savings->deposit($account, 100000, 'Cash', null, $this->director->id);
        $this->post(route('savings.hold', $account), ['held_amount' => 100000, 'held_reason' => 'Security'])->assertSessionHasNoErrors();
        $this->post(route('savings.reverse', $deposit), ['reversal_reason' => 'Wrong account'])->assertSessionHasErrors('amount');
        $this->assertEquals(100000, $account->refresh()->balance);
    }

    public function test_posted_interest_is_undone_whole_and_posted_again(): void
    {
        $this->taxed();
        [$one, $two] = [$this->account(3650000), $this->account(7300000)];
        $this->travelTo('2026-07-11');
        $this->postInterest('2026-07-10', '2026-07-01');
        $posting = InterestPosting::sole();

        $this->post(route('savings.interest.undo', $posting), ['reason' => 'Wrong rate typed'])->assertSessionHasNoErrors();
        $this->assertEquals([3650000, 7300000], [(int) $one->refresh()->balance, (int) $two->refresh()->balance]);
        $this->assertEquals([0.0, 0.0, 0.0], [$this->balance('5000'), $this->balance('2510'), (float) InterestTax::sum('tax')]);
        $this->assertSame('Undone', $posting->refresh()->status);
        $this->post(route('savings.interest.undo', $posting), ['reason' => 'Wrong rate typed'])->assertSessionHasErrors('general');

        // The same days again, although nobody says when they began.
        $this->assertEquals(30000, $this->postInterest('2026-07-10')['interest']);
        $this->assertEquals(3659000, $one->refresh()->balance);

        $this->savings->withdraw($one, 3655000, 'Cash', null, $this->director->id);
        $again = InterestPosting::where('status', 'Posted')->sole();
        $this->post(route('savings.interest.undo', $again), ['reason' => 'Wrong rate typed'])->assertSessionHasErrors(['general' => 'The interest has already been taken out of '.$one->account_no.'.']);
        $this->assertEquals(7318000, $two->refresh()->balance);
        $this->assertBooksBalance();
    }

    public function test_a_bank_or_phone_reference_is_asked_and_used_once(): void
    {
        $account = $this->account(50000);
        $url = route('savings.deposit', $account);
        $this->post($url, ['amount' => 1000, 'payment_method' => 'Mobile_Money'])->assertSessionHasErrors('reference');
        $this->post($url, ['amount' => 1000, 'payment_method' => 'Mobile_Money', 'reference' => 'mp-77'])->assertSessionHasNoErrors();
        $this->post($url, ['amount' => 1000, 'payment_method' => 'Bank', 'reference' => 'MP-77 '])->assertSessionHasErrors('amount');
        $this->post(route('savings.withdraw', $account), ['amount' => 1000, 'payment_method' => 'Bank', 'reference' => 'MP-77'])->assertSessionHasErrors('amount');
        $this->assertEquals(51000, $account->refresh()->balance);

        // Once the first is reversed the number is free again.
        $this->savings->reverse(SavingsTransaction::where('payer_reference', 'MP-77')->sole(), 'Wrong account', $this->director->id);
        $this->post($url, ['amount' => 2000, 'payment_method' => 'Mobile_Money', 'reference' => 'MP-77'])->assertSessionHasNoErrors();
    }

    public function test_money_leaves_a_sleeping_account_only_with_a_second_person(): void
    {
        $account = $this->account(50000, ['is_dormant' => true, 'dormant_date' => '2026-06-01', 'opened_at' => '2025-01-01']);
        $account->update(['is_dormant' => true, 'woken_on' => null]);
        $cashier = $this->createStaff($this->institution, 'Cashier');

        $this->actingAs($cashier)->post(route('savings.withdraw', $account), ['amount' => 20000])->assertSessionHas('info');
        $this->post(route('savings.close', $account), ['payment_method' => 'Cash'])->assertSessionHas('info');
        $this->assertEquals(50000, $account->refresh()->balance);

        // A small deposit does not open the door.
        $this->post(route('savings.deposit', $account), ['amount' => 1000])->assertSessionHasNoErrors();
        $this->assertFalse($account->refresh()->is_dormant);
        $this->post(route('savings.withdraw', $account), ['amount' => 30000])->assertSessionHas('info');
        $this->assertEquals(51000, $account->refresh()->balance);

        $this->actingAs($this->director)->post(route('approvals.agree', ApprovalRequest::where('amount', 20000)->sole()))->assertSessionHasNoErrors();
        $this->assertEquals(31000, $account->refresh()->balance);
        $this->actingAs($cashier)->post(route('savings.withdraw', $account), ['amount' => 1000])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertEquals(30000, $account->refresh()->balance);
    }

    public function test_interest_savers_earned_is_a_cost_before_it_is_given(): void
    {
        $account = $this->account(3650000);
        $this->travelTo('2026-07-11');
        $this->post(route('savings.interest.cost'), ['way' => 'earned'])->assertSessionHasNoErrors();
        $this->assertEquals([10000.0, -10000.0], [$this->balance('5000'), $this->balance('2400')]);

        $this->postInterest('2026-07-10', '2026-07-01');
        app(InterestOwed::class)->post($this->institution->id, CarbonImmutable::yesterday());
        $this->assertEquals([10000.0, 0.0], [$this->balance('5000'), $this->balance('2400')]);

        $this->travelTo('2026-07-13');
        $this->artisan('portfolio:maintenance')->assertSuccessful();
        $this->assertEqualsWithDelta(-2005.48, $this->balance('2400'), 0.01);
        $this->post(route('savings.interest.cost'), ['way' => 'paid'])->assertSessionHasNoErrors();
        $this->assertEquals(0.0, $this->balance('2400'));
        $this->assertEquals(3660000, $account->refresh()->balance);
        $this->assertBooksBalance();
    }
}

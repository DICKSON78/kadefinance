<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Dividend;
use App\Models\Institution;
use App\Models\InterestTax;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\ShareAccount;
use App\Models\ShareMovement;
use App\Models\ShareProduct;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class SharesTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private ShareProduct $product;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-01 09:00:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->product = $this->shares();
        $this->actingAs($this->director);
    }

    /** @param  array<string, mixed>  $values */
    private function shares(array $values = []): ShareProduct
    {
        $product = ShareProduct::create($values + ['institution_id' => $this->institution->id, 'name' => 'Member shares', 'total_shares' => 1000, 'min_shares' => 5, 'max_shares' => 600, 'is_active' => true]);
        $product->prices()->create(['starts_on' => '2000-01-01', 'price' => 1000]);

        return $product;
    }

    private function savingsOf(Client $client, float $balance): SavingsAccount
    {
        $product = SavingsProduct::firstOrCreate(['institution_id' => $this->institution->id, 'code' => 'SAV'], ['name' => 'Savings', 'interest_rate' => 0, 'interest_method' => 'Daily_Balance', 'is_active' => true]);

        return SavingsAccount::create(['institution_id' => $this->institution->id, 'client_id' => $client->id, 'product_id' => $product->id, 'account_no' => 'S-'.uniqid(), 'balance' => $balance, 'status' => 'Active']);
    }

    /** @param  array<string, mixed>  $values */
    private function buy(Client $client, int $shares, array $values = []): ShareAccount
    {
        $this->post(route('savings.shares.buy'), $values + ['share_product_id' => $this->product->id, 'client_id' => $client->id, 'shares' => $shares, 'moved_on' => today()->toDateString(), 'payment_method' => 'Cash'])->assertSessionHasNoErrors();

        return ShareAccount::where('client_id', $client->id)->sole();
    }

    public function test_shares_are_paid_from_savings_and_become_capital(): void
    {
        $this->product->update(['buy_fee_pct' => 2]);
        $client = $this->createClient($this->institution);
        $savings = $this->savingsOf($client, 50000);

        $account = $this->buy($client, 10, ['payment_method' => 'Savings', 'savings_account_id' => $savings->id]);

        $this->assertSame([10, 10000.0, 39800.0], [$account->shares, (float) $account->paid_in, (float) $savings->fresh()->balance]);
        $this->assertJournal(['2000' => 10200, '3000' => -10000, '4200' => -200], 'share_movement');
    }

    public function test_the_limits_of_the_shares_are_kept(): void
    {
        $client = $this->createClient($this->institution);
        $try = fn (Client $client, int $shares) => $this->post(route('savings.shares.buy'), ['share_product_id' => $this->product->id, 'client_id' => $client->id, 'shares' => $shares, 'moved_on' => today()->toDateString(), 'payment_method' => 'Cash'])->assertSessionHasErrors('general');
        $try($client, 4);
        $try($client, 601);
        $this->buy($client, 600);
        $try($this->createClient($this->institution), 401);

        $this->assertSame(1, ShareMovement::count());
    }

    public function test_shares_go_back_at_the_price_of_the_day(): void
    {
        $account = $this->buy($this->createClient($this->institution), 20);
        $this->post(route('savings.shares.products.price', $this->product), ['starts_on' => '2026-08-01', 'price' => 1500])->assertSessionHasNoErrors();
        $this->travelTo('2026-08-02 09:00:00');

        $this->post(route('savings.shares.sell', $account), ['shares' => 16, 'payment_method' => 'Bank'])->assertSessionHasErrors('general');
        $this->post(route('savings.shares.sell', $account), ['shares' => 10, 'payment_method' => 'Bank'])->assertSessionHasNoErrors();

        $this->assertSame([10, 10000.0], [$account->fresh()->shares, (float) $account->fresh()->paid_in]);
        $this->assertJournal(['3000' => 10000, '3100' => 5000, '1100' => -15000], 'share_movement', ShareMovement::where('type', 'Sold')->sole()->id);
    }

    public function test_shares_stay_while_they_are_locked_or_the_member_owes(): void
    {
        $this->product->update(['lock_days' => 30, 'keep_while_loan' => true]);
        $client = $this->createClient($this->institution);
        $account = $this->buy($client, 10);
        $sell = fn () => $this->post(route('savings.shares.sell', $account), ['shares' => 10, 'payment_method' => 'Cash']);

        $sell()->assertSessionHasErrors(['general' => 'Shares are kept for 30 days. 0 can be given back today.']);
        $this->travel(30)->days();
        $loan = $this->createDisbursedLoan($this->institution, ['client_id' => $client->id]);
        $sell()->assertSessionHasErrors('general');
        $loan->update(['status' => 'Paid']);
        $sell()->assertSessionHasNoErrors();
        $this->assertSame(0, $account->fresh()->shares);
    }

    public function test_only_the_newest_movement_is_reversed_and_the_books_follow(): void
    {
        $client = $this->createClient($this->institution);
        $savings = $this->savingsOf($client, 50000);
        $from = ['payment_method' => 'Savings', 'savings_account_id' => $savings->id];
        $account = $this->buy($client, 10, $from);
        $this->buy($client, 5, $from);
        [$first, $second] = ShareMovement::orderBy('id')->get()->all();

        $this->post(route('savings.shares.reverse', $first), ['reason' => 'Wrong member'])->assertSessionHasErrors('general');
        $this->post(route('savings.shares.reverse', $second), ['reason' => 'Wrong member'])->assertSessionHasNoErrors();

        $this->assertSame([10, 40000.0], [$account->fresh()->shares, (float) $savings->fresh()->balance]);
        $this->assertJournal(['2000' => -5000, '3000' => 5000], 'share_movement_reversal');
    }

    public function test_a_dividend_follows_shares_and_days_to_the_last_shilling(): void
    {
        $this->travelTo('2026-01-01 09:00:00');
        $early = $this->createClient($this->institution);
        $savings = $this->savingsOf($early, 100);
        $this->buy($early, 10, ['savings_account_id' => $savings->id]);
        $this->travelTo('2026-01-11 09:00:00');
        $late = $this->createClient($this->institution);
        $late->update(['is_tax_exempt' => true]);
        $this->buy($late, 10);
        $gone = $this->createClient($this->institution);
        $this->buy($gone, 10);
        $gone->update(['is_active' => false]);
        $this->travelTo('2026-02-01 09:00:00');

        // 10 shares for 20 days against 10 shares for 10 days.
        $this->post(route('savings.dividends.store'), ['share_product_id' => $this->product->id, 'starts_on' => '2026-01-01', 'ends_on' => '2026-01-20', 'amount' => 1000, 'tax_pct' => 10])->assertSessionHasNoErrors();
        $dividend = Dividend::sole();
        $this->assertSame([[200, 667.0, 67.0], [100, 333.0, 0.0]], $dividend->lines->map(fn ($line) => [$line->share_days, (float) $line->amount, (float) $line->tax])->all());
        $this->assertSame('Draft', $dividend->status);
        $this->post(route('savings.dividends.store'), ['share_product_id' => $this->product->id, 'starts_on' => '2026-01-20', 'ends_on' => '2026-01-31', 'amount' => 1000, 'tax_pct' => 0])->assertSessionHasErrors('general');

        $this->post(route('savings.dividends.approve', $dividend))->assertSessionHasNoErrors();
        $this->assertJournal(['3100' => 1000, '2660' => -1000], 'dividend');
        $this->assertSame([700.0, 'Approved'], [(float) $savings->fresh()->balance, $dividend->fresh()->status]);
        $this->assertJournal(['2660' => 667, '2510' => -67, '2000' => -600], 'dividend_payment');
        $this->assertSame([67.0, 10.0], [(float) InterestTax::sole()->tax, (float) InterestTax::sole()->rate]);

        $line = $dividend->lines()->whereNull('paid_on')->sole();
        $this->post(route('savings.dividends.pay', $line), ['payment_method' => 'Mobile_Money'])->assertSessionHasNoErrors();
        $this->post(route('savings.dividends.pay', $line), ['payment_method' => 'Mobile_Money'])->assertSessionHasErrors('general');
        $this->assertJournal(['2660' => 333, '1400' => -333], 'dividend_payment', $line->id);
        $this->assertSame('Paid', $dividend->fresh()->status);
    }

    public function test_shares_held_too_briefly_earn_nothing(): void
    {
        $this->product->update(['dividend_days' => 30]);
        $this->travelTo('2026-01-15 09:00:00');
        $this->buy($this->createClient($this->institution), 10);
        $this->travelTo('2026-02-01 09:00:00');

        $this->post(route('savings.dividends.store'), ['share_product_id' => $this->product->id, 'starts_on' => '2026-01-01', 'ends_on' => '2026-01-31', 'amount' => 1000, 'tax_pct' => 0])->assertSessionHasErrors('general');
        $this->assertSame(0, Dividend::count());
    }

    public function test_pages_open_for_those_who_may_and_stay_inside_the_institution(): void
    {
        $account = $this->buy($this->createClient($this->institution), 10);
        $this->post(route('savings.shares.products.store'), ['name' => 'Gold', 'total_shares' => 100, 'min_shares' => 1, 'price' => 5000])->assertSessionHasNoErrors();
        $this->travel(2)->days();
        $this->post(route('savings.dividends.store'), ['share_product_id' => $this->product->id, 'starts_on' => '2026-06-01', 'ends_on' => today()->toDateString(), 'amount' => 1000, 'tax_pct' => 0])->assertSessionHasNoErrors();
        $dividend = Dividend::sole();
        foreach ([route('savings.shares'), route('savings.shares.show', $account), route('savings.dividends'), route('savings.dividends.show', $dividend)] as $url) {
            $this->get($url)->assertOk();
        }
        $this->assertStringContainsString($account->account_no, $this->get(route('savings.shares', ['export' => 'csv']))->streamedContent());

        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'));
        $this->get(route('savings.shares'))->assertOk();
        $this->post(route('savings.shares.buy'), [])->assertForbidden();
        $this->post(route('savings.dividends.approve', $dividend))->assertForbidden();

        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));
        $this->get(route('savings.shares.show', $account->id))->assertNotFound();
        $this->post(route('savings.dividends.pay', $dividend->lines()->withoutGlobalScopes()->first()->id), ['payment_method' => 'Bank'])->assertNotFound();
    }
}

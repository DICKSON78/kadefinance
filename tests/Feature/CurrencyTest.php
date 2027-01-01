<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\BankAccount;
use App\Models\Client;
use App\Models\ExchangeRate;
use App\Models\Institution;
use App\Models\JournalEntryLine;
use App\Models\Loan;
use App\Models\LoanAdjustment;
use App\Models\LoanProduct;
use App\Models\LoanRepayment;
use App\Models\SystemLog;
use App\Models\User;
use App\Services\AuditChecks;
use App\Services\Currencies;
use App\Services\LoanBook;
use App\Services\LoanPayouts;
use App\Services\MoneyAccounts;
use App\Services\RateSource;
use App\Services\Reconciliations;
use App\Services\RepaymentService;
use App\Support\ReportPeriod;
use App\Support\Tenant;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class CurrencyTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private LoanProduct $product;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-10 10:00');
        Http::preventStrayRequests();
        $this->institution = $this->createInstitution();
        $this->actingAs($this->director = $this->createStaff($this->institution, 'Director'));
        $this->client = $this->createClient($this->institution);
        $this->rate(2500, '2026-07-01');
        $this->product = $this->createLoanProduct($this->institution, ['currency' => 'USD', 'processing_fee_pct' => 2]);
    }

    private function rate(float $rate, ?string $day = null, bool $sure = false): void
    {
        $this->post(route('accounting.currencies.store'), ['currency' => 'USD', 'rate' => $rate, 'starts_on' => $day ?? today()->toDateString(), 'sure' => $sure ? 1 : 0])->assertSessionHasNoErrors();
    }

    /** USD 1,000 over three months. */
    private function apply(array $changes = []): Loan
    {
        $this->post(route('loans.store'), ['client_id' => $this->client->id, 'product_id' => $this->product->id, 'applied_amount' => 2500000, 'tenor' => 3, 'payout_method' => 'Cash', ...$changes])->assertSessionHasNoErrors();

        return Loan::latest('id')->first();
    }

    private function paidOut(?string $day = null): Loan
    {
        $loan = $this->apply();
        $loan->update(['status' => 'Approved']);
        app(LoanPayouts::class)->payOut($loan, Carbon::parse($day ?? today()), 'Cash', $this->director->id);

        return $loan->fresh();
    }

    /** The books, the installments and the portfolio on any day say the same about a loan. */
    private function assertAgrees(Loan $loan): void
    {
        $owed = (float) $loan->schedules()->get()->sum(fn ($row) => $row->principal - $row->paid_principal);
        $this->assertEqualsWithDelta($owed, $this->accountBalanceOf('1500'), 0.01);
        $this->assertEqualsWithDelta($owed, app(LoanBook::class)->at(today())->sum('principal'), 0.01);
    }

    private function accountBalanceOf(string $code): float
    {
        return round((float) JournalEntryLine::whereHas('coa', fn ($query) => $query->where('code', $code))->whereHas('journal', fn ($query) => $query->where('status', 'Posted'))->selectRaw('SUM(debit) - SUM(credit) as held')->value('held'), 2);
    }

    public function test_an_application_keeps_its_dollars_while_the_rate_moves(): void
    {
        $loan = $this->apply();
        $this->assertSame(['USD', 'USD 1,000.00'], [$loan->currency, $loan->say($loan->applied_amount)]);

        $this->rate(2600);
        $loan->refresh();
        $this->assertEquals([2600000, 2600000, 52000, 2600], [$loan->applied_amount, $loan->approved_amount, $loan->processing_fee, $loan->fx_rate]);
        $this->assertEquals(2600000, $loan->schedules->sum('principal'));

        $loan->update(['status' => 'Approved']);
        app(LoanPayouts::class)->payOut($loan, today(), 'Cash', $this->director->id);
        $this->assertJournal(['1500' => 2600000, '1000' => -2548000, '4200' => -52000], 'loan_disbursement', $loan->id);
        $this->get(route('loans.show', $loan))->assertOk()->assertSee('USD 1,000.00');
        $this->get(route('loans.agreement', $loan))->assertOk();
        $this->get(route('loans.create'))->assertOk();
    }

    public function test_what_is_unpaid_follows_the_rate_and_the_difference_is_a_gain_or_a_loss(): void
    {
        $loan = $this->paidOut();
        $this->travelTo('2026-08-10 10:00');
        $this->rate(2600);
        $this->assertEquals(-100000, $this->accountBalanceOf('4500'));
        $this->assertEquals(2600000, $loan->fresh()->outstandingPrincipal);
        $this->assertAgrees($loan);

        // One installment of a third and 10% interest, USD 433.33.
        $this->post(route('loans.repay', $loan), ['amount' => 1126667, 'payment_method' => 'Cash', 'payment_date' => '2026-08-10'])->assertSessionHasNoErrors();
        $this->assertAgrees($loan);
        $paid = LoanRepayment::sole();
        $this->assertSame('USD 433.33', $loan->fresh()->say($paid->amount, (float) $paid->fx_rate));

        $this->travelTo('2026-08-20 10:00');
        $this->rate(2340);
        $this->assertAgrees($loan);
        // USD 666.67 of principal lost 260 shillings each.
        $this->assertEqualsWithDelta(173333, $this->accountBalanceOf('6820'), 2);
        $this->assertEqualsWithDelta(866.67, Currencies::amount($loan->fresh()->outstanding_balance, 2340), 0.01);
        $this->get(route('loans.repayments.receipt', $paid))->assertOk();

        $payoff = app(RepaymentService::class)->payoffAmount($loan->fresh(), today());
        app(RepaymentService::class)->record($loan->fresh(), $payoff, today(), 'Cash');
        $this->assertSame('Paid', $loan->fresh()->status);
        $this->assertSame('USD 1,000.00', $loan->fresh()->say($loan->approved_amount, $loan->fresh()->rateAtPayout()));
        $this->assertEquals(0, $this->accountBalanceOf('1500'));
    }

    public function test_a_rate_or_a_payment_of_an_earlier_day_is_counted_on_that_day(): void
    {
        $loan = $this->paidOut();
        $this->travelTo('2026-08-15 10:00');
        $this->rate(2600);
        app(RepaymentService::class)->record($loan->fresh(), 500000, today(), 'Cash');
        // A payment before the rate changed is worth more dollars, and the rest is counted again.
        app(RepaymentService::class)->record($loan->fresh(), 250000, '2026-08-12', 'Cash');
        $this->assertEqualsWithDelta(1300 - 100 - 500000 / 2600, Currencies::amount($loan->fresh()->outstanding_balance, 2600), 0.02);
        $this->assertAgrees($loan);

        // The rate of the 11th was forgotten, and the one of today was wrong.
        $this->rate(2550, '2026-08-11');
        $this->assertEqualsWithDelta(1300 - 250000 / 2550 - 500000 / 2600, Currencies::amount($loan->fresh()->outstanding_balance, 2600), 0.02);
        $this->rate(2580);
        $this->assertEquals(2580, $loan->fresh()->fx_rate);
        $this->assertEqualsWithDelta(1300 - 250000 / 2550 - 500000 / 2580, Currencies::amount($loan->fresh()->outstanding_balance, 2580), 0.02);
        $this->assertSame(2, LoanAdjustment::where('kind', LoanAdjustment::RESTATE)->standing()->count());
        $this->assertAgrees($loan);

        // Taking a payment back leaves the rates in place.
        app(RepaymentService::class)->reverse(LoanRepayment::orderBy('payment_date')->first(), 'Wrong loan', $this->director->id);
        $this->assertEqualsWithDelta(1300 - 500000 / 2580, Currencies::amount($loan->fresh()->outstanding_balance, 2580), 0.02);
        $this->assertAgrees($loan);
        $this->post(route('loans.adjustments.cancel', LoanAdjustment::first()), ['reason' => 'No'])->assertSessionHasErrors('general');
    }

    public function test_a_payout_written_late_goes_through_the_rates_since_and_can_be_undone(): void
    {
        $this->rate(2600, '2026-07-05');
        $this->client->update(['created_at' => '2026-06-01']);
        $loan = $this->apply(['application_date' => '2026-07-01', 'applied_amount' => 2600000]);
        $loan->update(['status' => 'Approved']);
        app(LoanPayouts::class)->payOut($loan, Carbon::parse('2026-07-02'), 'Cash', $this->director->id);
        $loan->refresh();
        $this->assertEquals([2500000, 2600], [$loan->disbursed_amount, $loan->fx_rate]);
        $this->assertEquals(2600000, $loan->outstandingPrincipal);
        $this->assertAgrees($loan);

        app(LoanPayouts::class)->undo($loan, 'Never arrived', $this->director->id);
        $loan->refresh();
        $this->assertEquals(['Approved', 2600000, 2600], [$loan->status, $loan->approved_amount, $loan->fx_rate]);
        $this->assertEquals([0, 0, 0], [$this->accountBalanceOf('1500'), $this->accountBalanceOf('1000'), $this->accountBalanceOf('4500') + $this->accountBalanceOf('6820')]);
    }

    public function test_a_dollar_account_holds_dollars(): void
    {
        $this->post(route('accounting.money.open'), ['kind' => 'Bank', 'name' => 'CRDB dollars', 'provider' => 'crdb', 'account_number' => '0250111222333', 'currency' => 'USD'])->assertSessionHasNoErrors();
        $account = BankAccount::where('currency', 'USD')->sole();
        $in = ['to_coa_id' => $account->coa_id, 'source' => 'owners', 'amount' => 2500000, 'moved_on' => today()->toDateString()];
        $this->post(route('accounting.money.in'), $in)->assertSessionHasErrors('fx_amount');
        $this->post(route('accounting.money.in'), [...$in, 'fx_amount' => 1000])->assertSessionHasNoErrors();
        $money = app(MoneyAccounts::class);
        $held = fn (): array => [$money->foreign([$account->coa_id])[$account->coa_id], $money->balance($account->coa_id)];
        $this->assertEquals([1000, 2500000], $held());

        $this->rate(2600);
        $this->assertEquals([1000, 2600000], $held());
        $this->assertEquals(100000, ExchangeRate::latest('id')->first()->gain);

        // A borrower pays USD 100 into it, and it is taken back: the same dollars leave.
        $loan = $this->paidOut();
        $this->post(route('loans.repay', $loan), ['amount' => 260000, 'payment_method' => 'Bank', 'reference' => 'FT77', 'payment_date' => today()->toDateString(), 'money_account_id' => $account->id])->assertSessionHasNoErrors();
        $this->assertEquals([1100, 2860000], $held());
        $this->travelTo('2026-07-11 10:00');
        $this->rate(2500);
        app(RepaymentService::class)->reverse(LoanRepayment::sole(), 'Bounced', $this->director->id);
        $this->assertEquals(1000, $held()[0]);

        // Sold below our rate: the loss shows at once.
        $bank = BankAccount::where('kind', 'Bank')->where('is_main', true)->sole();
        $this->post(route('accounting.money.between'), ['from_coa_id' => $account->coa_id, 'to_coa_id' => $bank->coa_id, 'amount' => 980000, 'fx_amount' => 400, 'moved_on' => today()->toDateString()])->assertSessionHasNoErrors();
        $this->assertEquals([600, 1500000], $held());

        // The bank speaks of dollars, and never saw the rate change.
        $items = app(Reconciliations::class)->items($account->coa_id, '2026-07-01', today()->toDateString());
        $this->assertEqualsWithDelta(600, $items->sum(fn (JournalEntryLine $line) => $line->moved()), 0.001);
        $this->post(route('accounting.money.main', $account))->assertSessionHasErrors('general');
        $this->get(route('accounting.money.accounts'))->assertOk()->assertSee('USD 600.00');
        $this->get(route('accounting.reconciliation.create', ['coa_id' => $account->coa_id]))->assertOk();
    }

    public function test_a_rate_far_from_the_last_one_is_asked_about_and_an_old_one_is_reported(): void
    {
        $this->post(route('accounting.currencies.store'), ['currency' => 'USD', 'rate' => 25, 'starts_on' => today()->toDateString()])->assertSessionHasErrors('general');
        $this->paidOut();
        $period = new ReportPeriod(CarbonImmutable::parse('2026-07-01'), CarbonImmutable::parse('2026-07-31'));
        $this->assertCount(1, app(AuditChecks::class)->run('rates', $this->institution->id, $period));
        $this->rate(3000, sure: true);
        $this->assertCount(0, app(AuditChecks::class)->run('rates', $this->institution->id, $period));
        $this->assertCount(0, app(AuditChecks::class)->run('loan_ledger', $this->institution->id, $period));
        $this->get(route('accounting.currencies'))->assertOk()->assertSee('Bob Client')->assertSee('3,000.00');
        $this->post(route('loans.products.store'), ['name' => 'Euro loan', 'code' => 'EUR1', 'currency' => 'EUR', 'interest_method' => 'flat', 'interest_rate' => 5, 'min_amount' => 1000, 'max_amount' => 9000000, 'min_duration' => 1, 'max_duration' => 12])->assertSessionHasErrors('currency');
    }

    public function test_the_open_source_brings_the_rates_in_every_day(): void
    {
        $this->post(route('accounting.currencies.store'), ['currency' => 'KES', 'rate' => 20, 'starts_on' => '2026-07-01']);
        app(RateSource::class)->choose($this->institution, RateSource::OPEN, ['USD', 'KES', 'EUR']);
        $say = fn (string $date) => ['date' => $date, 'tzs' => ['usd' => 0.0004, 'kes' => 0.001, 'eur' => 1 / 2950]];
        Http::fake(['cdn.jsdelivr.net/*' => Http::response('down', 503), 'latest.currency-api.pages.dev/*' => Http::sequence()->push($say('2026-07-09'))->push($say('2026-06-20'))]);
        auth()->logout();

        app(RateSource::class)->updateAll();
        $this->assertEqualsWithDelta(2950, Currencies::rate($this->institution->id, 'EUR'), 0.01);
        $this->assertSame('Open source 2026-07-09', ExchangeRate::where('currency', 'USD')->whereDate('starts_on', '2026-07-10')->sole()->source);
        // The shilling of Kenya cannot be worth fifty times more overnight: nothing changes and somebody is told.
        $this->assertEquals(20, Currencies::rate($this->institution->id, 'KES'));
        $this->assertStringContainsString('KES was not taken', $this->director->notifications()->sole()->data['body']);
        Http::assertSent(fn ($request) => $request->hasHeader('User-Agent', 'exchange-client/1.0') && $request->data() === []);

        // An old list is not the rate of the day.
        $this->travelTo('2026-07-11 08:10');
        $this->app->forgetInstance(RateSource::class);
        app(RateSource::class)->updateAll();
        $this->assertSame(0, ExchangeRate::whereDate('starts_on', '2026-07-11')->count());
    }

    public function test_the_bank_of_tanzania_gives_its_mean_and_a_rate_by_hand_stays(): void
    {
        $row = fn (string $code, string $buy, string $sell, string $mean): string => "<tr><td>1</td><td style=\"text-align:right\">{$code}</td><td>{$buy}</td><td>{$sell}</td><td>{$mean}</td><td>10-Jul-26</td></tr>";
        Http::fake(['www.bot.go.tz/*' => Http::response('<table><tr><th>S/NO</th></tr>'.$row('USD', '2,570.00', '2,590.00', '2,580.0000').$row('ZMK', '122', '124', '123').$row('EUR', '2900', '2950', '99').'</table>')]);
        $this->post(route('accounting.currencies.source'), ['source' => RateSource::BOT, 'currencies' => ['USD', 'ZMW', 'EUR']])->assertSessionHas('info');
        $this->assertEquals([2580, 123], [Currencies::rate($this->institution->id, 'USD'), Currencies::rate($this->institution->id, 'ZMW')]);
        $this->assertNull(Currencies::latest($this->institution->id, 'EUR'));

        $this->rate(2590);
        $this->post(route('accounting.currencies.refresh'))->assertSessionHasNoErrors();
        $this->assertEquals(2590, Currencies::rate($this->institution->id, 'USD'));
    }

    public function test_an_open_page_brings_new_rates_in_by_itself_and_leaves_the_source_in_peace(): void
    {
        app(RateSource::class)->choose($this->institution, RateSource::OPEN, ['USD']);
        $say = fn (string $date, float $rate) => ['date' => $date, 'tzs' => ['usd' => 1 / $rate]];
        Http::fake(['cdn.jsdelivr.net/*' => Http::sequence()->push($say('2026-07-09', 2510))->push($say('2026-07-10', 2520))->push('down', 503), 'latest.currency-api.pages.dev/*' => Http::response('down', 503)]);
        $this->get(route('accounting.currencies'))->assertOk()->assertSee('data-live="USD-rate"', false)->assertSee('images/flags/us.svg', false);
        $logs = SystemLog::count();

        $first = $this->postJson(route('accounting.currencies.live'))->assertOk()->assertJson(['read' => true])->json('stamp');
        $this->assertEqualsWithDelta(2510, Currencies::rate($this->institution->id, 'USD'), 0.01);
        // Nobody wrote it, and a page that asks every minute does not fill the log.
        $this->assertNull(ExchangeRate::whereDate('starts_on', '2026-07-10')->sole()->created_by);
        $this->assertSame([null, 'system'], array_values(AuditLog::where('action', 'RATE')->latest('id')->first()->only(['user_id', 'username'])));
        $this->assertSame($logs, SystemLog::count());

        $this->travel(1)->minutes();
        $this->postJson(route('accounting.currencies.live'))->assertJson(['stamp' => $first]);
        Http::assertSentCount(1);

        $this->travel(11)->minutes();
        $this->assertNotSame($first, $this->postJson(route('accounting.currencies.live'))->json('stamp'));
        $this->assertEqualsWithDelta(2520, Currencies::rate($this->institution->id, 'USD'), 0.01);

        $this->travel(11)->minutes();
        $this->postJson(route('accounting.currencies.live'))->assertJson(['read' => false]);
        $this->assertEqualsWithDelta(2520, Currencies::rate($this->institution->id, 'USD'), 0.01);
        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))->postJson(route('accounting.currencies.live'))->assertForbidden();
    }

    public function test_a_new_institution_has_every_currency_without_choosing_any(): void
    {
        $list = ['date' => '2026-07-10', 'tzs' => collect(Currencies::names())->keys()->mapWithKeys(fn (string $one, int $at) => [strtolower($one) => 1 / ($at + 20)])->all()];
        Http::fake(['cdn.jsdelivr.net/*' => Http::response($list)]);
        app(RateSource::class)->updateAll();

        // It registers after the hour's reading and finds them at once, without another question to the source.
        $other = $this->createInstitution('OTH');
        Tenant::clear();
        $this->actingAs($this->createStaff($other, 'Director'))->get(route('accounting.currencies'))->assertOk()->assertSee('US dollar')->assertSee('Japanese yen');
        $this->assertEqualsCanonicalizing(array_keys(Currencies::names()), array_keys(Currencies::rates($other->id)));
        Http::assertSentCount(1);

        // Whoever wants fewer, or writes them alone, is left in peace.
        app(RateSource::class)->choose($other, RateSource::OPEN, []);
        $this->assertSame([], RateSource::followed($other->id));
    }

    public function test_every_currency_has_a_flag(): void
    {
        foreach (['TZS', ...array_keys(Currencies::names())] as $currency) {
            $this->assertFileExists(public_path('images/flags/'.strtolower(substr($currency, 0, 2)).'.svg'));
        }
    }

    public function test_rates_belong_to_one_institution(): void
    {
        $other = $this->createInstitution('OTH');
        $this->assertNull(Currencies::latest($other->id, 'USD'));
        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))->get(route('accounting.currencies'))->assertForbidden();
    }
}

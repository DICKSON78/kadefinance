<?php

namespace Tests\Feature;

use App\Models\Collateral;
use App\Models\CollateralShortfall;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\Security;
use App\Services\CollateralCover;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class SecuritiesTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private Security $crdb;

    private Loan $loan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-01 09:00:00');
        $this->institution = $this->createInstitution();
        $this->actingAs($this->createStaff($this->institution, 'Director'));
        $this->post(route('loans.securities.store'), ['code' => 'CRDB', 'name' => 'CRDB Bank', 'kind' => 'Shares', 'lent_share' => 50, 'price_days' => 7, 'price' => 700])->assertSessionHasNoErrors();
        $this->crdb = Security::sole();
        // 300,000 owed; the first installment is not late yet.
        $this->loan = $this->createDisbursedLoan($this->institution, ['min_cover' => 100]);
    }

    private function pledge(float $units): Collateral
    {
        $this->post(route('loans.securities.pledge', $this->loan), ['security_id' => $this->crdb->id, 'quantity' => $units])->assertSessionHasNoErrors();

        return Collateral::latest('id')->first();
    }

    private function price(float $price): void
    {
        $this->post(route('loans.securities.prices'), ['priced_on' => today()->toDateString(), 'prices' => [$this->crdb->id => $price]])->assertSessionHasNoErrors();
    }

    public function test_a_price_drop_opens_a_shortfall_and_a_rise_ends_it(): void
    {
        $item = $this->pledge(1000);
        $this->assertSame([700000.0, 350000.0], [(float) $item->value, app(CollateralCover::class)->cover($this->loan)]);

        $this->travel(1)->days();
        $this->price(500);
        $this->assertSame([500000.0, 50000.0], [(float) $item->fresh()->value, (float) CollateralShortfall::whereNull('cured_on')->sole()->amount]);

        $this->travel(1)->days();
        $this->price(600);
        $this->assertFalse(CollateralShortfall::whereNull('cured_on')->exists());
    }

    public function test_an_old_price_counts_for_nothing(): void
    {
        $this->pledge(1000);
        $cover = app(CollateralCover::class);

        $this->assertSame(350000.0, $cover->cover($this->loan, today()->addDays(7)));
        $this->assertSame(0.0, $cover->cover($this->loan, today()->addDays(8)));
    }

    public function test_a_price_of_an_earlier_day_does_not_change_the_value(): void
    {
        $item = $this->pledge(1000);

        $this->post(route('loans.securities.prices'), ['priced_on' => today()->subDay()->toDateString(), 'prices' => [$this->crdb->id => 10]])->assertSessionHasNoErrors();

        $this->assertSame(700000.0, (float) $item->fresh()->value);
        $this->assertSame(700.0, $this->crdb->fresh()->latestPrice->price);
    }

    public function test_only_units_above_the_cover_can_be_given_back(): void
    {
        $this->loan->schedules()->update(['due_date' => today()->addMonth()->toDateString()]);
        $item = $this->pledge(1000);

        $this->post(route('loans.collaterals.release', $item), ['quantity' => 200])->assertSessionHasErrors('general');
        $this->assertSame([1, 1000.0], [Collateral::count(), $item->fresh()->quantity]);

        $this->post(route('loans.collaterals.release', $item), ['quantity' => 100])->assertSessionHasNoErrors();
        $back = Collateral::where('status', 'Released')->sole();
        $this->assertSame([100.0, 70000.0, 900.0, 630000.0], [$back->quantity, (float) $back->value, $item->fresh()->quantity, (float) $item->fresh()->value]);
    }

    public function test_some_units_can_be_sold_for_a_late_loan(): void
    {
        $this->travel(5)->days();
        $item = $this->pledge(1000);

        $this->post(route('loans.collaterals.sell', [$this->loan, $item]), ['sold_on' => today()->toDateString(), 'price' => 130000, 'quantity' => 200, 'payment_method' => 'Bank', 'reason' => 'Late'])->assertSessionHasNoErrors();

        $this->assertSame([800.0, 'Active'], [$item->fresh()->quantity, $item->fresh()->status]);
        $this->assertSame(200.0, Collateral::where('status', 'Sold')->sole()->quantity);
        $this->assertSame(130000.0, (float) $this->loan->repayments()->sole()->amount);
    }

    public function test_prices_come_from_a_file_and_an_unknown_name_stops_it(): void
    {
        $item = $this->pledge(1000);
        $send = fn (string $text) => $this->post(route('loans.securities.prices'), ['priced_on' => today()->toDateString(), 'file' => UploadedFile::fake()->createWithContent('prices.csv', $text)]);

        $send("Code;Price\ncrdb;710\nXYZ;5\n")->assertSessionHasErrors('file');
        $this->assertSame(700000.0, (float) $item->fresh()->value);

        $send("Code,Price\ncrdb,\"1,710\"\n")->assertSessionHasNoErrors();
        $this->assertSame(1710000.0, (float) $item->fresh()->value);
    }

    public function test_another_institution_and_other_roles_cannot_touch_prices(): void
    {
        $this->pledge(1000);
        $this->get(route('loans.securities'))->assertOk()->assertSee('CRDB');
        $this->get(route('loans.securities.show', $this->crdb))->assertOk()->assertSee($this->loan->loan_no);
        $this->get(route('loans.show', $this->loan))->assertOk()->assertSee('1,000 of CRDB Bank');

        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))->post(route('loans.securities.prices'), ['priced_on' => today()->toDateString(), 'prices' => [$this->crdb->id => 1]])->assertForbidden();

        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));
        $this->get(route('loans.securities.show', $this->crdb))->assertNotFound();
        $this->post(route('loans.securities.prices'), ['priced_on' => today()->toDateString(), 'prices' => [$this->crdb->id => 1]]);
        Tenant::clear();
        $this->assertSame(700.0, $this->crdb->fresh()->latestPrice->price);
    }
}

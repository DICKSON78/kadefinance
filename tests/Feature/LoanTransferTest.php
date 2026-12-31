<?php

namespace Tests\Feature;

use App\Models\FundingPartner;
use App\Models\Institution;
use App\Models\JournalEntryLine;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\LoanTransfer;
use App\Models\User;
use App\Services\LoanTransfers;
use App\Services\Partners;
use App\Services\RepaymentService;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class LoanTransferTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private FundingPartner $investor;

    private Loan $loan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-01 09:00:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->actingAs($this->director);
        $this->investor = FundingPartner::create(['institution_id' => $this->institution->id, 'name' => 'Investor', 'share_percent' => 0, 'interest_percent' => 100, 'is_active' => true]);
        $this->loan = $this->createDisbursedLoan($this->institution);
    }

    private function sell(array $changes = []): LoanTransfer
    {
        $this->post(route('accounting.sold_loans.store'), [
            'funding_partner_id' => $this->investor->id, 'loans' => [$this->loan->id], 'share_percent' => 100, 'interest_percent' => 90, 'fee_percent' => 50, 'price_percent' => 95, 'sells_on' => today()->toDateString(), ...$changes,
        ])->assertSessionHasNoErrors()->assertRedirect(route('accounting.sold_loans'));

        return LoanTransfer::latest('id')->first();
    }

    private function pay(float $amount, ?string $on = null): LoanRepayment
    {
        return app(RepaymentService::class)->record($this->loan->fresh(), $amount, $on ?? today(), 'Cash', createdBy: $this->director->id);
    }

    private function owed(): float
    {
        return app(Partners::class)->balance($this->investor);
    }

    /** The running account is worked out from the loans; the books must say the same. */
    private function assertBooksAgree(): void
    {
        $lines = JournalEntryLine::withoutGlobalScopes()->whereHas('coa', fn ($query) => $query->withoutGlobalScopes()->where('code', '2650'));

        $this->assertEqualsWithDelta($this->owed(), (float) $lines->sum('credit') - (float) $lines->sum('debit'), 0.01);
    }

    public function test_a_sale_takes_the_principal_off_the_books_and_shares_what_comes_in(): void
    {
        $this->pay(130000);
        $transfer = $this->sell();

        $this->assertSame([LoanTransfer::SOLD, 200000.0, 190000.0, -10000.0], [$transfer->status, $transfer->principal, $transfer->price, $transfer->gain()]);
        $this->assertJournal(['2650' => 190000, '6810' => 10000, '1500' => -200000], 'loan_sold');
        $this->assertSame(-190000.0, $this->owed());

        $this->travelTo('2027-04-01 09:00:00');
        $payment = $this->pay(130000);

        // All the principal and nine tenths of the interest are the investor's.
        $this->assertJournal(['1000' => 130000, '2650' => -127000, '4000' => -3000], 'loan_repayment', $payment->id);
        $this->assertSame(-63000.0, $this->owed());
        $this->assertBooksAgree();
        $this->get(route('accounting.partners.show', [$this->investor, 'from' => '2027-03-01', 'to' => '2027-04-01']))->assertOk()->assertSee('Bought 100% of a loan');
        $this->get(route('accounting.sold_loans'))->assertOk()->assertSee($this->loan->loan_no);
        $this->get(route('loans.show', $this->loan))->assertOk()->assertSee('Sold to');
    }

    public function test_the_loan_comes_back_and_is_all_ours_again(): void
    {
        $transfer = $this->sell(['share_percent' => 60, 'price_percent' => 110]);
        $this->assertJournal(['2650' => 198000, '1500' => -180000, '4710' => -18000], 'loan_sold');
        $this->pay(130000);

        $this->post(route('accounting.sold_loans.back', $transfer), ['returns_on' => '2027-03-01', 'return_price_percent' => 105])->assertSessionHasNoErrors();

        $transfer->refresh();
        $this->assertSame([LoanTransfer::RETURNED, 120000.0, 126000.0, 12000.0], [$transfer->status, $transfer->return_principal, $transfer->return_price, $transfer->gain()]);
        $this->assertJournal(['1500' => 120000, '2650' => -126000, '6810' => 6000], 'loan_bought_back');
        $before = $this->owed();
        $this->travelTo('2027-04-01 09:00:00');
        $payment = $this->pay(130000);
        $this->assertSame([0.0, $before], [(float) $payment->partner_principal, $this->owed()]);
        $this->assertBooksAgree();

        // It may be sold once more, and each buyer sees only its own time.
        $other = FundingPartner::create(['institution_id' => $this->institution->id, 'name' => 'Second', 'share_percent' => 0, 'interest_percent' => 100, 'is_active' => true]);
        $this->sell(['funding_partner_id' => $other->id, 'price_percent' => 100]);
        $this->travelTo('2027-05-01 09:00:00');
        $this->pay(130000);
        $this->assertSame([$before, 27000.0], [$this->owed(), app(Partners::class)->balance($other)]);
    }

    public function test_nothing_from_before_the_sale_can_be_undone(): void
    {
        $payment = $this->pay(130000);
        $this->sell();

        $this->post(route('loans.repayments.reverse', $payment), ['reason' => 'Wrong'])->assertSessionHasErrors();
        $this->assertNull($payment->fresh()->reversed_at);
        $sale = $this->loan->adjustments()->sole();
        $this->post(route('loans.adjustments.cancel', $sale), ['reason' => 'Wrong'])->assertSessionHasErrors();
        $this->assertNull($sale->fresh()->cancelled_at);
        $this->post(route('loans.chargeback', $payment), ['amount' => 1000, 'happened_on' => today()->toDateString(), 'reason' => 'Bank'])->assertSessionHasErrors();

        // A payment after it can be, and the investor's account follows.
        $before = $this->owed();
        $later = $this->pay(50000);
        $this->post(route('loans.repayments.reverse', $later), ['reason' => 'Wrong'])->assertSessionHasNoErrors();
        $this->assertSame($before, $this->owed());
        $this->assertBooksAgree();
    }

    public function test_a_sale_for_a_later_day_is_carried_out_by_the_nightly_run(): void
    {
        $transfer = $this->sell(['sells_on' => '2027-03-10']);
        $this->assertSame([LoanTransfer::WAITING, null], [$transfer->status, $this->loan->fresh()->funding_partner_id]);
        $this->assertFalse(app(LoanTransfers::class)->sellable()->exists());
        $this->pay(130000);

        $this->artisan('portfolio:maintenance')->assertSuccessful();
        $this->assertSame(LoanTransfer::WAITING, $transfer->fresh()->status);

        $this->travelTo('2027-03-10 01:00:00');
        $this->artisan('portfolio:maintenance')->assertSuccessful();
        $this->artisan('portfolio:maintenance')->assertSuccessful();

        $this->assertSame([LoanTransfer::SOLD, 200000.0], [$transfer->fresh()->status, $transfer->fresh()->principal]);
        $this->assertBooksAgree();
    }

    public function test_a_loan_paid_off_before_the_day_is_not_sold(): void
    {
        $transfer = $this->sell(['sells_on' => '2027-03-10']);
        $this->pay(app(RepaymentService::class)->payoffAmount($this->loan->fresh(), today()));

        $this->travelTo('2027-03-10 01:00:00');
        $this->artisan('portfolio:maintenance')->assertSuccessful();

        $this->assertSame([LoanTransfer::FAILED, 'The loan is not running'], [$transfer->fresh()->status, $transfer->fresh()->note]);
        $this->assertSame(0.0, $this->owed());
    }

    public function test_what_was_agreed_for_later_can_be_called_off_but_not_a_done_sale(): void
    {
        $transfer = $this->sell(['sells_on' => '2027-03-10']);
        $this->post(route('accounting.sold_loans.call_off', $transfer))->assertSessionHasNoErrors();
        $this->assertSame(LoanTransfer::CANCELLED, $transfer->fresh()->status);

        $sold = $this->sell();
        $this->post(route('accounting.sold_loans.call_off', $sold))->assertSessionHasErrors('general');
        $this->post(route('accounting.sold_loans.back', $sold), ['returns_on' => '2027-03-20', 'return_price_percent' => 100])->assertSessionHasNoErrors();
        $this->assertSame(LoanTransfer::RETURNING, $sold->fresh()->status);
        $this->post(route('accounting.sold_loans.call_off', $sold))->assertSessionHasNoErrors();
        $this->assertSame([LoanTransfer::SOLD, null], [$sold->fresh()->status, $sold->fresh()->returns_on]);
    }

    public function test_the_same_loan_is_not_sold_twice_and_a_bundle_is_sold_whole_or_not_at_all(): void
    {
        $this->sell();
        $free = $this->createDisbursedLoan($this->institution, ['product_id' => $this->loan->product_id]);

        $this->post(route('accounting.sold_loans.store'), [
            'funding_partner_id' => $this->investor->id, 'loans' => [$free->id, $this->loan->id], 'share_percent' => 100, 'interest_percent' => 100, 'fee_percent' => 0, 'price_percent' => 100, 'sells_on' => today()->toDateString(),
        ])->assertSessionHasErrors('general');

        $this->assertSame([1, null], [LoanTransfer::count(), $free->fresh()->funding_partner_id]);
        $this->get(route('accounting.sold_loans.create'))->assertOk()->assertSee($free->loan_no)->assertDontSee($this->loan->loan_no);
    }

    public function test_the_partner_gets_only_the_agreed_part_of_fees_and_late_charges(): void
    {
        $this->sell();
        $this->loan->schedules()->where('installment_no', 1)->update(['fees' => 10000, 'penalty' => 4000, 'total' => 144000, 'balance' => 144000]);

        $payment = $this->pay(144000);

        $this->assertSame(7000.0, (float) $payment->partner_fees);
        $this->assertJournal(['1000' => 144000, '2650' => -134000, '4000' => -3000, '4100' => -2000, '4200' => -5000], 'loan_repayment', $payment->id);
        $this->assertBooksAgree();
    }

    public function test_others_can_neither_sell_nor_reach_a_sale(): void
    {
        $transfer = $this->sell();

        $this->actingAs($this->createStaff($this->institution, 'Accountant'))->get(route('accounting.sold_loans'))->assertOk();
        $this->post(route('accounting.sold_loans.back', $transfer), ['returns_on' => today()->toDateString(), 'return_price_percent' => 1])->assertForbidden();

        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'))->post(route('accounting.sold_loans.back', $transfer), ['returns_on' => today()->toDateString(), 'return_price_percent' => 1])->assertNotFound();
        $this->post(route('accounting.sold_loans.store'), ['funding_partner_id' => $this->investor->id, 'loans' => [$this->loan->id], 'share_percent' => 100, 'interest_percent' => 90, 'fee_percent' => 50, 'price_percent' => 95, 'sells_on' => today()->toDateString()])->assertSessionHasErrors(['funding_partner_id', 'loans.0']);
    }
}

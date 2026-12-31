<?php

namespace Tests\Feature;

use App\Models\FundingPartner;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\LoanPause;
use App\Models\LoanRecovery;
use App\Models\PartnerPayment;
use App\Models\ProvisioningRule;
use App\Models\User;
use App\Services\Partners;
use App\Services\RepaymentService;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesInsuranceData;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** Money on written-off loans, pauses in payment, and loans shared with another lender. */
class LoanAfterlifeTest extends TestCase
{
    use CreatesInsuranceData, CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private RepaymentService $service;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-07-01 09:00:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->service = app(RepaymentService::class);
        $this->actingAs($this->director);
    }

    /** Paid out on 1 June: 130,000 due on 1 July, 1 August and 1 September. */
    private function loan(array $attributes = []): Loan
    {
        return $this->createDisbursedLoan($this->institution, ['product_id' => $this->createLoanProduct($this->institution, ['code' => uniqid()])->id, ...$attributes]);
    }

    private function writtenOff(array $attributes = []): Loan
    {
        $loan = $this->loan($attributes);
        $this->post(route('loans.writeoff', $loan), ['reason' => 'Moved away'])->assertSessionHasNoErrors();

        return $loan->refresh();
    }

    private function partner(array $attributes = []): FundingPartner
    {
        return FundingPartner::create(['institution_id' => $this->institution->id, 'name' => 'Umoja Bank', 'share_percent' => 40, 'interest_percent' => 50, 'is_active' => true, ...$attributes]);
    }

    /** @return list<string> */
    private function dueDates(Loan $loan): array
    {
        return $loan->schedules()->orderBy('installment_no')->get()->map(fn ($row) => $row->due_date->toDateString())->all();
    }

    private function pause(Loan $loan, array $data = []): void
    {
        $this->post(route('loans.pause.store', $loan), ['starts_on' => '2026-07-15', 'length' => 2, 'unit' => 'months', 'interest' => 'free', 'reason' => 'Floods', ...$data])->assertSessionHasNoErrors();
    }

    public function test_money_on_a_written_off_loan_is_income_and_the_loan_stays_written_off(): void
    {
        $loan = $this->writtenOff();

        $this->post(route('loans.repay', $loan), ['amount' => 50000, 'payment_date' => '2026-07-01', 'payment_method' => 'Bank', 'reference' => 'SLIP-'.__LINE__])->assertSessionHasNoErrors();
        $this->post(route('loans.repay', $loan), ['amount' => 100, 'payment_date' => '2026-07-01', 'payment_method' => 'Bank', 'reference' => $loan->recoveries()->sole()->reference])->assertSessionHasErrors('general');

        $recovery = LoanRecovery::sole();
        $this->assertJournal(['1100' => 50000, '4650' => -50000], 'loan_recovery', $recovery->id);
        $this->assertSame('Written_Off', $loan->fresh()->status);
        $this->get(route('loans.written_off'))->assertOk()->assertSee($loan->loan_no)->assertSee('280,000');
        $this->get(route('loans.show', $loan))->assertOk()->assertSee($recovery->receipt_no)->assertSee('Money recovered');
    }

    public function test_no_more_is_taken_than_was_owed_on_the_day_of_the_write_off(): void
    {
        $loan = $this->writtenOff();

        // 300,000 of principal and one month of interest; the interest of the months to come was never earned.
        $this->post(route('loans.repay', $loan), ['amount' => 330001, 'payment_date' => '2026-07-01', 'payment_method' => 'Bank', 'reference' => 'SLIP-'.__LINE__])->assertSessionHasErrors('general');
        $this->post(route('loans.repay', $loan), ['amount' => 330000, 'payment_date' => '2026-07-01', 'payment_method' => 'Bank', 'reference' => 'SLIP-'.__LINE__])->assertSessionHasNoErrors();
        $this->post(route('loans.repay', $loan), ['amount' => 1, 'payment_date' => '2026-07-01', 'payment_method' => 'Bank', 'reference' => 'SLIP-'.__LINE__])->assertSessionHasErrors('general');
    }

    public function test_a_recovery_recorded_by_mistake_is_reversed_once(): void
    {
        $loan = $this->writtenOff();
        $this->post(route('loans.repay', $loan), ['amount' => 50000, 'payment_date' => '2026-07-01', 'payment_method' => 'Bank', 'reference' => 'SLIP-'.__LINE__]);
        $recovery = LoanRecovery::sole();

        $this->post(route('loans.recoveries.reverse', $recovery), ['reason' => 'Wrong loan'])->assertSessionHasNoErrors();
        $this->post(route('loans.recoveries.reverse', $recovery), ['reason' => 'Again'])->assertSessionHasErrors('general');

        $this->assertSame([0.0, 0.0], [$this->accountBalance($this->institution, '4650'), $this->accountBalance($this->institution, '1100')]);
        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->post(route('loans.recoveries.reverse', $recovery), ['reason' => 'x'])->assertForbidden();
    }

    public function test_a_pause_moves_what_is_still_to_come_and_leaves_what_was_late(): void
    {
        $loan = $this->loan();
        $this->pause($loan);

        $this->assertSame(['2026-07-01', '2026-10-01', '2026-11-01'], $this->dueDates($loan));
        $this->assertSame([90000.0, '2026-11-01'], [(float) $loan->schedules()->sum('interest'), $loan->fresh()->maturity_date->toDateString()]);
        $this->assertFalse((bool) $loan->fresh()->is_restructured);
    }

    public function test_a_pause_with_interest_adds_the_interest_of_that_time(): void
    {
        $loan = $this->loan();
        $this->pause($loan, ['interest' => 'charged']);

        // 300,000 at 10% a month for two months, on the two installments left.
        $this->assertSame([30000.0, 60000.0, 60000.0], $loan->schedules()->orderBy('installment_no')->pluck('interest')->map(fn ($value) => (float) $value)->all());
        $this->assertSame(60000.0, (float) LoanPause::sole()->interest_added);
    }

    public function test_a_pause_for_a_borrower_in_trouble_counts_as_a_restructure(): void
    {
        $loan = $this->loan();
        $this->pause($loan, ['distress' => 1]);

        $this->assertSame([true, 'Substandard'], [(bool) $loan->fresh()->is_restructured, $loan->fresh()->classification]);
        $this->post(route('loans.pauses.cancel', LoanPause::sole()))->assertSessionHasNoErrors();
        $this->assertFalse((bool) $loan->fresh()->is_restructured);
    }

    public function test_taking_a_pause_back_restores_the_dates_and_keeps_the_payments_since(): void
    {
        $loan = $this->loan();
        $before = $this->dueDates($loan);
        $this->pause($loan, ['interest' => 'charged']);
        $payment = $this->service->record($loan->refresh(), 130000, today(), 'Bank');

        $this->post(route('loans.pauses.cancel', LoanPause::sole()))->assertSessionHasNoErrors();

        $this->assertSame($before, $this->dueDates($loan));
        $this->assertSame(['Paid', 'Pending', 'Pending'], $loan->schedules()->orderBy('installment_no')->pluck('status')->all());
        $this->assertSame([90000.0, 130000.0], [(float) $loan->schedules()->sum('interest'), (float) $payment->fresh()->amount]);
        $this->post(route('loans.pauses.cancel', LoanPause::sole()))->assertSessionHasErrors('general');
    }

    public function test_a_payment_before_a_pause_is_reversed_and_the_pause_stays(): void
    {
        $loan = $this->loan();
        $payment = $this->service->record($loan, 130000, today(), 'Bank');
        $this->pause($loan);

        $this->post(route('loans.repayments.reverse', $payment), ['reason' => 'Wrong loan'])->assertSessionHasNoErrors();

        $this->assertSame(['2026-07-01', '2026-10-01', '2026-11-01'], $this->dueDates($loan));
        $this->assertSame(0.0, (float) $loan->schedules()->sum('paid_total'));
        $this->assertNull(LoanPause::sole()->cancelled_at);
    }

    public function test_many_loans_are_paused_at_once_and_one_that_cannot_be_is_named(): void
    {
        $first = $this->loan();
        $second = $this->createDisbursedLoan($this->institution, ['product_id' => $first->product_id]);
        $other = $this->loan();
        $second->schedules()->where('installment_no', '>', 1)->delete();

        $this->get(route('loans.pauses', ['look' => 1, 'product_id' => $first->product_id]))->assertOk()->assertSee('2 running loans');
        $this->post(route('loans.pauses.store'), ['product_id' => $first->product_id, 'starts_on' => '2026-07-15', 'length' => 1, 'unit' => 'months', 'interest' => 'free', 'reason' => 'Closed fishing season'])
            ->assertSessionHas('success', fn (string $message) => str_contains($message, 'on 1 loan.') && str_contains($message, $second->loan_no));

        $this->assertSame([$first->id], LoanPause::pluck('loan_id')->all());
        $this->assertSame(['2026-07-01', '2026-08-01', '2026-09-01'], $this->dueDates($other));
    }

    public function test_the_loan_page_offers_a_pause_only_to_those_who_may_restructure(): void
    {
        $loan = $this->loan();
        $this->get(route('loans.show', $loan))->assertOk()->assertSee('Pause payments');

        $this->actingAs($this->createStaff($this->institution, 'Cashier'));
        $this->get(route('loans.show', $loan))->assertOk()->assertDontSee('Pause payments');
        $this->post(route('loans.pause.store', $loan), [])->assertForbidden();
    }

    public function test_a_shared_loan_splits_every_movement_with_the_partner(): void
    {
        $partner = $this->partner();
        $product = $this->createLoanProduct($this->institution);
        $loan = $this->createLoan($this->institution, ['status' => 'Approved', 'product_id' => $product->id]);
        $this->get(route('loans.show', $loan))->assertOk()->assertSee('Umoja Bank');
        $this->post(route('loans.disburse', $loan), ['disbursement_date' => '2026-07-01', ...$this->toBank(), 'funding_partner_id' => $partner->id])->assertSessionHasNoErrors();
        $loan->refresh();
        $this->assertSame([40.0, 50.0], [(float) $loan->partner_share, (float) $loan->partner_interest_share]);
        $this->assertJournal(['1500' => 180000, '2650' => 120000, '1100' => -300000], 'loan_disbursement', $loan->id);

        $this->travelTo('2026-08-01');
        $payment = $this->service->record($loan, 130000, today(), 'Bank');
        // 40% of 100,000 of principal, and half of 40% of 30,000 of interest.
        $this->assertSame([40000.0, 6000.0], [(float) $payment->partner_principal, (float) $payment->partner_interest]);
        $this->assertJournal(['1100' => 130000, '1500' => -60000, '4000' => -24000, '2650' => -46000], 'loan_repayment', $payment->id);
        $this->assertPartnerAgreesWithBooks($partner, -74000);

        $this->post(route('accounting.partners.pay', $partner), ['direction' => 'in', 'amount' => 120000, 'paid_on' => '2026-08-01', 'payment_method' => 'Bank'])->assertSessionHasNoErrors();
        $this->assertPartnerAgreesWithBooks($partner, 46000);
        $this->post(route('accounting.partners.pay', $partner), ['direction' => 'out', 'amount' => 46001, 'paid_on' => '2026-08-01', 'payment_method' => 'Bank'])->assertSessionHasErrors('general');
        $this->post(route('accounting.partners.pay', $partner), ['direction' => 'out', 'amount' => 46000, 'paid_on' => '2026-08-01', 'payment_method' => 'Bank'])->assertSessionHasNoErrors();
        $this->assertPartnerAgreesWithBooks($partner, 0);

        $this->post(route('accounting.partners.reverse', PartnerPayment::where('direction', 'out')->sole()), ['reason' => 'Not sent'])->assertSessionHasNoErrors();
        $this->assertPartnerAgreesWithBooks($partner, 46000);

        $this->post(route('loans.writeoff', $loan), ['reason' => 'Moved away'])->assertSessionHasNoErrors();
        // Of the 200,000 left, 120,000 was our own money.
        $this->assertSame(0.0, $this->accountBalance($this->institution, '1500'));
        $this->post(route('loans.repay', $loan), ['amount' => 10000, 'payment_date' => '2026-08-01', 'payment_method' => 'Bank', 'reference' => 'SLIP-'.__LINE__])->assertSessionHasNoErrors();
        $this->assertJournal(['1100' => 10000, '4650' => -6000, '2650' => -4000], 'loan_recovery');
        $this->assertPartnerAgreesWithBooks($partner, 50000);

        $this->get(route('accounting.partners'))->assertOk()->assertSee('Umoja Bank')->assertSee('50,000');
        $this->get(route('accounting.partners.show', [$partner, 'from' => '2026-07-01']))->assertOk()->assertSee($loan->loan_no)->assertSee('Owed to the partner')->assertSee('50,000');
    }

    public function test_reversing_a_payment_takes_the_part_of_the_partner_back(): void
    {
        $partner = $this->partner();
        $loan = $this->loan(['funding_partner_id' => $partner->id, 'partner_share' => 40, 'partner_interest_share' => 50]);
        $first = $this->service->record($loan, 30000, today(), 'Bank');
        $second = $this->service->record($loan, 50000, today(), 'Bank');

        $this->post(route('loans.repayments.reverse', $first), ['reason' => 'Mistake'])->assertSessionHasNoErrors();

        // The second now covers 30,000 of interest and 20,000 of principal.
        $this->assertSame([8000.0, 6000.0], [(float) $second->fresh()->partner_principal, (float) $second->fresh()->partner_interest]);
        $this->assertSame(-14000.0, $this->accountBalance($this->institution, '2650'));
    }

    public function test_only_our_own_part_of_a_shared_loan_is_provided_for(): void
    {
        $this->loan(['funding_partner_id' => $this->partner()->id, 'partner_share' => 40]);
        ProvisioningRule::create(['institution_id' => $this->institution->id, 'name' => 'Current', 'min_par_days' => 0, 'max_par_days' => null, 'provision_percentage' => 1, 'is_active' => true]);

        $this->post(route('accounting.provisions.calculate'), ['as_of_date' => '2026-07-01'])->assertSessionHasNoErrors();

        $this->assertSame(1800.0, (float) session('provision_preview')['total_provision']);
    }

    public function test_records_of_another_institution_cannot_be_reached(): void
    {
        $loan = $this->loan();
        $this->pause($loan);
        $partner = $this->partner();
        $recovery = LoanRecovery::create(['institution_id' => $this->institution->id, 'loan_id' => $loan->id, 'receipt_no' => 'REC-9', 'paid_on' => today(), 'amount' => 1, 'payment_method' => 'Bank']);
        $pause = LoanPause::sole();

        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));
        $this->post(route('loans.pauses.cancel', $pause))->assertNotFound();
        $this->post(route('loans.recoveries.reverse', $recovery), ['reason' => 'x'])->assertNotFound();
        $this->get(route('accounting.partners.show', $partner))->assertNotFound();
    }

    private function assertPartnerAgreesWithBooks(FundingPartner $partner, float $expected): void
    {
        $this->assertSame([$expected, $expected], [app(Partners::class)->balance($partner), -$this->accountBalance($this->institution, '2650') + 0.0]);
    }
}

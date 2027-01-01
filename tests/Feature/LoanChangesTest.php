<?php

namespace Tests\Feature;

use App\Models\ClientRefund;
use App\Models\FundingPartner;
use App\Models\Holiday;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\LoanAdjustment;
use App\Models\LoanCheque;
use App\Models\LoanProduct;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\StandingOrder;
use App\Models\User;
use App\Services\InterestEarned;
use App\Services\LoanBook;
use App\Services\LoanCare;
use App\Services\LoanPayouts;
use App\Services\Partners;
use App\Services\RepaymentService;
use App\Services\SavingsService;
use App\Services\WorkingDays;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesInsuranceData;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** Payouts in parts, waivers, new dates, frozen loans, undone movements, cheques and standing orders. */
class LoanChangesTest extends TestCase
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

    private function product(array $attributes = []): LoanProduct
    {
        return $this->createLoanProduct($this->institution, ['code' => uniqid(), ...$attributes]);
    }

    /** Paid out on 1 June: 130,000 due on 1 July, 1 August and 1 September. */
    private function running(array $product = [], array $attributes = []): Loan
    {
        return $this->createDisbursedLoan($this->institution, ['product_id' => $this->product($product)->id, ...$attributes]);
    }

    private function approved(array $product = [], array $attributes = []): Loan
    {
        return $this->createLoan($this->institution, ['product_id' => $this->product($product)->id, 'status' => 'Approved', ...$attributes]);
    }

    private function payOut(Loan $loan, array $data = []): Loan
    {
        $this->post(route('loans.disburse', $loan), ['disbursement_date' => today()->toDateString(), ...$this->toBank(), ...$data])->assertSessionHasNoErrors();

        return $loan->refresh();
    }

    private function pay(Loan $loan, float $amount, string $method = 'Bank'): void
    {
        $this->service->record($loan, $amount, today(), $method, null, $this->director->id);
    }

    private function account(Loan $loan, float $balance): SavingsAccount
    {
        $product = SavingsProduct::firstOrCreate(['code' => 'ORD', 'institution_id' => $this->institution->id], ['name' => 'Ordinary', 'type' => 'savings', 'interest_rate' => 0, 'days_in_year' => '365', 'is_active' => true]);
        $account = SavingsAccount::create(['account_no' => 'ACC-'.uniqid(), 'client_id' => $loan->client_id, 'product_id' => $product->id, 'balance' => 0, 'status' => 'Active', 'opened_at' => '2026-01-01', 'institution_id' => $this->institution->id]);
        app(SavingsService::class)->deposit($account, $balance, 'Cash', null, $this->director->id);

        return $account->refresh();
    }

    /** @return list<array{string|null, float, float}> */
    private function rows(Loan $loan): array
    {
        return $loan->schedules()->orderBy('installment_no')->get()->map(fn ($row) => [$row->due_date?->toDateString(), (float) $row->principal, (float) $row->interest])->all();
    }

    private function assertLoanMatchesBooks(Loan $loan, float $before = 0): void
    {
        $this->assertSame($loan->fresh()->outstanding_principal - $before, $this->accountBalance($this->institution, '1500'));
        $this->assertEqualsWithDelta(0, DB::table('journal_entry_lines')->sum(DB::raw('debit - credit')), 0.001);
    }

    public function test_a_loan_is_paid_out_in_parts_and_each_part_can_be_taken_back(): void
    {
        $loan = $this->approved();
        $this->post(route('loans.parts', $loan), ['parts' => [['planned_on' => '2026-07-01', 'amount' => 100000], ['planned_on' => '2026-08-02', 'amount' => 100000]]])->assertSessionHasErrors('general');
        $this->post(route('loans.parts', $loan), ['parts' => [['planned_on' => '2026-07-01', 'amount' => 120000], ['planned_on' => '2026-08-02', 'amount' => 180000, 'condition' => 'Walls are up']]])->assertSessionHasNoErrors();
        $this->payOut($loan);
        $this->assertSame([['2026-08-01', 40000.0, 12000.0], ['2026-09-01', 40000.0, 12000.0], ['2026-10-01', 40000.0, 12000.0]], $this->rows($loan));

        $second = $loan->payouts[1];
        $this->travelTo('2026-08-02');
        $this->post(route('loans.parts.pay', $second), [...$this->toBank()])->assertSessionHasErrors(['general' => 'The loan is late. The next part is paid when nothing is late.']);
        $this->pay($loan, 52000);
        $this->travelTo('2026-08-01');
        $this->post(route('loans.parts.pay', $second), [...$this->toBank()])->assertSessionHasErrors('general');
        $this->travelTo('2026-08-02');
        $this->post(route('loans.parts.pay', $second), [...$this->toBank()])->assertSessionHasNoErrors();

        $loan->refresh();
        $this->assertSame([300000.0, 260000.0], [(float) $loan->disbursed_amount, $loan->outstanding_principal]);
        $this->assertSame(130000.0, $this->rows($loan)[1][1]);
        $this->assertLoanMatchesBooks($loan);
        $this->assertSame(80000.0, app(LoanBook::class)->at('2026-08-01')->sole()['principal'] - 40000.0, 'Before the second part and the payment, 120,000 was owed');
        $this->get(route('loans.show', $loan))->assertOk()->assertSee('Walls are up');

        $this->post(route('loans.adjustments.cancel', LoanAdjustment::sole()), ['reason' => 'Money came back'])->assertSessionHasNoErrors();
        $this->assertSame([120000.0, 80000.0], [(float) $loan->fresh()->disbursed_amount, $loan->fresh()->outstanding_principal]);
        $this->assertNull($second->fresh()->paid_on);
        $this->assertLoanMatchesBooks($loan);
    }

    public function test_the_first_installment_can_fall_on_a_chosen_day_and_the_extra_days_are_charged(): void
    {
        $loan = $this->payOut($this->approved(), ['first_due_on' => '2026-08-11']);

        // Ten days more than a month, at 120% a year on 300,000.
        $this->assertSame([['2026-08-11', 100000.0, 30000.0 + round(300000 * 1.2 * 10 / 365)], ['2026-09-11', 100000.0, 30000.0], ['2026-10-11', 100000.0, 30000.0]], $this->rows($loan));
        $this->assertSame('2026-10-11', $loan->maturity_date->toDateString());

        $free = $this->payOut($this->approved(['broken_interest' => false]), ['first_due_on' => '2026-08-11']);
        $this->assertSame(30000.0, $this->rows($free)[0][2]);
    }

    public function test_interest_can_follow_the_real_days_and_installments_be_rounded(): void
    {
        $loan = $this->payOut($this->approved(['day_count' => 'actual_365', 'interest_method' => 'declining_balance', 'interest_rate' => 3], ['interest_rate' => 3]));
        $rows = $this->rows($loan);
        $this->assertSame(round(300000 * 0.36 * 31 / 365), $rows[0][2]);
        $totals = array_map(fn (array $row) => $row[1] + $row[2], $rows);
        $this->assertEqualsWithDelta($totals[0], $totals[2], 5);
        $this->assertSame(300000.0, array_sum(array_column($rows, 1)));

        $rounded = $this->rows($this->payOut($this->approved(['round_to' => 1000, 'interest_method' => 'declining_balance', 'interest_rate' => 3], ['interest_rate' => 3])));
        $this->assertSame(0.0, fmod($rounded[0][1] + $rounded[0][2], 1000));
        $this->assertSame(300000.0, array_sum(array_column($rounded, 1)));
    }

    public function test_a_down_payment_is_due_on_the_day_of_the_payout(): void
    {
        $loan = $this->payOut($this->approved(['down_payment_pct' => 20]));

        $this->assertSame([['2026-07-01', 60000.0, 0.0], ['2026-08-01', 80000.0, 24000.0], ['2026-09-01', 80000.0, 24000.0], ['2026-10-01', 80000.0, 24000.0]], $this->rows($loan));
        $this->pay($loan, 60000, 'Cash');
        $this->assertSame(240000.0, $loan->fresh()->outstanding_principal);
    }

    public function test_a_deposit_is_kept_used_on_late_payments_and_the_rest_given_back(): void
    {
        $loan = $this->approved(['deposit_pct' => 10], ['security_deposit' => 30000]);
        $this->payOut($loan);
        $this->assertJournal(['1500' => 300000, '1100' => -270000, '2380' => -30000], 'loan_disbursement');
        $this->post(route('loans.deposit.use', $loan), ['amount' => 1000])->assertSessionHasErrors('general');

        $this->travelTo('2026-08-05');
        $this->post(route('loans.deposit.use', $loan), ['amount' => 20000])->assertSessionHasNoErrors();
        $this->assertSame(10000.0, app(LoanCare::class)->deposit($loan));

        $this->pay($loan, $this->service->payoffAmount($loan->refresh(), today()));
        $this->get(route('loans.refunds'))->assertOk()->assertSee('Deposit')->assertSee('10,000.00');
        $this->post(route('loans.refunds.store', $loan), ['from_deposit' => 1, 'amount' => 10001, 'paid_on' => '2026-08-05', 'payment_method' => 'Bank'])->assertSessionHasErrors('general');
        $this->post(route('loans.refunds.store', $loan), ['from_deposit' => 1, 'amount' => 10000, 'paid_on' => '2026-08-05', 'payment_method' => 'Bank'])->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->accountBalance($this->institution, '2380'));
        $this->assertLoanMatchesBooks($loan);

        $this->expectException(\DomainException::class);
        $this->service->reverse($loan->repayments()->latest('id')->first(), 'Mistake', $this->director->id);
    }

    public function test_a_product_can_share_a_payment_out_in_another_order(): void
    {
        $this->travelTo('2026-08-05');
        $law = $this->running();
        $law->update(['disbursement_date' => '2026-06-01']);
        $principal = $this->running(['pay_order' => 'principal,interest,fees,penalty']);
        $oldest = $this->running(['pays_oldest_first' => true]);
        foreach ([$law, $principal, $oldest] as $loan) {
            foreach (['2026-07-01', '2026-08-01', '2026-09-01'] as $index => $due) {
                $loan->schedules()->where('installment_no', $index + 1)->update(['due_date' => $due]);
            }
            $this->pay($loan, 130000);
        }

        $split = fn (Loan $loan) => [(float) $loan->repayments()->sole()->interest, (float) $loan->repayments()->sole()->principal];
        $this->assertSame([60000.0, 70000.0], $split($law));
        $this->assertSame([0.0, 130000.0], $split($principal));
        $this->assertSame([30000.0, 100000.0], $split($oldest));
    }

    public function test_a_late_charge_waits_for_the_days_of_grace(): void
    {
        $loan = $this->running(['penalty_rate' => 10, 'penalty_grace_days' => 5]);
        $this->travelTo('2026-07-06');
        $before = $this->service->payoffAmount($loan, today());
        $this->travelTo('2026-07-07');

        // Six days late on 100,000 at 10% for thirty days, and one more day of interest.
        $this->assertEqualsWithDelta($before + 2000 + 30000 / 31, $this->service->payoffAmount($loan, today()), 1);
    }

    public function test_clearing_early_can_cost_a_share_of_the_principal(): void
    {
        $loan = $this->running(['prepay_pct' => 2]);

        // 130,000 is due today; 200,000 more is cleared before its time.
        $this->assertSame(334000.0, $this->service->payoffAmount($loan, today()));
        $this->service->record($loan, 130000 + 102000, today(), 'Bank', null, $this->director->id, excessTo: RepaymentService::REDUCE_PRINCIPAL);
        $this->assertSame([100000.0, 2000.0], [$loan->fresh()->outstanding_principal, (float) $loan->repayments()->sole()->fees]);
        $this->pay($loan, 102000);
        $this->assertSame('Paid', $loan->fresh()->status);
    }

    public function test_waived_charges_are_no_longer_owed_and_a_waiver_can_be_taken_back(): void
    {
        $loan = $this->running(['penalty_rate' => 30]);
        $this->travelTo('2026-07-11');
        $owed = $this->service->payoffAmount($loan, today());

        $this->post(route('loans.waive', $loan), ['part' => 'penalty', 'amount' => 10001, 'reason' => 'Flood'])->assertSessionHasErrors('general');
        $this->post(route('loans.waive', $loan), ['part' => 'penalty', 'amount' => 10000, 'reason' => 'Flood'])->assertSessionHasNoErrors();
        $this->assertSame($owed - 10000, $this->service->payoffAmount($loan, today()));

        $this->pay($loan, 130000);
        $payment = $loan->repayments()->sole();
        $this->assertSame([0.0, 100000.0], [(float) $payment->penalty, (float) $payment->principal]);

        // Without the waiver the same money pays the late charge first.
        $this->post(route('loans.adjustments.cancel', LoanAdjustment::sole()), ['reason' => 'Not agreed'])->assertSessionHasNoErrors();
        $payment->refresh();
        $this->assertSame([10000.0, 90000.0], [(float) $payment->penalty, (float) $payment->principal]);
        $this->assertLoanMatchesBooks($loan, 300000);
    }

    public function test_goodwill_pays_any_part_of_the_loan_at_the_cost_of_the_institution(): void
    {
        $loan = $this->running();

        $this->post(route('loans.waive', $loan), ['part' => 'goodwill', 'amount' => 50000, 'reason' => 'Our mistake'])->assertSessionHasNoErrors();

        $this->assertJournal(['6860' => 50000, '4000' => -30000, '1500' => -20000], 'loan_repayment');
    }

    public function test_late_amounts_are_shared_over_the_coming_installments(): void
    {
        $loan = $this->running();
        $this->travelTo('2026-07-10');
        $this->pay($loan, 30000);

        $this->post(route('loans.respread', $loan), ['kind' => 'spread', 'distress' => 1, 'reason' => 'Lost the harvest'])->assertSessionHasNoErrors();

        $this->assertSame([['2026-07-01', 0.0, 30000.0], ['2026-08-01', 150000.0, 30000.0], ['2026-09-01', 150000.0, 30000.0]], $this->rows($loan));
        $loan->refresh();
        $this->assertSame([0, true, 'Substandard'], [$loan->daysOverdue(), $loan->is_restructured, $loan->classification]);

        // Reversing the payment before it puts it back and applies the change again.
        $this->service->reverse($loan->repayments()->sole(), 'Wrong loan', $this->director->id);
        $this->assertSame([['2026-07-01', 0.0, 0.0], ['2026-08-01', 150000.0, 45000.0], ['2026-09-01', 150000.0, 45000.0]], $this->rows($loan));
    }

    public function test_late_amounts_can_move_to_new_installments_even_after_the_last_one(): void
    {
        $loan = $this->running();
        $this->travelTo('2026-10-10');

        $this->post(route('loans.respread', $loan), ['kind' => 'spread', 'reason' => 'Illness'])->assertSessionHasErrors('general');
        $this->post(route('loans.respread', $loan), ['kind' => 'extend', 'installments' => 3, 'reason' => 'Illness'])->assertSessionHasNoErrors();

        $this->assertSame([['2026-11-10', 100000.0, 30000.0], ['2026-12-10', 100000.0, 30000.0], ['2027-01-10', 100000.0, 30000.0]], array_slice($this->rows($loan), 3));
        $this->assertSame('2027-01-10', $loan->fresh()->maturity_date->toDateString());

        $this->pay($loan, 130000);
        $this->post(route('loans.adjustments.cancel', LoanAdjustment::sole()), ['reason' => 'Not agreed'])->assertSessionHasNoErrors();
        $this->assertCount(3, $loan->schedules()->get());
        $this->assertSame([90000.0, 40000.0], [(float) $loan->repayments()->sole()->interest, (float) $loan->repayments()->sole()->principal]);
    }

    public function test_a_payment_taken_back_by_the_bank_is_owed_again_and_reopens_the_loan(): void
    {
        $loan = $this->running();
        $this->pay($loan, $this->service->payoffAmount($loan, today()));
        $payment = $loan->repayments()->sole();
        $this->assertSame('Paid', $loan->fresh()->status);

        $this->post(route('loans.chargeback', $payment), ['amount' => 999999, 'reason' => 'Fraud'])->assertSessionHasErrors('general');
        $this->post(route('loans.chargeback', $payment), ['amount' => 100000, 'reason' => 'Fraud'])->assertSessionHasNoErrors();

        $this->assertSame(['Disbursed', 100000.0], [$loan->fresh()->status, $loan->fresh()->outstanding_principal]);
        $this->assertJournal(['1500' => 100000, '1100' => -100000], 'loan_adjustment');
        $this->post(route('loans.repayments.reverse', $payment), ['reason' => 'Again'])->assertSessionHasErrors('general');

        $this->post(route('loans.adjustments.cancel', LoanAdjustment::sole()), ['reason' => 'The bank gave it back'])->assertSessionHasNoErrors();
        $this->assertSame('Paid', $loan->fresh()->status);
        $this->assertLoanMatchesBooks($loan, 300000);
    }

    public function test_missing_principal_is_added_and_a_partner_carries_its_part(): void
    {
        $partner = FundingPartner::create(['institution_id' => $this->institution->id, 'name' => 'Umoja Bank', 'share_percent' => 40, 'interest_percent' => 50, 'is_active' => true]);
        $loan = $this->running([], ['funding_partner_id' => $partner->id, 'partner_share' => 40, 'partner_interest_share' => 50]);

        $this->post(route('loans.correct', $loan), ['amount' => 10000, 'reason' => 'Typed too low'])->assertSessionHasNoErrors();

        $this->assertSame(310000.0, $loan->fresh()->outstanding_principal);
        $this->assertJournal(['1500' => 6000, '2650' => 4000, '6860' => -10000], 'loan_adjustment');
        $this->assertSame(-124000.0, app(Partners::class)->movements($partner)->sum('principal'));
    }

    public function test_a_frozen_loan_earns_nothing_and_its_installments_move_when_it_runs_again(): void
    {
        $loan = $this->running(['penalty_rate' => 10]);
        $this->pay($loan, 130000);
        $this->travelTo('2026-07-11');
        $this->post(route('loans.freeze', $loan), ['frozen_on' => '2026-07-11', 'reason' => 'Court case'])->assertSessionHasNoErrors();
        $owed = $this->service->payoffAmount($loan->refresh(), today());
        $interest = app(InterestEarned::class)->loans($this->institution->id)->sum('due');

        $this->travelTo('2026-08-10');
        $this->assertSame($owed, $this->service->payoffAmount($loan, today()));
        $this->assertSame($interest, app(InterestEarned::class)->loans($this->institution->id)->sum('due'));
        $this->get(route('loans.show', $loan))->assertOk()->assertSee('Frozen since 11 Jul 2026');

        $this->post(route('loans.unfreeze', $loan))->assertSessionHasNoErrors();
        $this->assertSame(['2026-08-31', '2026-10-01'], array_slice(array_column($this->rows($loan), 0), 1));
        $this->assertNull($loan->fresh()->frozen_on);
    }

    public function test_a_payout_that_never_arrived_is_taken_back_and_can_be_paid_again(): void
    {
        $loan = $this->payOut($this->approved([], ['processing_fee' => 6000]));

        $this->post(route('loans.undo_payout', $loan), ['reason' => 'Wrong number'])->assertSessionHasNoErrors();
        $this->assertSame(['Approved', null], [$loan->fresh()->status, $loan->fresh()->disbursement_date]);
        $this->assertSame([0.0, 0.0, 0.0], array_map(fn ($code) => $this->accountBalance($this->institution, $code), ['1100', '1500', '4200']));

        $this->payOut($loan->refresh());
        $this->assertSame([-294000.0, 300000.0, -6000.0], array_map(fn ($code) => $this->accountBalance($this->institution, $code), ['1100', '1500', '4200']));

        $this->pay($loan, 10000);
        $this->post(route('loans.undo_payout', $loan), ['reason' => 'Again'])->assertSessionHasErrors('general');
    }

    public function test_taking_a_top_up_back_opens_the_old_loan_again(): void
    {
        $old = $this->running();
        $new = $this->payOut($this->approved([], ['client_id' => $old->client_id, 'refinances_loan_id' => $old->id, 'approved_amount' => 500000, 'applied_amount' => 500000]));
        $this->assertSame('Paid', $old->fresh()->status);

        app(LoanPayouts::class)->undo($new, 'Refused the money', $this->director->id);

        $this->assertSame(['Disbursed', 300000.0], [$old->fresh()->status, $old->fresh()->outstanding_principal]);
        $this->assertSame(0.0, $this->accountBalance($this->institution, '2300'));
        $this->assertLoanMatchesBooks($old, 300000);
    }

    public function test_a_write_off_is_taken_back_unless_money_was_recovered(): void
    {
        $loan = $this->running();
        $this->pay($loan, 40000);
        $before = $this->rows($loan);
        $this->post(route('loans.writeoff', $loan), ['reason' => 'Moved away'])->assertSessionHasNoErrors();

        $this->post(route('loans.undo_write_off', $loan), ['reason' => 'Came back'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(['Disbursed', 290000.0], [$loan->fresh()->status, $loan->fresh()->outstanding_principal]);
        $this->assertSame($before, $this->rows($loan));
        $this->assertSame(0.0, $this->accountBalance($this->institution, '1510'));

        $this->post(route('loans.writeoff', $loan->refresh()), ['reason' => 'Gone again'])->assertSessionHasNoErrors();
        $this->assertSame([0.0, 290000.0], [$this->accountBalance($this->institution, '1510'), $this->accountBalance($this->institution, '5500')]);
        $this->post(route('loans.repay', $loan->refresh()), ['amount' => 5000, 'payment_date' => '2026-07-01', 'payment_method' => 'Bank', 'reference' => 'CRDB-1'])->assertSessionHasNoErrors();
        $this->post(route('loans.undo_write_off', $loan), ['reason' => 'Came back'])->assertSessionHasErrors('general');
    }

    public function test_installments_avoid_days_that_are_not_worked(): void
    {
        $this->post(route('working_days.update'), ['days' => [1, 2, 3, 4, 5], 'move' => 'next'])->assertSessionHasNoErrors();
        $loan = $this->payOut($this->approved());
        // 1 August 2026 is a Saturday.
        $this->assertSame(['2026-08-03', '2026-09-01', '2026-10-01'], array_column($this->rows($loan), 0));

        $this->travelTo('2026-08-03');
        $this->pay($loan, 130000);
        $this->post(route('working_days.holidays.store'), ['name' => 'Eid', 'starts_on' => '2026-09-01', 'ends_on' => '2026-09-02'])->assertSessionHasNoErrors();
        $this->assertSame('2026-09-03', $this->rows($loan)[1][0]);

        // The new date survives a payment that is reversed.
        $this->service->reverse($loan->repayments()->sole(), 'Mistake', $this->director->id);
        $this->assertSame('2026-09-03', $this->rows($loan)[1][0]);
        $this->get(route('working_days'))->assertOk()->assertSee('Eid');
    }

    public function test_a_holiday_of_another_branch_or_institution_moves_nothing(): void
    {
        $other = $this->createInstitution('OTH');
        Holiday::create(['institution_id' => $other->id, 'name' => 'Theirs', 'starts_on' => '2026-08-01', 'ends_on' => '2026-08-01']);

        $this->assertTrue(app(WorkingDays::class)->isWorking(today()->setDate(2026, 8, 1), $this->institution->id, null));
        $this->assertFalse(app(WorkingDays::class)->isWorking(today()->setDate(2026, 8, 1), $other->id, null));
    }

    public function test_a_standing_order_pays_what_is_due_and_tries_again_when_money_is_short(): void
    {
        $loan = $this->running();
        $account = $this->account($loan, 100000);
        $this->post(route('savings.standing_orders.store'), ['savings_account_id' => $account->id, 'pays' => 'loan', 'loan_id' => $loan->id, 'every' => 'due', 'next_on' => '2026-07-01'])->assertSessionHasNoErrors();

        $this->artisan('portfolio:maintenance')->assertSuccessful();
        $order = StandingOrder::sole();
        $this->assertTrue($order->last_failed);
        $this->assertSame([0.0, 100000.0], [(float) $account->fresh()->balance, (float) $loan->repayments()->sum('amount')]);

        app(SavingsService::class)->deposit($account, 500000, 'Cash', null, $this->director->id);
        $this->travelTo('2026-07-02');
        $this->artisan('portfolio:maintenance')->assertSuccessful();
        $this->travelTo('2026-07-03');
        $this->artisan('portfolio:maintenance')->assertSuccessful();

        // Only the 30,000 that was still due left the account, and only once.
        $this->assertSame([470000.0, false], [(float) $account->fresh()->balance, $order->fresh()->last_failed]);
        $this->get(route('savings.standing_orders'))->assertOk()->assertSee($loan->loan_no);
    }

    public function test_a_standing_order_can_move_savings_every_month_and_respects_the_rules_of_the_account(): void
    {
        $loan = $this->running();
        [$from, $to] = [$this->account($loan, 50000), $this->account($loan, 1000)];
        $this->post(route('savings.standing_orders.store'), ['savings_account_id' => $from->id, 'pays' => 'account', 'to_account_id' => $to->id, 'every' => 'month', 'amount' => 30000, 'next_on' => '2026-07-01'])->assertSessionHasNoErrors();

        $this->artisan('portfolio:maintenance')->assertSuccessful();
        $this->assertSame(['2026-08-01', 20000.0, 31000.0], [StandingOrder::sole()->next_on->toDateString(), (float) $from->fresh()->balance, (float) $to->fresh()->balance]);

        $this->travelTo('2026-08-01');
        $this->artisan('portfolio:maintenance')->assertSuccessful();
        $this->assertTrue(StandingOrder::sole()->last_failed);
        $this->assertSame(20000.0, (float) $from->fresh()->balance);

        $this->post(route('savings.standing_orders.stop', StandingOrder::sole()))->assertSessionHasNoErrors();
        app(SavingsService::class)->deposit($from, 50000, 'Cash', null, $this->director->id);
        $this->artisan('portfolio:maintenance')->assertSuccessful();
        $this->assertSame(70000.0, (float) $from->fresh()->balance);
    }

    public function test_cheques_pay_the_loan_only_when_the_bank_clears_them(): void
    {
        $loan = $this->running();
        $this->post(route('loans.cheques.store', $loan), ['cheque_no' => '000099', 'bank' => 'CRDB', 'amount' => 130000, 'dated' => '2026-07-01', 'count' => 3])->assertSessionHasNoErrors();
        $this->assertSame([['000099', '2026-07-01'], ['000100', '2026-08-01'], ['000101', '2026-09-01']], LoanCheque::orderBy('id')->get()->map(fn ($one) => [$one->cheque_no, $one->dated->toDateString()])->all());
        [$first, $second] = LoanCheque::orderBy('id')->get()->all();
        $move = fn (LoanCheque $cheque, string $to) => $this->post(route('loans.cheques.update', $cheque), ['status' => $to, 'on' => '2026-07-01']);

        $move($second, 'Banked')->assertSessionHasErrors('general');
        $move($first, 'Cleared')->assertSessionHasErrors('general');
        $move($first, 'Banked')->assertSessionHasNoErrors();
        $this->assertSame(0, $loan->repayments()->count());
        $move($first, 'Bounced')->assertSessionHasNoErrors();
        $move($first, 'Banked')->assertSessionHasNoErrors();
        $move($first, 'Cleared')->assertSessionHasNoErrors();
        $move($first, 'Cleared')->assertSessionHasErrors('general');

        $this->assertSame(130000.0, (float) $loan->repayments()->sole()->amount);
        $this->get(route('loans.cheques'))->assertOk()->assertSee('000100')->assertDontSee('000099');
        $this->post(route('loans.cheques.store', $loan), ['cheque_no' => '000101', 'bank' => 'CRDB', 'amount' => 1000, 'dated' => '2026-07-01', 'count' => 1])->assertSessionHasErrors('general');
    }

    public function test_roles_and_institutions_are_kept_apart(): void
    {
        $loan = $this->running();
        $this->travelTo('2026-07-10');
        $this->post(route('loans.waive', $loan), ['part' => 'interest', 'amount' => 1000, 'reason' => 'Test'])->assertSessionHasNoErrors();
        $change = LoanAdjustment::sole();

        $this->actingAs($this->createStaff($this->institution, 'Cashier'));
        foreach (['loans.waive', 'loans.respread', 'loans.correct', 'loans.freeze', 'loans.undo_payout', 'loans.undo_write_off'] as $route) {
            $this->post(route($route, $loan), ['reason' => 'x', 'amount' => 1])->assertForbidden();
        }
        $this->get(route('loans.show', $loan))->assertOk();
        $this->get(route('working_days'))->assertForbidden();

        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));
        $this->post(route('loans.waive', $loan), ['part' => 'interest', 'amount' => 1000, 'reason' => 'Test'])->assertNotFound();
        $this->post(route('loans.adjustments.cancel', $change), ['reason' => 'x'])->assertNotFound();
    }

    public function test_the_product_form_keeps_the_payment_rules(): void
    {
        $product = $this->product();
        $this->get(route('loans.products.edit', $product))->assertOk()->assertSee('Principal, interest, fees, late charges');

        $this->put(route('loans.products.update', $product), [...$product->only(['name', 'code', 'interest_rate', 'rate_frequency', 'interest_method']), 'is_active' => 1, 'min_amount' => 1000, 'max_amount' => 900000, 'min_duration' => 1, 'max_duration' => 12,
            'pay_order' => 'principal,interest,fees,penalty', 'round_to' => 500, 'day_count' => 'actual_360', 'prepay_pct' => 2, 'down_payment_pct' => 10, 'deposit_pct' => 5, 'penalty_grace_days' => 3, 'pays_oldest_first' => 1, 'broken_interest' => 0])->assertSessionHasNoErrors();

        $product->refresh();
        $this->assertEquals(['principal,interest,fees,penalty', 500, 'actual_360', 2, 10, 5, 3, true, false], array_values($product->only(['pay_order', 'round_to', 'day_count', 'prepay_pct', 'down_payment_pct', 'deposit_pct', 'penalty_grace_days', 'pays_oldest_first', 'broken_interest'])));
        $this->assertSame(0, ClientRefund::count());
    }
}

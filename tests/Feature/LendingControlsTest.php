<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Models\LoanRepayment;
use App\Models\Role;
use App\Models\TillSession;
use App\Services\RepaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class LendingControlsTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();
        $this->institution = $this->createInstitution();
    }

    /** 300,000 over 3 months at a flat 10%: 130,000 a month. */
    private function application(array $loan = [], array $product = []): Loan
    {
        $loan = $this->createLoan($this->institution, [
            'product_id' => $this->createLoanProduct($this->institution, ['code' => uniqid(), 'max_installment_share' => 50, 'min_duration' => 1, 'max_duration' => 12, ...$product])->id,
            'monthly_income' => 200000, ...$loan,
        ]);
        foreach ([1, 2, 3] as $number) {
            $loan->schedules()->create(['installment_no' => $number, 'principal' => 100000, 'interest' => 30000, 'fees' => 0, 'penalty' => 0, 'total' => 130000, 'balance' => 130000, 'paid_total' => 0, 'status' => 'Pending']);
        }

        return $loan;
    }

    public function test_an_installment_above_the_products_share_needs_a_director_and_a_reason(): void
    {
        $loan = $this->application();

        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))
            ->post(route('loans.approve', $loan), ['approval_note' => 'He is my friend'])->assertSessionHasErrors('general');
        $this->actingAs($this->createStaff($this->institution, 'Director'))
            ->post(route('loans.approve', $loan))->assertSessionHasErrors('general');
        $this->assertSame('Pending', $loan->refresh()->status);

        $this->post(route('loans.approve', $loan), ['approval_note' => 'Salary rises in January'])->assertSessionHasNoErrors();
        $this->assertSame(['Approved', 'Salary rises in January'], [$loan->refresh()->status, $loan->approval_note]);
    }

    public function test_a_smaller_amount_can_be_approved_and_everything_follows_it(): void
    {
        $loan = $this->application(product: ['processing_fee_pct' => 2]);

        // 150,000 costs 65,000 a month, a third of what is kept.
        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))
            ->post(route('loans.approve', $loan), ['approved_amount' => 150000])->assertSessionHasNoErrors();

        $loan->refresh();
        $this->assertSame([150000.0, 3000.0, 195000.0], [(float) $loan->approved_amount, (float) $loan->processing_fee, (float) $loan->schedules()->sum('total')]);
        $this->assertSame(300000.0, (float) $loan->applied_amount);
    }

    public function test_an_approver_stays_within_their_limit(): void
    {
        $loan = $this->application(['monthly_income' => 900000]);
        $officer = $this->createStaff($this->institution, 'Loan Officer');
        $officer->update(['approval_limit' => 299999]);

        $this->actingAs($officer)->post(route('loans.approve', $loan))->assertSessionHasErrors('general');
        $this->assertSame('Pending', $loan->refresh()->status);

        $officer->update(['approval_limit' => 300000]);
        $this->post(route('loans.approve', $loan))->assertSessionHasNoErrors();
        $this->assertSame('Approved', $loan->refresh()->status);
    }

    public function test_a_top_up_clears_the_old_loan_and_pays_out_the_rest(): void
    {
        $director = $this->createStaff($this->institution, 'Director');
        $old = $this->createDisbursedLoan($this->institution, ['disbursement_date' => today()->toDateString()]);
        $old->schedules()->get()->each(fn ($row) => $row->update(['start_date' => today()->addMonthsNoOverflow($row->installment_no - 1), 'due_date' => today()->addMonthsNoOverflow($row->installment_no)]));
        $owed = app(RepaymentService::class)->payoffAmount($old, today());

        $form = ['payout_method' => 'Cash', 'product_id' => $old->product_id, 'client_id' => $old->client_id, 'tenor' => 3, 'refinances_loan_id' => $old->id];
        $old->product->update(['min_duration' => 1, 'max_duration' => 12]);
        $this->actingAs($director)->post(route('loans.store'), ['applied_amount' => $owed, ...$form])->assertSessionHasErrors('refinances_loan_id');
        $this->post(route('loans.store'), ['applied_amount' => 500000, ...$form])->assertSessionHasNoErrors();

        $new = Loan::latest('id')->first();
        $this->post(route('loans.approve', $new));
        $this->post(route('loans.disburse', $new), ['disbursement_date' => today()->toDateString()])->assertSessionHasNoErrors();

        $this->assertSame(['Paid', $owed], [$old->refresh()->status, (float) $new->refresh()->refinanced_amount]);
        $this->assertJournal(['1500' => 500000, '1000' => $owed - 500000, '2300' => -$owed], 'loan_disbursement', $new->id);
        $payment = LoanRepayment::sole();
        $this->assertJournal(['2300' => $owed, '1500' => -(float) $payment->principal, ...($payment->interest > 0 ? ['4000' => -(float) $payment->interest] : [])], 'loan_repayment', $payment->id);

        $this->post(route('loans.repayments.reverse', $payment), ['reason' => 'Mistake'])->assertSessionHasErrors('general');
        $this->assertSame('Paid', $old->refresh()->status);
    }

    public function test_a_late_loan_cannot_be_topped_up(): void
    {
        $old = $this->createDisbursedLoan($this->institution, ['disbursement_date' => today()->subMonths(2)->toDateString()]);
        $old->schedules()->first()->update(['due_date' => today()->subDays(10)]);
        $old->product->update(['min_duration' => 1, 'max_duration' => 12]);

        $this->actingAs($this->createStaff($this->institution, 'Director'))->post(route('loans.store'), [
            'product_id' => $old->product_id, 'client_id' => $old->client_id, 'tenor' => 3, 'applied_amount' => 900000, 'payout_method' => 'Cash', 'refinances_loan_id' => $old->id,
        ])->assertSessionHasErrors('refinances_loan_id');
        $this->assertSame(1, Loan::count());
    }

    public function test_staff_limited_to_a_branch_do_not_meet_the_others(): void
    {
        [$mine, $other] = collect(['Mbezi', 'Temeke'])->map(fn ($name) => Branch::create(['name' => $name, 'code' => strtoupper($name), 'institution_id' => $this->institution->id, 'is_active' => true]))->all();
        $here = $this->createDisbursedLoan($this->institution, ['branch_id' => $mine->id]);
        $there = $this->createDisbursedLoan($this->institution, ['branch_id' => $other->id, 'product_id' => $here->product_id]);
        $there->client->update(['branch_id' => $other->id]);
        app(RepaymentService::class)->record($there, 50000, today(), 'Cash');

        $officer = $this->createStaff($this->institution, 'Loan Officer');
        $officer->update(['branch_id' => $mine->id]);
        $this->actingAs($officer)->get(route('loans.show', $there))->assertOk();

        $officer->update(['branch_only' => true]);
        $this->get(route('loans.show', $there))->assertNotFound();
        $this->get(route('clients.show', $there->client_id))->assertNotFound();
        $this->get(route('loans.show', $here))->assertOk();
        $this->get(route('loans.index'))->assertSee($here->loan_no)->assertDontSee($there->loan_no);
        $this->assertSame(0, LoanRepayment::count());
        $this->get(route('dashboard'))->assertOk();

        // A record they make is filed under their branch whatever the form says.
        $client = $here->client;
        $here->product->update(['min_duration' => 1, 'max_duration' => 12]);
        $this->post(route('loans.store'), ['product_id' => $here->product_id, 'client_id' => $client->id, 'tenor' => 3, 'applied_amount' => 50000, 'payout_method' => 'Cash', 'branch_id' => $other->id]);
        $this->assertSame($mine->id, Loan::latest('id')->first()->branch_id);
    }

    public function test_a_director_sets_the_limits_of_staff(): void
    {
        $officer = $this->createStaff($this->institution, 'Loan Officer');
        $role = Role::firstOrCreate(['code' => 'loan_officer'], ['name' => 'Loan Officer', 'is_active' => true]);
        $form = ['name' => 'Asha', 'email' => $officer->email, 'role_id' => $role->id, 'approval_limit' => 500000, 'branch_only' => 1];

        $this->actingAs($this->createStaff($this->institution, 'Director'))->put(route('users.update', $officer), $form)->assertSessionHasErrors('branch_id');

        $branch = Branch::create(['name' => 'Mbezi', 'code' => 'MBZ', 'institution_id' => $this->institution->id, 'is_active' => true]);
        $this->put(route('users.update', $officer), [...$form, 'branch_id' => $branch->id])->assertSessionHasNoErrors();
        $this->assertSame([500000.0, true], [$officer->refresh()->approval_limit, $officer->branch_only]);
    }

    public function test_a_till_counts_the_cashiers_cash_and_posts_the_difference(): void
    {
        $cashier = $this->createStaff($this->institution, 'Cashier');
        $director = $this->createStaff($this->institution, 'Director');
        $loan = $this->createDisbursedLoan($this->institution);
        $pay = fn (float $amount, string $method) => $this->post(route('loans.repay', $loan), ['amount' => $amount, 'payment_method' => $method, 'payment_date' => today()->toDateString()]);

        $this->actingAs($cashier);
        $pay(1000, 'Cash');
        $this->post(route('accounting.till.open'), ['opening_amount' => 20000])->assertSessionHasNoErrors();
        $this->post(route('accounting.till.open'), ['opening_amount' => 5])->assertSessionHasErrors('general');
        $pay(50000, 'Cash');
        $pay(7000, 'Bank');
        $pay(30000, 'Cash');
        // Undone by the director, but the money came into this drawer.
        $this->actingAs($director)->post(route('loans.repayments.reverse', LoanRepayment::latest('id')->first()), ['reason' => 'Wrong loan'])->assertSessionHasNoErrors();

        $session = TillSession::sole();
        $this->actingAs($cashier)->get(route('accounting.till'))->assertOk()->assertSee('70,000');
        $this->post(route('accounting.till.close', $session), ['counted_amount' => 68000])->assertSessionHasErrors('general');
        $this->post(route('accounting.till.close', $session), ['counted_amount' => 68000, 'note' => 'Gave wrong change'])->assertSessionHasNoErrors();

        $this->assertSame([70000.0, -2000.0], [$session->refresh()->expected_amount, $session->difference]);
        $this->assertJournal(['6850' => 2000, '1000' => -2000], 'till_difference', $session->id);

        $this->post(route('accounting.till.review', $session))->assertForbidden();
        $this->actingAs($director)->post(route('accounting.till.review', $session))->assertSessionHasNoErrors();
        $this->get(route('accounting.till.show', $session))->assertOk()->assertSee('Gave wrong change');
    }

    public function test_cash_waits_for_an_open_till_when_the_director_asks_for_it(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        InstitutionSetting::setValue($this->institution->id, 'require_till', '1');
        $payment = ['amount' => 1000, 'payment_date' => today()->toDateString()];

        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->post(route('loans.repay', $loan), ['payment_method' => 'Cash', ...$payment])->assertSessionHasErrors('general');
        $this->post(route('loans.repay', $loan), ['payment_method' => 'Bank', 'reference' => 'SLIP-'.uniqid(), ...$payment])->assertSessionHasNoErrors();
        $this->post(route('accounting.till.open'), ['opening_amount' => 0]);
        $this->post(route('loans.repay', $loan), ['payment_method' => 'Cash', ...$payment])->assertSessionHasNoErrors();
        $this->assertSame(2, LoanRepayment::count());
    }

    public function test_a_cashier_cannot_open_the_till_page_of_a_colleague(): void
    {
        [$one, $two] = [$this->createStaff($this->institution, 'Cashier'), $this->createStaff($this->institution, 'Cashier')];
        $this->actingAs($one)->post(route('accounting.till.open'), ['opening_amount' => 0]);

        $this->actingAs($two)->get(route('accounting.till.show', TillSession::sole()))->assertNotFound();
        $this->post(route('accounting.till.close', TillSession::sole()), ['counted_amount' => 0])->assertNotFound();
    }
}

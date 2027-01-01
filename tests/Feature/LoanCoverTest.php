<?php

namespace Tests\Feature;

use App\Models\ClientRefund;
use App\Models\Coa;
use App\Models\Document;
use App\Models\Institution;
use App\Models\InsuranceClaim;
use App\Models\Insurer;
use App\Models\Loan;
use App\Models\User;
use App\Services\Alerts;
use App\Services\LoanCover;
use App\Services\LoanPayouts;
use App\Services\RepaymentService;
use App\Support\Tenant;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class LoanCoverTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private Insurer $insurer;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->travelTo('2026-07-01 09:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->actingAs($this->director);
        $this->insurer = Insurer::create(['name' => 'Bima Co', 'policy_no' => 'GL-1', 'commission_pct' => 20, 'institution_id' => $this->institution->id, 'is_active' => true]);
    }

    private function approved(): Loan
    {
        $product = $this->createLoanProduct($this->institution, ['insurance_pct' => 2, 'insurer_id' => $this->insurer->id, 'min_amount' => 1000, 'max_amount' => 5000000, 'min_duration' => 1, 'max_duration' => 12, 'duration_unit' => 'months']);

        return $this->createLoan($this->institution, ['product_id' => $product->id, 'status' => 'Approved', 'applied_amount' => 1000000, 'approved_amount' => 1000000, 'insurance_fee' => 20000, 'tenor' => 10, 'application_date' => '2026-07-01']);
    }

    private function payOut(Loan $loan): Loan
    {
        app(LoanPayouts::class)->payOut($loan->fresh(), Carbon::parse('2026-07-01'), 'Cash', $this->director->id);

        return $loan->fresh();
    }

    public function test_no_loan_with_insurance_is_paid_out_before_the_borrower_chose(): void
    {
        $loan = $this->approved();
        $this->get(route('loans.show', $loan))->assertOk()->assertSee('Ask the borrower about the insurance');
        try {
            $this->payOut($loan);
            $this->fail('It was paid out.');
        } catch (\DomainException $problem) {
            $this->assertStringContainsString('insurance', $problem->getMessage());
        }

        $this->post(route('loans.cover', $loan), ['insurance_choice' => 'Ours'])->assertSessionHasNoErrors();
        $loan = $this->payOut($loan);
        $this->assertEquals([20000, 16000], [$loan->insurance_fee, $loan->insurance_premium]);
        // After the payout the choice stands.
        $this->post(route('loans.cover', $loan), ['insurance_choice' => 'Own', 'own_insurer' => 'X', 'own_policy_no' => '1', 'own_policy_until' => '2027-07-01', 'policy_file' => UploadedFile::fake()->image('p.jpg')]);
        $this->assertSame('Ours', $loan->fresh()->insurance_choice);
    }

    public function test_a_borrower_with_their_own_policy_pays_no_insurance_fee(): void
    {
        $loan = $this->approved();
        $own = ['insurance_choice' => 'Own', 'own_insurer' => 'Jubilee', 'own_policy_no' => 'J-9', 'own_policy_until' => '2027-07-01'];
        $this->post(route('loans.cover', $loan), $own)->assertSessionHasErrors('policy_file');
        $this->post(route('loans.cover', $loan), $own + ['policy_file' => UploadedFile::fake()->image('policy.jpg')])->assertSessionHasNoErrors();
        $this->assertSame([LoanCover::PAPER, 0.0], [Document::sole()->type, (float) $loan->fresh()->insurance_fee]);

        // Another amount at the approval does not bring the fee back.
        $loan->update(['status' => 'Pending']);
        $this->post(route('loans.approve', $loan), ['approved_amount' => 900000])->assertSessionHasNoErrors();
        $this->assertEquals([900000, 0], [$loan->fresh()->approved_amount, $loan->fresh()->insurance_fee]);
        $this->assertNull($this->payOut($loan)->insurer_id);
        $this->get(route('loans.show', $loan))->assertOk()->assertSee('Jubilee');
    }

    public function test_an_own_policy_that_ended_stops_the_payout(): void
    {
        $loan = $this->approved();
        $loan->update(['insurance_choice' => 'Own', 'insurance_fee' => 0, 'own_insurer' => 'X', 'own_policy_no' => '1', 'own_policy_until' => '2026-06-30']);
        $this->expectException(\DomainException::class);
        $this->payOut($loan);
    }

    public function test_unused_insurance_goes_back_when_the_loan_ends_early(): void
    {
        $loan = $this->approved();
        $this->post(route('loans.cover', $loan), ['insurance_choice' => 'Ours']);
        $loan = $this->payOut($loan);
        $this->travelTo('2026-10-01 09:00');
        app(RepaymentService::class)->record($loan, app(RepaymentService::class)->payoffAmount($loan, now()), today(), 'Cash', null, $this->director->id);
        $loan->refresh();
        $left = (int) $loan->closed_date->diffInDays($loan->maturity_date);
        $all = (int) $loan->disbursement_date->diffInDays($loan->maturity_date);
        $unused = app(LoanCover::class)->unused($loan);
        $this->assertSame(floor(20000 * $left / $all), $unused);
        $this->assertGreaterThan(10000, $unused);
        $this->get(route('loans.show', $loan))->assertOk()->assertSee('of the insurance was not used');
        $this->get(route('loans.refunds'))->assertOk()->assertSee('Unused insurance');

        $give = fn (float $amount) => $this->post(route('loans.refunds.store', $loan), ['amount' => $amount, 'paid_on' => '2026-10-01', 'payment_method' => 'Cash', 'from_insurance' => 1]);
        $owed = $this->insurer->premiumsOwed();
        $give($unused + 1)->assertSessionHasErrors('general');
        $give($unused)->assertSessionHasNoErrors();
        $refund = ClientRefund::sole();
        $this->assertEquals(round($unused * 0.8, 2), $refund->premium_part);
        $this->assertEquals(round($owed - $refund->premium_part, 2), $this->insurer->premiumsOwed());
        $lines = Coa::where('code', '4300')->sole()->journalLines()->get();
        $this->assertEqualsWithDelta(4000 - ($unused - $refund->premium_part), $lines->sum('credit') - $lines->sum('debit'), 0.01);
        $this->assertSame(0.0, app(LoanCover::class)->unused($loan->fresh()));
        $this->get(route('insurance.insurers'))->assertOk();
        $this->get(route('insurance.index'))->assertOk();

        $this->post(route('loans.refunds.reverse', $refund), ['reason' => 'Wrong'])->assertSessionHasNoErrors();
        $this->assertSame($unused, app(LoanCover::class)->unused($loan->fresh()));
    }

    public function test_a_claim_leaves_only_with_its_papers_and_is_followed_up(): void
    {
        $loan = $this->approved();
        $this->post(route('loans.cover', $loan), ['insurance_choice' => 'Ours']);
        $loan = $this->payOut($loan);
        $this->travelTo('2026-07-10 09:00');
        $this->post(route('insurance.claims.store'), ['loan_id' => $loan->id, 'event' => 'Death', 'event_date' => '2026-07-09'])->assertSessionHasNoErrors();
        $claim = InsuranceClaim::sole();
        $this->assertContains('1 claim to send', array_column(app(Alerts::class)->waitingFor($this->director), 'title'));

        $send = fn () => $this->post(route('insurance.claims.send', $claim), ['sent_on' => '2026-07-10', 'insurer_reference' => 'BC-77']);
        $send();
        $this->assertNull($claim->fresh()->sent_on);
        $this->post(route('insurance.claims.decide', $claim), ['status' => 'Approved']);
        $this->assertSame('Submitted', $claim->fresh()->status);
        foreach ($claim->papers() as $paper) {
            $this->post(route('documents.store', ['loan-claim', $claim->id]), ['type' => $paper, 'file' => UploadedFile::fake()->image('a.jpg')])->assertSessionHasNoErrors();
        }
        $send();
        $this->assertSame(['BC-77', 'With the insurer'], [$claim->fresh()->insurer_reference, $claim->fresh()->step()]);
        $this->delete(route('documents.destroy', Document::latest('id')->first()))->assertForbidden();
        $this->get(route('insurance.claims.letter', $claim))->assertOk()->assertHeader('content-type', 'application/pdf');

        $this->travel(15)->days();
        $this->get(route('insurance.claims.show', $claim))->assertOk()->assertSee('No word from Bima Co');
        $this->assertContains('1 claim to follow up', array_column(app(Alerts::class)->waitingFor($this->director), 'title'));
        $this->post(route('insurance.claims.follow', $claim), ['on' => today()->toDateString(), 'note' => 'They pay next week'])->assertSessionHasNoErrors();
        $this->assertFalse($claim->fresh()->isQuiet());
        $this->post(route('insurance.claims.decide', $claim), ['status' => 'Approved'])->assertSessionHasNoErrors();
        $this->assertSame('Approved', $claim->fresh()->status);
    }

    public function test_another_institution_and_a_cashier_do_not_reach_a_claim_or_a_choice(): void
    {
        $loan = $this->approved();
        $claim = InsuranceClaim::create(['institution_id' => $this->institution->id, 'claim_no' => 'CLM-1', 'loan_id' => $loan->id, 'event' => 'Fire', 'event_date' => '2026-07-01', 'amount_claimed' => 1, 'status' => 'Submitted']);
        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->post(route('loans.cover', $loan), ['insurance_choice' => 'Ours'])->assertForbidden();
        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));
        $this->get(route('insurance.claims.show', $claim))->assertNotFound();
        $this->post(route('loans.cover', $loan), ['insurance_choice' => 'Ours'])->assertNotFound();
    }
}

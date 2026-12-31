<?php

namespace Tests\Feature;

use App\Models\DecisionRule;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\LoanDecision;
use App\Models\User;
use App\Services\LoanSchedules;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** What a decision on a loan was based on is kept as it was. */
class DecisionRecordTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private Loan $loan;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->loan = $this->createLoan($this->institution, ['status' => 'Pending', 'monthly_income' => 900000, 'monthly_expenses' => 300000]);
        app(LoanSchedules::class)->build($this->loan, (float) $this->loan->applied_amount);
        DecisionRule::create(['institution_id' => $this->institution->id, 'name' => 'Low income', 'field' => 'income', 'test' => 'lt', 'value' => 1000000, 'outcome' => 'refer', 'is_active' => true]);
    }

    /** @return array<string, string> */
    private function rows(LoanDecision $decision, string $group): array
    {
        return array_column($decision->content()['groups'][$group], 1, 0);
    }

    public function test_an_approval_keeps_the_facts_of_that_day(): void
    {
        $this->actingAs($this->director)->post(route('loans.approve', $this->loan), ['approval_note' => 'Known for years'])->assertSessionHasNoErrors();
        $decision = LoanDecision::sole();
        $this->loan->client->update(['first_name' => 'Changed']);
        $this->loan->fresh()->update(['monthly_income' => 1]);
        DecisionRule::query()->delete();

        $this->assertSame([LoanDecision::APPROVED, 'Known for years', $this->director->name], [$decision->outcome, $decision->note, $decision->decided_by_name]);
        $this->assertSame('TZS 900,000', $this->rows($decision, 'Money each month')['Income']);
        $this->assertSame(['Low income.'], $decision->content()['warnings']);
        $this->assertSame(['name' => 'Low income', 'asks' => 'Income in a month (TZS) is less than 1,000,000', 'found' => '900,000', 'result' => 'Only a director may approve, with a reason'], $decision->content()['rules'][0]);
        $this->assertStringNotContainsString('Changed', $this->rows($decision, 'Borrower')['Name']);

        $this->get(route('loans.show', $this->loan))->assertOk()->assertSee('See what it was based on');
        $this->get(route('loans.decision', [$this->loan, $decision]))->assertOk()->assertSee('TZS 900,000')->assertSee('It stays as it was')->assertSee('Low income');
        $this->get(route('loans.decision.pdf', [$this->loan, $decision]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_a_refusal_is_kept_with_its_reason(): void
    {
        $this->actingAs($this->director)->post(route('loans.reject', $this->loan), ['refusal_reason' => 'income'])->assertSessionHasNoErrors();

        $decision = LoanDecision::sole();
        $this->assertSame([LoanDecision::REFUSED, Loan::REFUSALS['income']], [$decision->outcome, $decision->note]);
        $this->assertSame('Rejected', $this->loan->fresh()->status);
    }

    public function test_an_approval_that_fails_leaves_no_record(): void
    {
        $this->actingAs($this->director)->post(route('loans.approve', $this->loan))->assertSessionHasErrors();

        $this->assertSame(0, LoanDecision::count());
    }

    public function test_a_change_made_in_the_database_is_noticed(): void
    {
        $this->actingAs($this->director)->post(route('loans.approve', $this->loan), ['approval_note' => 'Fine']);
        $decision = LoanDecision::sole();
        $this->assertTrue($decision->isUntouched());

        DB::table('loan_decisions')->update(['facts' => str_replace('900,000', '9,900,000', $decision->facts)]);
        $this->assertFalse($decision->fresh()->isUntouched());
        $this->get(route('loans.decision', [$this->loan, $decision]))->assertSee('This record was changed after the decision.');
    }

    public function test_another_institution_or_loan_cannot_open_it(): void
    {
        $this->actingAs($this->director)->post(route('loans.approve', $this->loan), ['approval_note' => 'Fine']);
        $decision = LoanDecision::sole();
        $other = $this->loan->replicate()->fill(['loan_no' => 'LN-OTHER', 'status' => 'Pending']);
        $other->save();
        $this->get(route('loans.decision', [$other, $decision]))->assertNotFound();

        $stranger = $this->createStaff($this->createInstitution('OTH'), 'Director');
        Tenant::clear();
        $this->actingAs($stranger)->get(route('loans.decision', [$this->loan, $decision]))->assertNotFound();
    }
}

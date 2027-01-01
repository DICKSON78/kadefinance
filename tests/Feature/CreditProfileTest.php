<?php

namespace Tests\Feature;

use App\Models\BureauReport;
use App\Models\ComplianceFiling;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\LoanDecision;
use App\Models\User;
use App\Services\Alerts;
use App\Services\BureauFile;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class CreditProfileTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        $this->travelTo('2026-08-15 09:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->actingAs($this->director);
    }

    public function test_the_bureau_file_has_running_lost_and_newly_paid_loans_of_those_who_agreed(): void
    {
        $this->travelTo('2026-06-01 09:00');
        $same = ['product_id' => $this->createLoanProduct($this->institution)->id];
        $running = $this->createDisbursedLoan($this->institution, $same);
        $lost = $this->createDisbursedLoan($this->institution, $same);
        $lost->update(['status' => 'Written_Off', 'written_off_at' => '2026-08-01', 'written_off_amount' => 5000]);
        $paid = $this->createDisbursedLoan($this->institution, $same);
        $paid->update(['status' => 'Paid', 'closed_date' => '2026-08-10']);
        $old = $this->createDisbursedLoan($this->institution, $same);
        $old->update(['status' => 'Paid', 'closed_date' => '2026-05-10']);
        foreach ([$running, $lost, $paid, $old] as $loan) {
            $loan->client->update(['consent_shared' => true]);
        }
        $hidden = $this->createDisbursedLoan($this->institution, $same);
        $hidden->client->update(['consent_shared' => false]);

        $this->travelTo('2026-08-15 09:00');
        $rows = app(BureauFile::class)->rows();
        $this->assertEqualsCanonicalizing([$running->id, $lost->id, $paid->id], $rows->pluck('loan.id')->all());
        $of = fn (Loan $loan): array => $rows->firstWhere('loan.id', $loan->id);
        $this->assertSame([75, 0], [$of($lost)['days'], $of($paid)['days']]);
        $this->assertGreaterThan(0, $of($lost)['owed']);
        $this->assertSame(0.0, $of($paid)['owed']);
        $this->get(route('compliance.crb'))->assertOk()->assertSee($lost->loan_no)->assertSee('Never repaid')->assertDontSee($hidden->loan_no);
        $sheet = $this->get(route('compliance.crb_export'))->assertOk()->getContent();
        $this->assertStringContainsString('2026-08-10', $sheet);

        $this->assertFalse(app(BureauFile::class)->isWaiting());
        $this->post(route('compliance.crb_sent'), ['sent_on' => '2026-08-15', 'reference' => 'CRB-1'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('audit_logs', ['action' => 'SEND', 'entity_type' => 'ComplianceFiling', 'entity_code' => 'BUREAU', 'institution_id' => $this->institution->id]);
        $this->assertSame('CRB-1', ComplianceFiling::sole()->reference);
        $this->assertFalse(app(BureauFile::class)->isWaiting());
        $this->travelTo('2026-09-02 09:00');
        $this->assertTrue(app(BureauFile::class)->isWaiting());
        $this->assertContains('Credit bureau file', array_column(app(Alerts::class)->waitingFor($this->director), 'title'));
        // Told once that it was paid off.
        $this->assertNotContains($paid->id, app(BureauFile::class)->rows()->pluck('loan.id'));
    }

    public function test_a_refused_applicant_is_told_why(): void
    {
        $loan = $this->createLoan($this->institution, ['status' => 'Pending', 'applied_amount' => 500000]);
        BureauReport::create(['institution_id' => $this->institution->id, 'client_id' => $loan->client_id, 'bureau' => 'Creditinfo', 'reported_on' => '2026-08-01', 'created_by' => $this->director->id]);
        $this->post(route('loans.reject', $loan), ['refusal_reason' => 'debts', 'notes' => 'Three loans elsewhere'])->assertSessionHasNoErrors();
        $this->assertSame('2026-08-15', $loan->fresh()->refused_on->toDateString());
        $this->assertContains('1 applicant to tell why', array_column(app(Alerts::class)->waitingFor($this->director), 'title'));
        $this->get(route('loans.show', $loan))->assertOk()->assertSee('Tell the applicant by 22 Aug 2026');

        $data = $this->get(route('loans.refusal', $loan))->assertOk()->assertHeader('content-type', 'application/pdf');
        $words = fn (bool $sw): string => view('loans.refusal_pdf', ['loan' => $loan->fresh(), 'decision' => LoanDecision::sole(), 'institution' => $this->institution, 'sw' => $sw, 'bureau' => BureauReport::sole()])->render();
        $this->assertStringContainsString('Tayari kuna madeni mengi', $words(true));
        $this->assertStringContainsString('Three loans elsewhere', $words(false));
        $this->assertStringContainsString('Creditinfo', $words(false));

        $this->post(route('loans.refusal.told', $loan), ['told_on' => '2026-08-14', 'told_how' => 'Phone call'])->assertSessionHasErrors('told_on');
        $this->post(route('loans.refusal.told', $loan), ['told_on' => '2026-08-15', 'told_how' => 'Phone call'])->assertSessionHasNoErrors();
        $this->assertSame('Phone call', $loan->fresh()->refusal_told_how);
        $this->post(route('loans.refusal.told', $loan), ['told_on' => '2026-08-15', 'told_how' => 'Phone call'])->assertConflict();
        $this->assertNotContains('1 applicant to tell why', array_column(app(Alerts::class)->waitingFor($this->director), 'title'));
    }

    public function test_an_sms_that_does_not_leave_tells_nobody(): void
    {
        $loan = $this->createLoan($this->institution, ['status' => 'Pending']);
        $this->post(route('loans.reject', $loan), ['refusal_reason' => 'income']);
        $loan->client->update(['phone' => '']);
        $this->post(route('loans.refusal.told', $loan), ['told_on' => '2026-08-15', 'told_how' => 'SMS']);
        $this->assertNull($loan->fresh()->refusal_told_on);
    }

    public function test_who_takes_an_application_back_is_not_told_why(): void
    {
        $loan = $this->createLoan($this->institution, ['status' => 'Pending']);
        $this->post(route('loans.reject', $loan), ['refusal_reason' => 'withdrawn']);
        $this->assertNull($loan->fresh()->refused_on);
    }

    public function test_the_credit_file_of_a_client(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $this->get(route('credit.index', ['rating' => 'none']))->assertOk()->assertSee($loan->client->first_name);
        $this->get(route('credit.index', ['client_id' => $loan->client_id]))->assertOk()->assertSee('How the score was reached')->assertSee($loan->loan_no);
        $this->get(route('credit.paper', $loan->client))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->post(route('credit.save'), ['client_id' => $loan->client_id])->assertSessionHasNoErrors();
        $this->get(route('credit.index', ['rating' => 'none']))->assertOk()->assertDontSee($loan->client->client_no);
        $this->get(route('clients.show', $loan->client))->assertOk()->assertSee('Credit bureau');

        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));
        $this->get(route('credit.paper', $loan->client))->assertNotFound();
        $this->get(route('loans.refusal', $loan))->assertNotFound();
    }
}

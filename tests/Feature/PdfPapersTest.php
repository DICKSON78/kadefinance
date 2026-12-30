<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Loan;
use App\Models\PayrollEmployee;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class PdfPapersTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private Loan $loan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->institution = $this->createInstitution();
        $this->loan = $this->createDisbursedLoan($this->institution);
        $this->actingAs($this->createStaff($this->institution, 'Director'));
    }

    public function test_the_papers_of_a_loan_and_of_an_employee_are_pdf_files(): void
    {
        $employee = PayrollEmployee::create(['institution_id' => $this->institution->id, 'emp_no' => 'EMP/9', 'first_name' => 'Asha', 'last_name' => '<b>Mrema</b>', 'joining_date' => '2024-01-01', 'exit_date' => '2026-06-30', 'basic_salary' => 500000, 'status' => 'Inactive']);
        $papers = [
            route('loans.agreement', $this->loan), route('loans.schedule', $this->loan), route('clients.statement', [$this->loan->client, 'pdf' => 1]),
            route('hr.staff.particulars', [$employee, 'view' => 'pdf']), route('hr.staff.certificate', [$employee, 'view' => 'pdf']),
        ];

        foreach ($papers as $paper) {
            $this->assertStringStartsWith('%PDF', $this->get($paper)->assertOk()->assertHeader('Content-Type', 'application/pdf')->getContent(), $paper);
        }
        $this->get(route('hr.staff.certificate', $employee))->assertOk()->assertSee('Asha &lt;b&gt;Mrema', false)->assertDontSee('<dd>Asha <b>', false);
        $this->assertStringContainsString('Certificate_EMP_9.pdf', $this->get($papers[4])->headers->get('Content-Disposition'));
    }

    public function test_the_schedule_paper_shows_the_loan_of_this_institution_only(): void
    {
        $html = view('loans.schedule_pdf', ['loan' => $this->loan->load('client', 'product', 'institution', 'schedules')])->render();
        $this->assertStringContainsString($this->loan->loan_no, $html);
        $this->assertStringContainsString(e($this->institution->name), $html);
        $this->assertStringContainsString(number_format($this->loan->schedules->sum('balance'), 2), $html);

        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'))->get(route('loans.schedule', $this->loan))->assertNotFound();
    }
}

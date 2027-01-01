<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\PayrollEmployee;
use App\Models\PayrollRun;
use App\Models\PayrollSalary;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PayrollExportTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();
        Tenant::clear();
        $this->institution = Institution::create(['name' => 'Payroll MFI', 'code' => 'PAY', 'is_active' => true]);
        $this->user = User::create(['name' => 'Admin', 'email' => 'admin@pay.tz', 'password' => bcrypt('password'), 'account_type' => 'Director', 'institution_id' => $this->institution->id]);
        $this->actingAs($this->user);
    }

    private function employee(array $overrides = []): PayrollEmployee
    {
        return PayrollEmployee::create(array_merge([
            'emp_no' => 'EXP-001', 'first_name' => 'Jane', 'last_name' => 'Export',
            'bank_name' => 'NMB Bank', 'bank_account_no' => '123456789',
            'status' => 'Active', 'institution_id' => $this->institution->id,
        ], $overrides));
    }

    private function payrollRun(): PayrollRun
    {
        return PayrollRun::create(['run_no' => 'RUN-EXP', 'payroll_month' => '2026-09', 'processed_by' => $this->user->id]);
    }

    public function test_bank_file_csv_contains_approved_salaries(): void
    {
        $emp = $this->employee();
        PayrollSalary::create(['employee_id' => $emp->id, 'payroll_month' => '2026-09', 'payroll_run_id' => $this->payrollRun()->id, 'net_pay' => 1500000, 'status' => 'Approved']);

        $response = $this->get(route('payroll.bank_file', ['month' => '2026-09', 'format' => 'csv']));

        $response->assertOk();
        $this->assertSame('text/csv; charset=UTF-8', $response->headers->get('Content-Type'));
        $content = str_replace('"', '', $response->streamedContent());
        $this->assertStringContainsString('Bank,Account No,Full Name,Net Pay (TZS)', $content);
        $this->assertStringContainsString('NMB BANK,123456789,JANE EXPORT,1500000.00', $content);
    }

    public function test_bank_file_txt_contains_fixed_width_rows(): void
    {
        $emp = $this->employee();
        PayrollSalary::create(['employee_id' => $emp->id, 'payroll_month' => '2026-09', 'net_pay' => 1500000, 'status' => 'Approved']);

        $response = $this->get(route('payroll.bank_file', ['month' => '2026-09', 'format' => 'txt']));

        $response->assertOk();
        $this->assertSame('text/plain; charset=UTF-8', $response->headers->get('Content-Type'));
        $content = $response->getContent();
        $this->assertStringContainsString('123456789', $content);
        $this->assertStringContainsString('JANE EXPORT', $content);
    }

    public function test_bank_file_returns_error_when_no_approved_salaries(): void
    {
        $emp = $this->employee();
        PayrollSalary::create(['employee_id' => $emp->id, 'payroll_month' => '2026-09', 'status' => 'Draft']);

        $response = $this->get(route('payroll.bank_file', ['month' => '2026-09']));

        $response->assertRedirect();
        $response->assertSessionHasErrors('general');
    }
}

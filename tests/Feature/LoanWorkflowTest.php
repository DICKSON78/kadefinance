<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Coa;
use App\Models\Institution;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\RepaymentSchedule;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoanWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private array $fixtures = [];

    private function scaffold(): User
    {
        $institution = Institution::create([
            'name' => 'Test MFI',
            'code' => 'TST',
            'is_active' => true,
        ]);

        $user = User::create([
            'name' => 'Alice',
            'username' => 'alice',
            'email' => 'alice@test.co.tz',
            'password' => bcrypt('password'),
            'institution_id' => $institution->id,
            'is_active' => true,
        ]);

        $client = Client::create([
            'client_no' => 'CUS-TST-00001',
            'first_name' => 'Bob',
            'last_name' => 'Client',
            'gender' => 'Male',
            'phone' => '0712345678',
            'institution_id' => $institution->id,
            'is_active' => true,
        ]);

        $product = LoanProduct::create([
            'name' => 'Group Loan',
            'code' => 'GRP',
            'interest_rate' => 10,
            'rate_frequency' => 'monthly',
            'interest_method' => 'flat',
            'repayment_frequency' => 'monthly',
            'institution_id' => $institution->id,
            'is_active' => true,
        ]);

        Coa::create(['code' => '1500', 'name' => 'Loans Portfolio', 'type' => 'Asset', 'normal_balance' => 'Debit', 'institution_id' => $institution->id]);
        Coa::create(['code' => '1510', 'name' => 'Loan Loss Provision', 'type' => 'Asset', 'normal_balance' => 'Credit', 'institution_id' => $institution->id]);

        $this->fixtures = ['institution' => $institution, 'client' => $client, 'product' => $product];

        return $user;
    }

    private function makeLoan(string $no, string $status, string $code = 'TST'): Loan
    {
        $inst = $code === 'TST' ? $this->fixtures['institution'] : Institution::where('code', $code)->first();

        return Loan::create([
            'loan_no' => $no,
            'product_id' => $this->fixtures['product']->id,
            'client_id' => $this->fixtures['client']->id,
            'applied_amount' => 1000000,
            'approved_amount' => 1000000,
            'disbursed_amount' => 1000000,
            'tenor' => 12,
            'interest_rate' => 10,
            'status' => $status,
            'institution_id' => $inst->id,
        ]);
    }

    public function test_write_off_requires_an_active_loan_and_records_audit(): void
    {
        $user = $this->scaffold();
        $this->actingAs($user);

        $loan = $this->makeLoan('LN-TST-00001', 'Active');

        RepaymentSchedule::create([
            'loan_id' => $loan->id,
            'installment_no' => 1,
            'principal' => 500000,
            'interest' => 50000,
            'total' => 550000,
            'balance' => 550000,
            'status' => 'Pending',
            'institution_id' => $user->institution_id,
        ]);

        $response = $this->post(route('loans.writeoff', $loan), ['reason' => 'Client deceased']);

        $response->assertRedirect();

        $this->assertSame('Written_Off', $loan->fresh()->status);
        $this->assertNotNull($loan->fresh()->written_off_at);
        $this->assertSame(1050000.0, (float) $loan->fresh()->written_off_amount);
        $this->assertTrue((bool) $loan->fresh()->is_non_accrual);
        $this->assertDatabaseHas('audit_logs', ['action' => 'WRITE_OFF', 'entity_id' => $loan->id]);
        $this->assertDatabaseHas('journal_entries', [
            'reference_type' => 'loan_write_off',
            'reference_id' => $loan->id,
        ]);
    }

    public function test_pending_loan_cannot_be_written_off(): void
    {
        $user = $this->scaffold();
        $this->actingAs($user);

        $loan = $this->makeLoan('LN-TST-00002', 'Pending');

        $response = $this->post(route('loans.writeoff', $loan), ['reason' => 'Test']);

        $response->assertForbidden();
        $this->assertSame('Pending', $loan->fresh()->status);
    }

    public function test_write_off_is_tenant_scoped_to_the_institution(): void
    {
        $user = $this->scaffold();
        $otherInstitution = Institution::create(['name' => 'Other MFI', 'code' => 'OTH', 'is_active' => true]);

        $loan = Loan::create([
            'loan_no' => 'LN-OTH-00001',
            'product_id' => $this->fixtures['product']->id,
            'client_id' => $this->fixtures['client']->id,
            'applied_amount' => 200000,
            'approved_amount' => 200000,
            'tenor' => 6,
            'interest_rate' => 12,
            'status' => 'Active',
            'institution_id' => $otherInstitution->id,
        ]);

        $this->actingAs($user);

        // Acting user tenant-scope should hide the foreign institution's loan.
        $scopedCount = Loan::where('id', $loan->id)->count();
        $this->assertSame(0, $scopedCount);

        $this->assertDatabaseHas('loans', ['id' => $loan->id, 'institution_id' => $otherInstitution->id]);
    }
}
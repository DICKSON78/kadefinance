<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CrbExportTest extends TestCase
{
    use RefreshDatabase;

    private function makeInstitution(): User
    {
        $institution = Institution::create(['name' => 'CRB MFI', 'code' => 'CRB', 'is_active' => true]);

        return User::create([
            'name' => 'CRB Admin', 'username' => 'crb-admin', 'email' => 'crb@test.co.tz',
            'password' => bcrypt('password'), 'account_type' => 'Director', 'institution_id' => $institution->id, 'is_active' => true,
        ]);
    }

    private function makeLoan(int $institutionId, int $clientId, int $productId, string $no, float $amount): Loan
    {
        return Loan::create([
            'loan_no' => $no, 'product_id' => $productId, 'client_id' => $clientId,
            'applied_amount' => $amount, 'approved_amount' => $amount, 'disbursed_amount' => $amount,
            'tenor' => 12, 'interest_rate' => 10, 'status' => 'Active',
            'disbursement_date' => today(), 'institution_id' => $institutionId,
        ]);
    }

    public function test_crb_export_includes_only_consented_borrowers(): void
    {
        $user = $this->makeInstitution();
        $this->actingAs($user);
        $inst = $user->institution;

        $product = LoanProduct::create([
            'name' => 'Group Loan', 'code' => 'GRP', 'interest_rate' => 10,
            'rate_frequency' => 'monthly', 'interest_method' => 'flat',
            'repayment_frequency' => 'monthly', 'institution_id' => $inst->id, 'is_active' => true,
        ]);

        $consented = Client::create([
            'client_no' => 'CUS-CRB-0001', 'first_name' => 'Consented', 'last_name' => 'Borrower',
            'gender' => 'Male', 'phone' => '+255700111222', 'id_type' => 'NIDA', 'id_number' => '1234',
            'institution_id' => $inst->id, 'consent_shared' => true, 'consent_date' => today(), 'is_active' => true,
        ]);
        $notConsented = Client::create([
            'client_no' => 'CUS-CRB-0002', 'first_name' => 'No', 'last_name' => 'Consent',
            'gender' => 'Female', 'phone' => '+255700333444', 'id_type' => 'NIDA', 'id_number' => '5678',
            'institution_id' => $inst->id, 'consent_shared' => false, 'is_active' => true,
        ]);

        $this->makeLoan($inst->id, $consented->id, $product->id, 'LN-CRB-0001', 1000000);
        $this->makeLoan($inst->id, $notConsented->id, $product->id, 'LN-CRB-0002', 2000000);

        $response = $this->get(route('compliance.crb_export'));

        $response->assertOk();
        $csv = $response->getContent();
        $this->assertStringContainsString('Consented Borrower', $csv);
        $this->assertStringContainsString('LN-CRB-0001', $csv);
        $this->assertStringNotContainsString('No Consent', $csv);
        $this->assertStringNotContainsString('LN-CRB-0002', $csv);
    }
}

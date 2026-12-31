<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\CollateralType;
use App\Models\Group;
use App\Models\Guarantor;
use App\Models\Institution;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\Sector;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class LoanApplicationTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private Client $client;

    private LoanProduct $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->institution = $this->createInstitution();
        $this->client = $this->createClient($this->institution);
        $this->product = $this->createLoanProduct($this->institution, ['requires_guarantors' => 2]);
        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'));
    }

    /** @return array<string, mixed> */
    private function application(array $changes = []): array
    {
        return [
            'client_id' => $this->client->id, 'product_id' => $this->product->id, 'applied_amount' => 300000, 'tenor' => 3, 'payout_method' => 'Cash',
            'guarantor1' => ['first_name' => 'Juma', 'last_name' => 'Ally', 'phone' => '0755000001', 'relationship' => 'Brother', 'id_number' => 'ID-1'],
            'guarantor2' => ['first_name' => 'Rose', 'last_name' => 'Mushi', 'phone' => '0755000002'],
            ...$changes,
        ];
    }

    public function test_an_application_keeps_everything_the_borrower_states(): void
    {
        Storage::fake('local');
        $known = Guarantor::create(['first_name' => 'Juma', 'last_name' => 'Ally', 'phone' => '0755000001', 'id_number' => 'ID-1', 'institution_id' => $this->institution->id, 'is_active' => true]);
        $sector = Sector::create(['name' => 'Trade', 'code' => 'TRD']);
        $type = CollateralType::create(['name' => 'Vehicle', 'code' => 'VEH', 'is_active' => true]);

        $this->post(route('loans.store'), $this->application([
            'application_date' => today()->subDays(2)->toDateString(), 'sector_id' => $sector->id, 'repayment_source' => 'Shop sales',
            'monthly_income' => 900000, 'monthly_expenses' => 400000, 'other_installments' => 100000, 'payout_method' => 'Mobile_Money', 'payout_provider' => 'mixx', 'payout_name' => 'Bob Client', 'payout_account' => '0712345678',
            'collaterals' => [['collateral_type_id' => $type->id, 'description' => 'Motorcycle MC 123', 'value' => 2000000]],
            'documents' => [['type' => 'Salary slip', 'file' => UploadedFile::fake()->create('slip.pdf', 50, 'application/pdf')]],
        ]))->assertSessionHasNoErrors();

        $loan = Loan::sole();
        $this->assertSame([$known->id, 'Rose', 400000.0, today()->subDays(2)->toDateString()], [$loan->guarantor1_id, $loan->guarantor2->first_name, $loan->monthlyCapacity(), $loan->application_date->toDateString()]);
        $this->assertSame([1, 1, 3], [$loan->collaterals()->count(), $loan->documents()->count(), $loan->schedules()->count()]);
        $this->assertEquals([900000, $sector->id], [$this->client->refresh()->monthly_income, $this->client->sector_id]);
        $this->get(route('loans.show', $loan))->assertOk()->assertSee('Shop sales')->assertSee('Salary slip')->assertSee('0755000002');
        $this->get(route('loans.edit', $loan))->assertOk()->assertSee('Shop sales');
    }

    public function test_a_group_loan_needs_a_group_the_client_belongs_to(): void
    {
        $group = Group::create(['name' => 'Umoja', 'code' => 'G-1', 'institution_id' => $this->institution->id, 'is_active' => true]);

        $this->post(route('loans.store'), $this->application(['client_type' => 'group']))->assertSessionHasErrors('group_id');
        $this->post(route('loans.store'), $this->application(['client_type' => 'group', 'group_id' => $group->id]))->assertSessionHasErrors('group_id');
        $this->assertDatabaseCount('guarantors', 0);

        $group->members()->attach($this->client->id, ['role' => 'Member', 'institution_id' => $this->institution->id]);
        $this->post(route('loans.store'), $this->application(['client_type' => 'group', 'group_id' => $group->id]))->assertSessionHasNoErrors();
        $this->assertSame($group->id, Loan::sole()->group_id);
    }

    public function test_guarantors_must_be_enough_different_and_not_the_borrower(): void
    {
        $this->post(route('loans.store'), $this->application(['guarantor2' => null]))->assertSessionHasErrors('guarantor1_id');
        $this->post(route('loans.store'), $this->application(['guarantor2' => ['first_name' => 'Bob', 'last_name' => 'Client', 'phone' => '+255 712 345 678']]))->assertSessionHasErrors('guarantor2.phone');
        $this->post(route('loans.store'), $this->application(['guarantor2' => ['first_name' => 'Juma', 'last_name' => 'Ally', 'phone' => '0755000009', 'id_number' => 'ID-1']]))->assertSessionHasErrors('guarantor2_id');
        $this->assertDatabaseCount('loans', 0);
    }

    public function test_a_pending_application_can_be_corrected_and_a_decided_one_cannot(): void
    {
        $this->post(route('loans.store'), $this->application())->assertSessionHasNoErrors();
        $loan = Loan::sole();

        $this->put(route('loans.update', $loan), ['applied_amount' => 400000, 'tenor' => 4, 'payout_method' => 'Cash', 'repayment_source' => 'Harvest', 'guarantor1_id' => $loan->guarantor1_id, 'guarantor2_id' => $loan->guarantor2_id])->assertSessionHasNoErrors();
        $this->assertEquals([400000, 'Harvest', 4], [$loan->refresh()->approved_amount, $loan->repayment_source, $loan->schedules()->count()]);

        $loan->update(['status' => 'Approved']);
        $this->get(route('loans.edit', $loan))->assertForbidden();
    }

    public function test_issuing_a_loan_from_the_client_page_starts_with_that_client(): void
    {
        $loan = $this->get(route('loans.create', ['client_id' => $this->client->id]))->assertOk()->viewData('loan');

        $this->assertSame($this->client->id, $loan->client_id);
    }

    public function test_the_client_form_sends_its_token_and_keeps_work_bank_and_next_of_kin(): void
    {
        $this->get(route('clients.create'))->assertOk()->assertSee('name="_token"', false);
        $this->post(route('clients.store'), ['first_name' => 'Asha', 'last_name' => 'Said', 'gender' => 'Female', 'phone' => '0766000000', 'check_no' => 'CH-9', 'bank_name' => 'NMB', 'next_of_kin_name' => 'Salum'])->assertSessionHasNoErrors();

        $client = Client::where('first_name', 'Asha')->sole();
        $this->get(route('clients.show', $client))->assertOk()->assertSee('CH-9')->assertSee('Salum');
    }
}

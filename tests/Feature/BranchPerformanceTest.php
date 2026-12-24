<?php

namespace Tests\Feature;

use App\Models\Branch;
use App\Models\Coa;
use App\Models\Institution;
use App\Models\JournalEntry;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\Region;
use App\Models\User;
use App\Services\RepaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class BranchPerformanceTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-06-20 10:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->actingAs($this->director);
    }

    private function createBranch(string $name, ?string $region = null, ?Institution $institution = null): Branch
    {
        return Branch::create([
            'name' => $name, 'code' => uniqid(), 'is_active' => true,
            'institution_id' => ($institution ?? $this->institution)->id,
            'region_id' => $region ? Region::firstOrCreate(['name' => $region])->id : null,
        ]);
    }

    private function lend(Branch $branch): Loan
    {
        $product = LoanProduct::first() ?? $this->createLoanProduct($this->institution);

        return $this->createDisbursedLoan($this->institution, ['branch_id' => $branch->id, 'product_id' => $product->id]);
    }

    private function row(Branch $branch, array $query = []): array
    {
        return $this->get(route('reports.branches', $query))->assertOk()->viewData('rows')->firstWhere('id', $branch->id);
    }

    public function test_each_branch_gets_its_own_figures_and_the_period_before(): void
    {
        [$mwanza, $arusha] = [$this->createBranch('Mwanza', 'Mwanza'), $this->createBranch('Arusha', 'Arusha')];
        $this->lend($arusha);
        foreach (['2026-05-25', '2026-06-05', '2026-06-15'] as $date) {
            app(RepaymentService::class)->record($this->lend($mwanza), 130000, $date, 'Cash');
        }

        $row = $this->row($mwanza, ['from' => '2026-06-01', 'to' => '2026-06-20']);

        $this->assertSame([260000.0, 60000.0, 600000.0], [$row['figures']['collected'], $row['figures']['income'], $row['figures']['portfolio']]);
        $this->assertSame([130000.0, 30000.0], [$row['previous']['collected'], $row['previous']['income']]);
        $this->assertSame(100.0, $row['change']['collected']);
        $this->assertSame(1, $row['rank']);
        $this->assertSame(0.0, $this->row($arusha)['figures']['collected']);
    }

    public function test_portfolio_at_risk_is_the_whole_unpaid_principal_of_late_loans(): void
    {
        $branch = $this->createBranch('Mbeya');
        $this->lend($branch);
        $this->lend($branch)->schedules()->where('installment_no', 1)->update(['due_date' => '2026-06-10']);

        $figures = $this->row($branch)['figures'];

        $this->assertSame([600000.0, 300000.0, 50.0], [$figures['portfolio'], $figures['at_risk'], $figures['par']]);
        $this->assertSame(0.0, $figures['collection_rate']);
    }

    public function test_expenses_come_from_the_ledger_and_unlinked_ones_are_mentioned(): void
    {
        $branch = $this->createBranch('Tanga');
        foreach ([[$branch->id, 40000], [null, 75000]] as [$branchId, $amount]) {
            $entry = JournalEntry::create(['journal_no' => uniqid(), 'entry_date' => '2026-06-05', 'description' => 'Rent', 'status' => 'Posted', 'institution_id' => $this->institution->id, 'branch_id' => $branchId]);
            $entry->lines()->create(['coa_id' => Coa::where('type', 'Expense')->first()->id, 'debit' => $amount, 'credit' => 0]);
            $entry->lines()->create(['coa_id' => Coa::where('code', '1000')->first()->id, 'debit' => 0, 'credit' => $amount]);
        }

        $this->assertSame([40000.0, -40000.0], [$this->row($branch)['figures']['expenses'], $this->row($branch)['figures']['net']]);
        $this->get(route('reports.branches'))->assertSee('Not linked to any branch')->assertSee('expenses TZS 75.0K');
    }

    public function test_map_and_region_filter(): void
    {
        [$mwanza, $arusha] = [$this->createBranch('Lake office', 'Mwanza'), $this->createBranch('North office', 'Arusha')];
        $this->lend($mwanza);
        $this->createBranch('Nowhere');

        $regions = collect($this->get(route('reports.branches'))->assertOk()->assertSee('Mwanza')->viewData('regionRows'));
        $this->assertSame(['Mwanza', 'Arusha', null], $regions->pluck('name')->all());
        $this->assertSame(300000.0, $regions->firstWhere('name', 'Mwanza')['portfolio']);

        $rows = $this->get(route('reports.branches', ['region' => 'Arusha']))->viewData('rows');
        $this->assertSame([$arusha->id], $rows->pluck('id')->all());
    }

    public function test_one_branch_in_depth(): void
    {
        $branch = $this->createBranch('Dodoma', 'Dodoma');
        app(RepaymentService::class)->record($this->lend($branch), 130000, '2026-06-15', 'Mobile_Money');

        $this->get(route('reports.branches', ['branch' => $branch->id]))->assertOk()
            ->assertSeeInOrder(['Dodoma', '#1', 'What the score is made of', 'Collections by payment method', 'Mobile Money'])
            ->assertViewHas('trend', fn (array $trend) => array_sum($trend['collected'][$branch->id]) == 130000);
    }

    public function test_only_people_who_may_compare_branches_get_in_and_only_to_their_own(): void
    {
        $other = $this->createBranch('Rival', null, $this->createInstitution('OTH'));

        $this->get(route('reports.branches'))->assertOk()->assertDontSee('Rival');
        $this->get(route('reports.branches', ['branch' => $other->id]))->assertNotFound();
        $this->actingAs($this->createStaff($this->institution, 'Accountant'))->get(route('reports.branches'))->assertOk();
        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))->get(route('reports.branches'))->assertForbidden();
        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->get(route('reports.branches'))->assertForbidden();
    }

    public function test_the_region_of_a_branch_is_saved(): void
    {
        $region = Region::firstOrCreate(['name' => 'Tabora']);

        $this->post(route('admin.branches.store'), ['name' => 'Tabora', 'code' => 'TAB', 'region_id' => $region->id])->assertSessionHasNoErrors();

        $this->assertSame($region->id, Branch::firstWhere('code', 'TAB')->region_id);
    }
}

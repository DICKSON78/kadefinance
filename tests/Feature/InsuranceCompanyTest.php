<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\Insurance\Claim;
use App\Models\Insurance\Policy;
use App\Models\Insurance\Treaty;
use App\Models\NotificationLog;
use App\Models\User;
use App\Services\Insurance\Claims;
use App\Services\Insurance\Reinsurance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesInsuranceData;
use Tests\TestCase;

class InsuranceCompanyTest extends TestCase
{
    use CreatesInsuranceData, RefreshDatabase;

    private Institution $insurer;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2027-01-01 09:00');
        $this->insurer = $this->createInsurer();
        $this->director = $this->createInsuranceStaff($this->insurer);
        $this->actingAs($this->director);
    }

    /** @param  array<string, mixed>  $changes */
    private function saveQuote(array $changes = []): TestResponse
    {
        return $this->post(route('ins.policies.store'), [
            'product_id' => $this->createInsuranceProduct($this->insurer)->id, 'customer_id' => $this->createInsured($this->insurer)->id,
            'starts_on' => '2027-01-01', 'months' => 12, 'instalments' => 2, 'items' => [['description' => 'Toyota Hilux', 'identifier' => 'T 123 ABC', 'sum_insured' => 30000000, 'rate' => 4]], ...$changes,
        ]);
    }

    private function claim(): Claim
    {
        return app(Claims::class)->register($this->issuePolicy($this->insurer), ['loss_on' => '2027-01-01', 'notified_on' => '2027-01-01', 'cause' => 'Theft', 'claimant_name' => 'Asha', 'estimate' => 1000000]);
    }

    public function test_an_insurer_opens_its_own_dashboard_and_none_of_the_lending_apps(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('ins.index'));
        $this->get(route('ins.index'))->assertOk()->assertSee('Insurance ERP');
        foreach (['loans.index', 'savings.index', 'vicoba.index', 'reports.portfolio', 'insurance.index'] as $route) {
            $this->get(route($route))->assertRedirect(route('home'));
        }
        $this->get(route('home'))->assertOk()->assertSee('Payroll')->assertDontSee('VICOBA');
    }

    public function test_a_lender_cannot_open_the_insurance_company_app(): void
    {
        $lender = Institution::create(['name' => 'Lender', 'code' => 'LND', 'mfi_tier' => 'Tier 2', 'is_active' => true]);
        $this->actingAs($this->createInsuranceStaff($lender))->get(route('ins.index'))->assertRedirect(route('home'));
        $this->get(route('home'))->assertOk()->assertDontSee(route('ins.index'));
    }

    public function test_every_page_opens_with_and_without_records(): void
    {
        $pages = ['ins.index', 'ins.customers.index', 'ins.customers.create', 'ins.quotes', 'ins.policies.index', 'ins.policies.create', 'ins.renewals', 'ins.premium', 'ins.commission',
            'ins.claims.index', 'ins.claims.create', 'ins.reinsurance', 'ins.reports', 'ins.reports.premium', 'ins.closings', 'ins.products.index', 'ins.products.create', 'ins.intermediaries'];
        foreach ($pages as $page) {
            $this->get(route($page))->assertOk();
        }

        $treaty = $this->createTreaty($this->insurer, 'Quota share', ['ceded_rate' => 20]);
        $claim = $this->claim();
        $quote = $this->createQuote($this->insurer);
        foreach ([...$pages, ['ins.reinsurance', ['tab' => 'treaties']], ['ins.reinsurance', ['tab' => 'payments']], ['ins.premium', ['tab' => 'receipts']], ['ins.customers.show', $claim->policy->customer_id], ['ins.customers.edit', $claim->policy->customer_id],
            ['ins.policies.show', $claim->policy_id], ['ins.policies.document', $claim->policy_id], ['ins.policies.show', $quote], ['ins.policies.edit', $quote], ['ins.policies.document', $quote], ['ins.claims.show', $claim], ['ins.claims.create', ['policy' => $claim->policy_id]],
            ['ins.products.show', $claim->policy->product_id], ['ins.products.edit', $claim->policy->product_id], ['ins.reinsurers.bordereau', $treaty->shares()->value('reinsurer_id')], ['ins.reports.premium', ['export' => 'csv']]] as $page) {
            $this->get(route(...(array) $page))->assertOk();
        }
    }

    public function test_a_quotation_becomes_a_paid_policy(): void
    {
        $this->saveQuote()->assertSessionHasNoErrors();
        $policy = Policy::sole();
        $quotation = $this->get(route('ins.policies.document', $policy))->assertOk();
        $this->assertStringStartsWith('%PDF', $quotation->getContent());
        $this->assertStringContainsString('Quotation_', (string) $quotation->headers->get('Content-Disposition'));
        $this->post(route('ins.policies.issue', $policy))->assertSessionHasNoErrors();
        $this->assertStringContainsString('Policy_POL-2027-00001', (string) $this->get(route('ins.policies.document', $policy))->assertOk()->headers->get('Content-Disposition'));
        $this->assertSame('POL-2027-00001', $policy->fresh()->policy_no);

        $this->post(route('ins.receipts.store', $policy), ['kind' => 'Receipt', 'amount' => 717500, 'received_on' => '2027-01-01', 'method' => 'Mobile_Money'])->assertSessionHasNoErrors();
        $this->assertSame(717500.0, $policy->fresh()->balance());
        $this->get(route('ins.receipts.show', $policy->receipts()->sole()))->assertOk()->assertSee('717,500.00');
    }

    public function test_life_cover_needs_beneficiaries_that_share_everything(): void
    {
        $life = $this->createInsuranceProduct($this->insurer, ['class' => 'Life', 'rate' => 0.5, 'authority_limit' => null])->id;
        $person = fn (float $share) => ['name' => 'Ali', 'relationship' => 'Child', 'share' => $share];

        $this->saveQuote(['product_id' => $life])->assertSessionHasErrors('beneficiaries');
        $this->saveQuote(['product_id' => $life, 'beneficiaries' => [$person(60), $person(30)]])->assertSessionHasErrors('beneficiaries');
        $this->saveQuote(['product_id' => $life, 'beneficiaries' => [$person(60), $person(40)]])->assertSessionHasNoErrors();
        $this->assertSame(2, Policy::sole()->beneficiaries()->count());
    }

    public function test_an_ended_treaty_sends_the_quotation_to_a_director(): void
    {
        $this->createTreaty($this->insurer, 'Quota share', ['ceded_rate' => 20, 'starts_on' => '2026-01-01', 'ends_on' => '2026-12-31']);
        $this->saveQuote();

        $this->assertSame('Referred', Policy::sole()->status);
        $this->assertStringContainsString('No treaty covers the start date', Policy::sole()->referral[0]);
    }

    public function test_an_excess_of_loss_treaty_is_owed_to_its_members_when_saved(): void
    {
        $members = $this->createTreaty($this->insurer, 'Quota share', ['ceded_rate' => 10])->shares()->pluck('reinsurer_id');
        $data = ['name' => 'Motor XL', 'kind' => 'Excess of loss', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'retention' => 5000000, 'capacity' => 50000000, 'premium' => 2000000];

        $this->post(route('ins.treaties.store'), $data + ['members' => [['reinsurer_id' => $members[0], 'share' => 90]]])->assertSessionHasErrors('members');
        $this->post(route('ins.treaties.store'), $data + ['members' => [['reinsurer_id' => $members[0], 'share' => 100]]])->assertSessionHasNoErrors();

        $this->assertSame(-2000000.0, $this->accountBalance($this->insurer, '2820'));
        $this->delete(route('ins.treaties.destroy', Treaty::firstWhere('name', 'Motor XL')))->assertSessionHas('error');
    }

    /** @return array<string, array{string, string, string, bool}> */
    public static function duties(): array
    {
        return [
            'underwriter issues' => ['Underwriter', 'post', 'ins.policies.issue', true],
            'cashier does not issue' => ['Cashier', 'post', 'ins.policies.issue', false],
            'claims officer does not issue' => ['Claims Officer', 'post', 'ins.policies.issue', false],
            'underwriter takes no money' => ['Underwriter', 'post', 'ins.receipts.store', false],
            'cashier takes money' => ['Cashier', 'post', 'ins.receipts.store', true],
            'underwriter sets no prices' => ['Underwriter', 'get', 'ins.products.create', false],
            'accountant sees the reserves' => ['Accountant', 'get', 'ins.closings', true],
            'claims officer does not see the reserves' => ['Claims Officer', 'get', 'ins.closings', false],
        ];
    }

    #[DataProvider('duties')]
    public function test_each_role_does_its_own_work(string $role, string $method, string $route, bool $allowed): void
    {
        $quote = $this->createQuote($this->insurer);
        $this->actingAs($this->createInsuranceStaff($this->insurer, $role));
        $status = $this->{$method}(route($route, str_contains($route, 'policies.') || str_contains($route, 'receipts.') ? $quote : []))->status();

        $this->assertSame(! $allowed, $status === 403, "Answered {$status}");
    }

    public function test_a_claims_officer_cannot_decide_and_an_underwriter_cannot_approve_a_referral(): void
    {
        $claim = $this->claim();
        $large = $this->createQuote($this->insurer, ['items' => [['description' => 'Bus', 'sum_insured' => 90000000, 'rate' => 4]]]);

        $this->actingAs($this->createInsuranceStaff($this->insurer, 'Claims Officer'))->post(route('ins.claims.decide', $claim), ['decision' => 'reject', 'note' => 'No'])->assertForbidden();
        $this->post(route('ins.claims.step', $claim), ['step' => 'acknowledged_on', 'date' => '2027-01-01'])->assertSessionHasNoErrors();
        $this->actingAs($this->createInsuranceStaff($this->insurer, 'Underwriter'))->post(route('ins.policies.decide', $large), ['decision' => 'approve'])->assertForbidden();
        $this->assertSame('Referred', $large->fresh()->status);
    }

    public function test_one_insurer_never_sees_or_uses_the_records_of_another(): void
    {
        $claim = $this->claim();
        $other = $this->createInsurer('OTH');
        $this->actingAs($this->createInsuranceStaff($other));

        $this->get(route('ins.policies.show', $claim->policy_id))->assertNotFound();
        $this->get(route('ins.policies.document', $claim->policy_id))->assertNotFound();
        $this->get(route('ins.claims.show', $claim->id))->assertNotFound();
        $this->post(route('ins.receipts.store', $claim->policy_id), ['kind' => 'Receipt', 'amount' => 1, 'received_on' => '2027-01-01', 'method' => 'Cash'])->assertNotFound();
        $this->post(route('ins.policies.store'), [
            'product_id' => $claim->policy->product_id, 'customer_id' => $claim->policy->customer_id, 'starts_on' => '2027-01-01', 'months' => 12, 'instalments' => 1, 'items' => [['description' => 'X', 'sum_insured' => 1, 'rate' => 1]],
        ])->assertSessionHasErrors(['product_id', 'customer_id']);
    }

    public function test_customers_are_reminded_once_of_premium_and_renewal(): void
    {
        $policy = $this->issuePolicy($this->insurer, ['instalments' => 2]);
        $this->travelTo('2027-01-30 08:00');
        $this->artisan('insurance:reminders')->assertSuccessful();
        $this->artisan('insurance:reminders')->assertSuccessful();
        $this->assertStringContainsString("TZS 1,435,000 of premium for policy {$policy->policy_no}", NotificationLog::sole()->content);

        $this->travelTo('2027-12-05 08:00');
        $this->artisan('insurance:reminders')->assertSuccessful();
        $this->assertStringContainsString('ends on 31/12/2027', NotificationLog::latest('id')->first()->content);
    }

    public function test_the_accounts_agree_with_what_customers_and_reinsurers_owe(): void
    {
        $this->createTreaty($this->insurer, 'Quota share', ['ceded_rate' => 30, 'commission_rate' => 25]);
        $claim = $this->claim();
        $this->post(route('ins.receipts.store', $claim->policy_id), ['kind' => 'Receipt', 'amount' => 400000, 'received_on' => '2027-01-01', 'method' => 'Bank']);

        $this->assertSame($claim->policy->fresh()->balance(), $this->accountBalance($this->insurer, '1560'));
        $account = app(Reinsurance::class)->accounts($this->insurer->id)->sole();
        $this->assertSame(-$account['payable'], $this->accountBalance($this->insurer, '2820'));
        $this->assertSame(round($account['receivable'] + $account['outstanding'], 2), $this->accountBalance($this->insurer, '1570'));
    }
}

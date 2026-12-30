<?php

namespace Tests\Feature;

use App\Models\BureauReport;
use App\Models\Client;
use App\Models\ClientCheck;
use App\Models\DecisionRule;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\User;
use App\Services\CreditBureau;
use App\Services\CreditScoringService;
use App\Services\LendingLimits;
use App\Services\Webhooks;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class DecisionTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private LoanProduct $product;

    private Loan $loan;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-01 09:00:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->product = $this->createLoanProduct($this->institution);
        $this->loan = $this->createLoan($this->institution, ['product_id' => $this->product->id, 'monthly_income' => 500000]);
        $this->client = $this->loan->client;
        $this->client->update(['date_of_birth' => '2000-01-01', 'consent_shared' => true, 'id_number' => '20000101-1']);
        $this->actingAs($this->director);
    }

    /** @param  array<string, mixed>  $values */
    private function rule(array $values): void
    {
        $this->post(route('loans.decisions.store'), $values + ['name' => 'Own rule', 'test' => 'lt', 'value' => 0, 'outcome' => 'refer'])->assertSessionHasNoErrors();
    }

    /** @return list<string> */
    private function problems(): array
    {
        return app(LendingLimits::class)->problems($this->loan->fresh(), 300000);
    }

    /** @return array<string, array{string, string, float, bool}> */
    public static function ruleResults(): array
    {
        return [
            'below' => ['age', 'lt', 28, true], 'not below' => ['age', 'lt', 27, false], 'at most' => ['age', 'lte', 27, true], 'above' => ['amount', 'gt', 299999, true], 'not above' => ['amount', 'gt', 300000, false],
            'at least' => ['income', 'gte', 500000, true], 'exactly' => ['guarantors', 'eq', 0, true], 'what is not known proves nothing' => ['bureau_score', 'lt', 1000, false],
        ];
    }

    #[DataProvider('ruleResults')]
    public function test_a_rule_holds_only_when_its_test_does(string $field, string $test, float $value, bool $holds): void
    {
        $this->rule(['field' => $field, 'test' => $test, 'value' => $value]);

        $this->assertSame($holds ? ['Own rule.'] : [], $this->problems());
    }

    public function test_a_refusal_cannot_be_talked_around_but_a_referral_can(): void
    {
        $approve = fn () => $this->post(route('loans.approve', $this->loan), ['approval_note' => 'I know them']);
        $this->rule(['name' => 'Too young', 'field' => 'age', 'test' => 'lt', 'value' => 30, 'outcome' => 'refuse']);
        $approve()->assertSessionHasErrors('general');

        DecisionRule::sole()->update(['outcome' => 'refer']);
        $this->post(route('loans.approve', $this->loan))->assertSessionHasErrors('general');
        $approve()->assertSessionHasNoErrors();

        DecisionRule::sole()->update(['outcome' => 'refuse']);
        $this->post(route('loans.disburse', $this->loan), ['disbursement_date' => today()->toDateString()])->assertSessionHasErrors('general');
        $this->assertSame('Approved', $this->loan->fresh()->status);
    }

    public function test_a_warning_is_shown_and_stops_nothing(): void
    {
        $this->rule(['name' => 'No bureau report yet', 'field' => 'bureau_score', 'test' => 'unknown', 'outcome' => 'note']);

        $this->assertSame([], $this->problems());
        $this->get(route('loans.show', $this->loan))->assertOk()->assertSee('No bureau report yet');
    }

    public function test_rules_and_weights_change_the_score(): void
    {
        $score = fn (): int => app(CreditScoringService::class)->assess($this->client->fresh(), $this->loan->fresh())['score'];
        $before = $score();
        $this->rule(['field' => 'age', 'test' => 'gte', 'value' => 18, 'outcome' => 'points', 'points' => 7]);
        $this->assertSame($before + 7, $score());
        DecisionRule::sole()->delete();

        // Only the ability to repay counts, and somebody without a record cannot pass 79.
        $weights = array_fill_keys(array_keys(CreditScoringService::WEIGHTS), 0);
        $save = fn (array $weights) => $this->post(route('loans.decisions.settings'), ['weights' => $weights, 'check_days' => ['Low' => 700, 'Medium' => 300, 'High' => 100]]);
        $save($weights)->assertSessionHasErrors('weights');
        $save(['affordability' => 100] + $weights)->assertSessionHasNoErrors();
        $result = app(CreditScoringService::class)->assess($this->client->fresh(), $this->loan->fresh());
        $this->assertSame([100, 79], [$result['factors'][2]['points'], $result['score']]);
        $this->assertSame([0, 0], [$result['factors'][0]['max'], $result['factors'][3]['max']]);
        $this->post(route('loans.decisions.store'), ['name' => 'Loop', 'field' => 'score', 'test' => 'lt', 'value' => 50, 'outcome' => 'points', 'points' => 5])->assertSessionHasErrors('outcome');
    }

    public function test_a_product_can_ask_for_a_score_and_a_fresh_bureau_report(): void
    {
        $this->product->update(['min_score' => 100, 'bureau_days' => 30]);
        $this->assertCount(2, $this->problems());

        $report = ['bureau' => 'Any bureau', 'reported_on' => '2027-01-15', 'score' => 640, 'defaults' => 0];
        $this->post(route('clients.bureau.store', $this->client), $report)->assertSessionHasNoErrors();
        $this->assertCount(2, $this->problems());
        $this->post(route('clients.bureau.store', $this->client), ['reported_on' => '2027-02-15'] + $report)->assertSessionHasNoErrors();
        $this->assertCount(1, $this->problems());
    }

    public function test_a_report_needs_consent_and_keeps_its_file(): void
    {
        Storage::fake('local');
        $send = fn () => $this->post(route('clients.bureau.store', $this->client), ['bureau' => 'Any bureau', 'reported_on' => '2027-02-15', 'total_debt' => 90000, 'file' => UploadedFile::fake()->create('report.pdf', 20, 'application/pdf')]);
        $this->client->update(['consent_shared' => false]);
        $send()->assertSessionHasErrors('general');
        $this->assertSame([0, 0], [BureauReport::count(), $this->client->documents()->count()]);

        $this->client->update(['consent_shared' => true]);
        $send()->assertSessionHasNoErrors();
        $this->assertSame($this->client->documents()->sole()->id, BureauReport::sole()->document_id);
        $this->get(route('clients.show', $this->client))->assertOk()->assertSee('90,000');
    }

    private function connect(): void
    {
        $this->partialMock(Webhooks::class)->shouldReceive('publicAddress')->andReturn(['bureau.test', 443, '203.0.113.5']);
        $this->post(route('loans.decisions.bureau'), ['name' => 'Test bureau', 'url' => 'https://bureau.test/report', 'header' => 'X-Key', 'token' => 'secret-1', 'ask' => ['id_number' => 'nationalId'], 'answer' => ['score' => 'data.score', 'total_debt' => 'data.debts.total', 'reference' => 'id']])->assertSessionHasNoErrors();
    }

    public function test_the_bureau_is_asked_with_its_own_names_and_only_what_was_chosen(): void
    {
        $this->connect();
        Http::fake(['bureau.test/*' => Http::sequence()->push(['id' => 'R-9', 'data' => ['score' => 712, 'debts' => ['total' => '1500000.50']]])->push(['error' => 'x'], 500)->push(['other' => 1])]);

        $this->post(route('clients.bureau.fetch', $this->client))->assertSessionHasNoErrors();
        $report = BureauReport::sole();
        $this->assertSame([712, 1500000.5, 'R-9', true, null], [$report->score, $report->total_debt, $report->reference, $report->is_fetched, $report->defaults]);
        Http::assertSent(fn (Request $request) => $request->data() === ['nationalId' => '20000101-1'] && $request->hasHeader('X-Key', 'secret-1'));

        $this->post(route('clients.bureau.fetch', $this->client))->assertSessionHasErrors('general');
        $this->post(route('clients.bureau.fetch', $this->client))->assertSessionHasErrors('general');
        $this->assertSame(1, BureauReport::count());
    }

    public function test_the_key_is_kept_sealed_never_shown_and_does_not_follow_a_new_address(): void
    {
        $this->connect();
        $this->assertStringNotContainsString('secret-1', (string) InstitutionSetting::getValue($this->institution->id, CreditBureau::SETTING));
        $this->get(route('loans.decisions'))->assertOk()->assertSee('Test bureau')->assertDontSee('secret-1');

        $this->post(route('loans.decisions.bureau'), ['name' => 'Test bureau', 'url' => 'https://bureau.test/report', 'header' => 'X-Key', 'answer' => ['score' => 's']]);
        $this->assertTrue(CreditBureau::isConnected($this->institution->id));
        $this->post(route('loans.decisions.bureau'), ['name' => 'Test bureau', 'url' => 'https://elsewhere.test/report', 'answer' => ['score' => 's']]);
        $this->assertFalse(CreditBureau::isConnected($this->institution->id));
    }

    public function test_an_address_inside_the_network_is_refused(): void
    {
        $this->post(route('loans.decisions.bureau'), ['url' => 'https://127.0.0.1/report', 'token' => 'x'])->assertSessionHasErrors('url');
        $this->post(route('loans.decisions.bureau'), ['url' => 'http://203.0.113.5/report', 'token' => 'x'])->assertSessionHasErrors('url');
    }

    public function test_a_loan_can_need_a_client_whose_identity_was_checked(): void
    {
        $this->post(route('loans.decisions.settings'), ['needs_check' => 1, 'weights' => CreditScoringService::WEIGHTS, 'check_days' => ['Low' => 700, 'Medium' => 300, 'High' => 100]])->assertSessionHasNoErrors();
        $this->assertStringContainsString('has not been checked', $this->problems()[0]);
        $check = fn (array $values) => $this->post(route('clients.checks.store', $this->client), $values + ['risk' => 'Low', 'passed' => 1]);

        $check(['id_seen' => 1])->assertSessionHasErrors('general');
        $check(['passed' => 0])->assertSessionHasErrors('note');
        $this->get(route('clients.checks'))->assertOk()->assertSee($this->client->client_no);
        $check(['id_seen' => 1, 'face_matches' => 1])->assertSessionHasNoErrors();
        $this->assertSame([], $this->problems());
        $this->assertSame('2029-01-29', ClientCheck::sole()->next_on->toDateString());
        $this->get(route('clients.checks'))->assertDontSee($this->client->client_no);

        $this->travelTo('2029-02-01 09:00:00');
        $this->assertStringContainsString('must be checked again', $this->problems()[0]);
        $this->get(route('clients.checks'))->assertSee($this->client->client_no);
    }

    public function test_somebody_in_public_office_is_always_high_risk(): void
    {
        $this->client->update(['is_pep' => true]);
        $all = ['id_seen' => 1, 'face_matches' => 1, 'risk' => 'Low', 'passed' => 1];

        $this->post(route('clients.checks.store', $this->client), $all)->assertSessionHasErrors('general');
        $this->post(route('clients.checks.store', $this->client), $all + ['address_seen' => 1, 'lists_checked' => 1])->assertSessionHasNoErrors();
        $this->assertSame('High', ClientCheck::sole()->risk);
    }

    public function test_only_a_director_writes_rules_and_institutions_do_not_mix(): void
    {
        $this->rule(['field' => 'age', 'test' => 'gt', 'value' => 1]);
        $rule = DecisionRule::sole();
        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))->get(route('loans.decisions'))->assertForbidden();
        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->post(route('clients.checks.store', $this->client))->assertForbidden();

        Tenant::clear();
        $other = $this->createInstitution('OTH');
        $this->actingAs($this->createStaff($other, 'Director'))->delete(route('loans.decisions.destroy', $rule))->assertNotFound();
        $this->post(route('clients.bureau.fetch', $this->client))->assertNotFound();
        $loan = $this->createLoan($other);
        $this->assertSame([], app(LendingLimits::class)->problems($loan, 300000));
    }
}

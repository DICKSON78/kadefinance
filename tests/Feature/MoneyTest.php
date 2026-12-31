<?php

namespace Tests\Feature;

use App\Models\BankAccount;
use App\Models\BankReconciliation;
use App\Models\BankStatementLine;
use App\Models\Coa;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Models\MoneyMove;
use App\Models\MoneySending;
use App\Models\User;
use App\Services\MoneyAccounts;
use App\Services\MoneyTrail;
use App\Support\ReportPeriod;
use App\Support\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Concerns\CreatesInsuranceData;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class MoneyTest extends TestCase
{
    use CreatesInsuranceData, CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo('2026-07-10 10:00');
        $this->institution = $this->createInstitution();
        InstitutionSetting::setValue($this->institution->id, MoneyAccounts::SETTING, '1');
        $this->actingAs($this->director = $this->createStaff($this->institution, 'Director'));
    }

    private function coa(string $code): Coa
    {
        return Coa::withoutGlobalScopes()->where('institution_id', $this->institution->id)->where('code', $code)->sole();
    }

    private function putIn(float $amount, string $code = '1100', string $day = '2026-07-01'): void
    {
        app(MoneyAccounts::class)->all($this->institution->id);
        $this->post(route('accounting.money.in'), ['to_coa_id' => $this->coa($code)->id, 'source' => 'owners', 'amount' => $amount, 'moved_on' => $day])->assertSessionHasNoErrors();
    }

    private function approved(array $attributes = []): Loan
    {
        return $this->createLoan($this->institution, ['product_id' => $this->createLoanProduct($this->institution, ['code' => uniqid()])->id, 'status' => 'Approved', ...$attributes]);
    }

    private function payOut(Loan $loan, array $place = [])
    {
        return $this->post(route('loans.disburse', $loan), ['disbursement_date' => '2026-07-10', ...$this->toBank(), ...$place]);
    }

    public function test_a_loan_cannot_be_paid_from_an_account_that_does_not_have_the_money(): void
    {
        $loan = $this->approved();
        $this->payOut($loan)->assertSessionHasErrors('general');
        $this->assertSame('Approved', $loan->fresh()->status);
        $this->assertDatabaseCount('money_sendings', 0);

        $this->putIn(300000);
        $this->payOut($loan)->assertSessionHasNoErrors();
        $this->assertSame(0.0, $this->accountBalance($this->institution, '1100'));
        $this->payOut($this->approved())->assertSessionHasErrors('general');
    }

    public function test_a_payout_cannot_be_dated_before_the_money_came_in(): void
    {
        $this->putIn(1000000, day: '2026-07-05');
        $loan = $this->approved(['application_date' => '2026-06-20']);

        $this->payOut($loan, ['disbursement_date' => '2026-07-02'])->assertSessionHasErrors('general');
        $this->assertSame('Approved', $loan->fresh()->status);
        $this->assertSame(1000000.0, $this->accountBalance($this->institution, '1100'));

        $this->payOut($loan, ['disbursement_date' => '2026-07-06'])->assertSessionHasNoErrors();
        $this->assertSame('Disbursed', $loan->fresh()->status);
    }

    public function test_money_leaves_and_enters_the_account_that_was_chosen(): void
    {
        $this->post(route('accounting.money.open'), ['kind' => 'Bank', 'name' => 'NMB Mbeya', 'provider' => 'nmb', 'account_number' => '2011'])->assertSessionHasNoErrors();
        $nmb = BankAccount::where('name', 'NMB Mbeya')->sole();
        $this->assertSame('1101', $nmb->coa->code);
        $this->putIn(500000, '1101');

        $loan = $this->approved();
        $this->payOut($loan, ['money_account_id' => $nmb->id])->assertSessionHasNoErrors();
        $this->assertSame([200000.0, 0.0], [$this->accountBalance($this->institution, '1101'), $this->accountBalance($this->institution, '1100')]);
        $this->assertSame($nmb->coa_id, MoneySending::sole()->coa_id);

        $this->post(route('accounting.money.between'), ['from_coa_id' => $nmb->coa_id, 'to_coa_id' => $this->coa('1000')->id, 'amount' => 100000, 'fee' => 1000, 'moved_on' => '2026-07-10'])->assertSessionHasNoErrors();
        $this->assertSame([99000.0, 100000.0], [$this->accountBalance($this->institution, '1101'), $this->accountBalance($this->institution, '1000')]);

        $this->post(route('accounting.money.reverse', MoneyMove::latest('id')->first()), ['reason' => 'Wrong day'])->assertSessionHasNoErrors();
        $this->assertSame(200000.0, $this->accountBalance($this->institution, '1101'));
        $this->post(route('accounting.money.state', $nmb))->assertSessionHasErrors('general');
    }

    public function test_the_trail_explains_every_shilling_that_came_and_went(): void
    {
        $this->putIn(1000000);
        $loan = $this->approved(['processing_fee' => 6000]);
        $this->payOut($loan)->assertSessionHasNoErrors();
        $this->post(route('loans.repay', $loan), ['amount' => 130000, 'payment_date' => '2026-07-10', 'payment_method' => 'Cash'])->assertSessionHasNoErrors();

        $trail = app(MoneyTrail::class);
        $period = new ReportPeriod(CarbonImmutable::parse('2026-07-01'), CarbonImmutable::parse('2026-07-31'));
        $places = $trail->places($this->institution->id, $period);
        $reasons = $trail->reasons($this->institution->id, $period);
        $this->assertSame(836000.0, $places->sum('closing'));
        $this->assertSame($places->sum('closing') - $places->sum('opening'), $reasons['in']->sum() - $reasons['out']->sum());
        $this->assertSame([0.0, 0.0], array_column($trail->proof($this->institution->id, today()->toDateString()), 'difference'));
        $this->get(route('accounting.money'))->assertOk()->assertSee('Proof that nothing is missing')->assertSee('Agrees');
    }

    public function test_an_application_says_where_the_loan_is_to_be_received(): void
    {
        $product = $this->createLoanProduct($this->institution);
        $form = ['client_id' => $this->createClient($this->institution)->id, 'product_id' => $product->id, 'applied_amount' => 300000, 'tenor' => 3];
        $this->post(route('loans.store'), $form)->assertSessionHasErrors('payout_method');
        $this->post(route('loans.store'), $form + ['payout_method' => 'Bank', 'payout_provider' => 'mpesa', 'payout_account' => 'my account'])->assertSessionHasErrors(['payout_provider', 'payout_account', 'payout_name']);
        $this->post(route('loans.store'), $form + ['payout_method' => 'Mobile_Money', 'payout_provider' => 'mpesa', 'payout_account' => '12345', 'payout_name' => 'Bob'])->assertSessionHasErrors('payout_account');
        $this->post(route('loans.store'), $form + ['payout_method' => 'Mobile_Money', 'payout_provider' => 'mpesa', 'payout_account' => '0754 000 001', 'payout_name' => 'Bob Client'])->assertSessionHasNoErrors();
        $this->assertSame('mpesa', Loan::sole()->payout_provider);
    }

    public function test_a_payout_is_followed_until_somebody_else_confirms_it_arrived(): void
    {
        $this->putIn(2000000);
        $loan = $this->approved(['payout_method' => 'Bank', 'payout_provider' => 'crdb', 'payout_account' => '0150 111 222', 'payout_name' => 'Bob Client']);

        // Another account than the one asked for needs a reason in writing.
        $this->payOut($loan, ['payout_account' => '0999888777'])->assertSessionHasErrors('payout_note');
        $this->payOut($loan, ['payout_account' => '0150111222', 'payout_reference' => 'ft-1'])->assertSessionHasNoErrors();
        $sending = MoneySending::sole();
        $this->assertSame(['0150111222', 'FT-1', 'Sent', 300000.0], [$sending->account_no, $sending->reference, $sending->status, $sending->amount]);

        // The account now belongs to one client, and the reference was used.
        $second = $this->approved();
        $this->payOut($second, ['payout_account' => '0150111222'])->assertSessionHasErrors('payout_note');
        $this->payOut($second, ['payout_reference' => 'FT-1'])->assertSessionHasErrors('general');

        $this->post(route('loans.money_sent.settle', $sending), ['arrived' => 1])->assertSessionHasErrors('general');
        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))->post(route('loans.money_sent.settle', $sending), ['arrived' => 1])->assertSessionHasNoErrors();
        $this->assertSame('Received', $sending->fresh()->status);

        $this->get(route('loans.money_sent', ['from' => '2026-07-01', 'to' => '2026-07-31']))->assertOk()->assertSee('CRDB Bank')->assertViewHas('people', 1)
            ->assertViewHas('places', fn ($places) => $places->sole()->provider === 'crdb' && (float) $places->sole()->total === 300000.0);
        $this->assertStringContainsString('0150111222', $this->get(route('loans.money_sent', ['export' => 'csv']))->streamedContent());

        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'))->post(route('loans.money_sent.settle', $sending), ['arrived' => 0, 'note' => 'x'])->assertNotFound();
    }

    private function bring(string $csv)
    {
        return $this->post(route('accounting.reconciliation.import'), ['coa_id' => $this->coa('1100')->id, 'file' => UploadedFile::fake()->createWithContent('july.csv', $csv)]);
    }

    public function test_a_statement_is_matched_explained_and_checked_by_a_second_person(): void
    {
        $this->putIn(1000000);
        $loan = $this->approved();
        $this->payOut($loan, ['payout_reference' => 'FT900'])->assertSessionHasNoErrors();
        $csv = "Date,Description,Reference,Debit,Credit,Balance\n01/07/2026,Capital,CAP,,1000000,1000000\n10/07/2026,Transfer,FT900,300000,,700000\n10/07/2026,Monthly charge,CHG,5000,,695000\n";
        $this->bring($csv)->assertSessionHasNoErrors();
        $this->assertSame(3, BankStatementLine::count());
        $charge = BankStatementLine::whereDoesntHave('matches')->sole();
        $this->assertSame(-5000.0, (float) $charge->amount);
        $this->bring($csv);
        $this->assertSame(3, BankStatementLine::count());

        $bank = $this->coa('1100');
        $form = ['coa_id' => $bank->id, 'started_at' => '2026-07-01', 'ended_at' => '2026-07-10', 'closing_balance' => 695000];
        $this->post(route('accounting.reconciliation.store'), $form)->assertSessionHasNoErrors();
        $first = BankReconciliation::sole();
        $this->assertSame([false, -5000.0], [(bool) $first->reconciled, (float) $first->difference]);

        $this->get(route('accounting.reconciliation.lines', $bank))->assertOk()->assertSee('Monthly charge');
        $this->post(route('accounting.reconciliation.write', $charge), ['coa_id' => $this->coa('6300')->id, 'note' => 'Bank charge'])->assertSessionHasNoErrors();
        $this->assertSame(695000.0, $this->accountBalance($this->institution, '1100'));
        $this->put(route('accounting.reconciliation.update', $first), $form)->assertSessionHasNoErrors();
        $this->assertTrue((bool) $first->fresh()->reconciled);

        $this->post(route('accounting.reconciliation.check', $first))->assertSessionHasErrors('general');
        $this->actingAs($this->createStaff($this->institution, 'Accountant'))->post(route('accounting.reconciliation.check', $first))->assertSessionHasNoErrors();
        $this->delete(route('accounting.reconciliation.destroy', $first))->assertSessionHasErrors('general');
        $this->assertDatabaseCount('bank_reconciliations', 1);
        $this->get(route('accounting.reconciliation.index'))->assertOk();
    }

    public function test_what_the_bank_has_not_seen_waits_in_the_next_reconciliation(): void
    {
        $this->putIn(1000000);
        $this->travelTo('2026-08-31 10:00');
        $this->payOut($this->approved(), ['disbursement_date' => '2026-07-31'])->assertSessionHasNoErrors();
        $bank = $this->coa('1100');
        $lines = $bank->journalLines()->orderBy('id')->pluck('id');
        $this->post(route('accounting.reconciliation.store'), ['coa_id' => $bank->id, 'started_at' => '2026-07-01', 'ended_at' => '2026-07-31', 'closing_balance' => 1000000, 'cleared' => [$lines[0]]])->assertSessionHasNoErrors();
        $this->assertSame([true, -300000.0], [(bool) BankReconciliation::sole()->reconciled, (float) BankReconciliation::sole()->waiting_amount]);

        $this->get(route('accounting.reconciliation.create', ['coa_id' => $bank->id, 'started_at' => '2026-08-01', 'ended_at' => '2026-08-31']))->assertOk();
        $this->post(route('accounting.reconciliation.store'), ['coa_id' => $bank->id, 'started_at' => '2026-08-01', 'ended_at' => '2026-08-31', 'closing_balance' => 700000, 'cleared' => [$lines[1]]])->assertSessionHasNoErrors();
        $this->assertTrue((bool) BankReconciliation::latest('id')->first()->reconciled);
    }

    public function test_the_accounts_of_another_institution_are_out_of_reach(): void
    {
        $this->putIn(1000);
        $move = MoneyMove::sole();
        $account = BankAccount::where('kind', 'Bank')->sole();
        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));

        $this->post(route('accounting.money.reverse', $move), ['reason' => 'x'])->assertNotFound();
        $this->post(route('accounting.money.state', $account))->assertNotFound();
        $this->post(route('accounting.money.in'), ['to_coa_id' => $account->coa_id, 'source' => 'owners', 'amount' => 5, 'moved_on' => '2026-07-01'])->assertSessionHasErrors('to_coa_id');
        $this->actingAs($this->createStaff(Institution::where('code', 'OTH')->sole(), 'Cashier'))->get(route('accounting.money'))->assertForbidden();
    }
}

<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\Complaint;
use App\Models\ComplianceDuty;
use App\Models\ComplianceFiling;
use App\Models\Document;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\InstitutionType;
use App\Models\LoanProduct;
use App\Models\NotificationLog;
use App\Models\SavingsAccount;
use App\Models\SavingsProduct;
use App\Models\SavingsTransaction;
use App\Models\StrLog;
use App\Models\User;
use App\Services\Alerts;
use App\Services\Currencies;
use App\Services\FiuReports;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class ComplianceTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-07-01 09:00'); // A Wednesday.
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->client = $this->createClient($this->institution);
        $this->actingAs($this->director);
        Tenant::set($this->institution->id);
    }

    private function dollar(float $rate = 2500): void
    {
        app(Currencies::class)->record($this->institution->id, 'USD', $rate, today(), $this->director->id);
    }

    private function move(float $amount, string $method, ?string $on = null): void
    {
        $account = SavingsAccount::firstOrCreate(['client_id' => $this->client->id], ['institution_id' => $this->institution->id, 'account_no' => 'SA-1', 'product_id' => SavingsProduct::firstOrCreate(['code' => 'ORD'], ['name' => 'Ordinary', 'type' => 'savings', 'interest_rate' => 5, 'days_in_year' => '365', 'institution_id' => $this->institution->id, 'is_active' => true])->id, 'balance' => 0, 'status' => 'Active', 'opened_at' => '2026-01-01']);
        $row = SavingsTransaction::create(['savings_account_id' => $account->id, 'type' => 'Deposit', 'amount' => $amount, 'balance_before' => 0, 'balance_after' => $amount, 'payment_method' => $method]);
        SavingsTransaction::whereKey($row->id)->update(['created_at' => $on ?? now()]);
    }

    private function complain(array $more = []): Complaint
    {
        $this->post(route('compliance.complaint_store'), $more + ['complainant_name' => 'Asha', 'contact' => '0712000111', 'category' => 'Loan', 'description' => 'Charged twice', 'received_at' => now()->format('Y-m-d\TH:i')])->assertSessionHasNoErrors();

        return Complaint::latest('id')->first();
    }

    public function test_cash_and_transfers_have_their_own_limits_in_dollars(): void
    {
        $this->dollar();
        $this->move(24000000, 'Cash', '2026-07-01 08:00');
        $this->move(2400000, 'Mobile_Money', '2026-07-01 08:00');
        $this->move(2600000, 'Mobile_Money', '2026-07-01 08:30');

        $rows = app(FiuReports::class)->rows('2026-07-01', '2026-07-01');
        $this->assertSame([[ComplianceFiling::TRANSFER, 2600000.0, 1]], $rows->map(fn (array $row): array => [$row['kind'], $row['amount'], $row['count']])->all());

        // One more note, and the cash of the day reaches 10,000 dollars.
        $this->move(1000000, 'Cash', '2026-07-01 08:45');
        $this->assertSame(25000000.0, app(FiuReports::class)->rows('2026-07-01', '2026-07-01')->firstWhere('kind', ComplianceFiling::CASH)['amount']);
    }

    public function test_small_transfers_of_one_day_count_together_at_ten_thousand_dollars(): void
    {
        $this->dollar();
        for ($i = 0; $i < 11; $i++) {
            $this->move(2300000, 'Bank', '2026-07-01 08:00');
        }

        $row = app(FiuReports::class)->rows('2026-07-01', '2026-07-01')->sole();
        $this->assertSame([25300000.0, 11], [$row['amount'], $row['count']]);
    }

    public function test_the_report_is_due_in_five_working_days_and_is_marked_as_sent_once(): void
    {
        $this->dollar();
        $this->move(30000000, 'Cash', '2026-07-02 08:00');
        $this->travelTo('2026-07-03 09:00');
        $row = app(FiuReports::class)->rows('2026-07-01', '2026-07-03')->sole();
        // Thursday, and a weekend in between.
        $this->assertSame('2026-07-09', $row['due']->toDateString());

        $days = ['from' => '2026-07-01', 'to' => '2026-07-03'];
        $this->get(route('compliance.ctr', $days))->assertOk()->assertSee('30,000,000')->assertDontSee('Bring in the dollar rate');
        $this->post(route('compliance.ctr_sent'), $days + ['sent_on' => '2026-07-03'])->assertSessionHasErrors('keys');
        $send = fn () => $this->post(route('compliance.ctr_sent'), $days + ['keys' => [$row['key'], 'Cash|2026-07-02|999'], 'sent_on' => '2026-07-03', 'reference' => 'FIU-7']);
        $send()->assertSessionHasNoErrors();
        $send();
        $this->assertSame(['FIU-7', '2026-07-03'], [ComplianceFiling::sole()->reference, ComplianceFiling::sole()->sent_on->toDateString()]);
        $this->assertSame(0, app(FiuReports::class)->waiting()->count());
        $this->get(route('compliance.fiu', $days))->assertOk();
        $this->assertStringContainsString('SECTION,EFT', $this->get(route('compliance.fiu_export', $days))->assertOk()->getContent());
    }

    public function test_without_a_dollar_rate_the_limits_are_lower_than_the_law_and_the_page_says_so(): void
    {
        $this->assertSame(['rate' => null, 'cash' => 10000000.0, 'transfer' => 1000000.0], app(FiuReports::class)->limits());
        $this->get(route('compliance.ctr'))->assertOk()->assertSee('no rate of the dollar is written');
    }

    public function test_cash_in_pieces_is_seen_and_stays_away_once_somebody_looked(): void
    {
        $this->dollar();
        foreach (['2026-06-26', '2026-06-28', '2026-06-30'] as $day) {
            $this->move(9000000, 'Cash', $day.' 10:00');
        }
        $sign = app(FiuReports::class)->signs()->sole();
        $this->assertSame([$this->client->id, 27000000.0], [$sign['client']->id, $sign['amount']]);
        $this->get(route('compliance.ctr'))->assertSee('Cash in pieces');
        $this->get(route('compliance.str', ['sign' => $sign['key']]))->assertOk()->assertViewHas('start', fn (array $start): bool => $start['amount'] === 27000000.0);

        $this->post(route('compliance.ctr_fine'), ['key' => $sign['key'], 'why' => 'Sold a plot'])->assertSessionHasNoErrors();
        $this->assertTrue(app(FiuReports::class)->signs()->isEmpty());
    }

    public function test_a_suspicion_has_a_day_to_be_filed_and_locks(): void
    {
        $this->post(route('compliance.str_store'), ['client_id' => $this->client->id, 'transaction_date' => '2026-06-30', 'suspected_at' => '2026-06-30T10:00', 'amount' => 5000000, 'channel' => 'Cash', 'reason' => 'Unexplained large cash payment'])->assertSessionHasNoErrors();
        $one = StrLog::sole();
        $this->assertSame(['STR-2026-00001', '2026-07-01 10:00', false], [$one->reference_no, $one->fileBy()->format('Y-m-d H:i'), $one->isLate()]);
        $this->travel(2)->hours();
        $this->assertTrue($one->isLate());
        $this->get(route('compliance.str'))->assertOk()->assertSee('File by');

        $this->post(route('compliance.str_status', $one), ['status' => 'Filed', 'filed_reference' => 'F-1'])->assertSessionHasNoErrors();
        $this->assertSame(['Filed', 'F-1', false], [$one->refresh()->status, $one->filed_reference, $one->isLate()]);
        $this->post(route('compliance.str_status', $one), ['status' => 'Logged']);
        $this->assertSame('Filed', $one->fresh()->status);
    }

    /** @return array<string, array{string, string}> */
    public static function times(): array
    {
        return ['loan' => ['Loan', '2026-07-15 23:59'], 'savings' => ['Savings', '2026-07-01 17:00'], 'mobile money' => ['Mobile money', '2026-07-01 15:00'], 'bank transfer' => ['Bank transfer', '2026-07-02 09:00']];
    }

    #[DataProvider('times')]
    public function test_each_kind_of_complaint_has_its_own_time(string $about, string $by): void
    {
        $this->assertSame($by, $this->complain(['category' => $about])->answerBy()->format('Y-m-d H:i'));
    }

    public function test_the_complainant_gets_a_number_at_once(): void
    {
        $this->assertSame(['CMP-2026-00001', 'CMP-2026-00002'], [$this->complain()->number, $this->complain()->number]);
        $this->assertStringContainsString('CMP-2026-00001', NotificationLog::oldest('id')->first()->content);
    }

    public function test_whoever_it_is_about_cannot_look_into_it_or_answer_it(): void
    {
        $other = $this->createStaff($this->institution, 'Accountant');
        $one = $this->complain(['about_user_id' => $this->director->id]);
        $this->post(route('compliance.complaint_assign', $one), ['assigned_to' => $this->director->id]);
        $this->assertNull($one->fresh()->assigned_to);
        $this->post(route('compliance.complaint_resolve', $one), ['response' => 'No', 'outcome' => 'Explained']);
        $this->assertTrue($one->fresh()->isOpen());

        $this->post(route('compliance.complaint_assign', $one), ['assigned_to' => $other->id])->assertSessionHasNoErrors();
        $this->assertSame([$other->id, 'In_Progress', 1], [$one->fresh()->assigned_to, $one->fresh()->status, $other->notifications()->where('data->title', 'A complaint to look into')->count()]);
        $this->actingAs($other)->post(route('compliance.complaint_resolve', $one), ['response' => 'It was returned.', 'outcome' => 'Put right', 'given_back' => 5000])->assertSessionHasNoErrors();
        $this->assertFalse($one->fresh()->isOpen());
        foreach (['sw', 'en'] as $lang) {
            $this->get(route('compliance.complaint_letter', [$one, 'lang' => $lang]))->assertOk()->assertHeader('content-type', 'application/pdf');
        }
    }

    public function test_more_time_is_half_again_once_and_only_before_the_end(): void
    {
        $one = $this->complain();
        $this->post(route('compliance.complaint_extend', $one), ['extension_reason' => 'Tunasubiri benki'])->assertSessionHasNoErrors();
        $this->assertSame('2026-07-22', $one->fresh()->answerBy()->toDateString());
        $this->post(route('compliance.complaint_extend', $one), ['extension_reason' => 'Tena']);
        $this->assertSame('Tunasubiri benki', $one->fresh()->extension_reason);

        $late = $this->complain(['category' => 'Savings']);
        $this->travel(9)->hours();
        $this->post(route('compliance.complaint_extend', $late), ['extension_reason' => 'Tumechelewa']);
        $this->assertNull($late->fresh()->extended_at);
    }

    public function test_the_month_goes_to_the_bank_with_how_each_one_ended(): void
    {
        $this->institution->forceFill(['created_at' => '2026-01-01'])->save();
        Tenant::forget();
        $row = ['institution_id' => $this->institution->id, 'complainant_name' => 'Juma', 'description' => 'x', 'category' => 'Loan', 'received_at' => '2026-06-10 10:00', 'amount' => 1000];
        Complaint::create($row + ['status' => 'Resolved', 'outcome' => 'Put right']);
        Complaint::create($row + ['status' => 'Resolved', 'outcome' => 'Withdrawn']);
        Complaint::create($row + ['status' => 'Open']);

        $this->assertSame('Loan,3,3000,1,1,1', explode("\n", $this->get(route('compliance.complaint_report', ['month' => '2026-06', 'view' => 'csv']))->assertOk()->getContent())[1]);
        $this->get(route('compliance.complaint_report'))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->get(route('compliance.complaints'))->assertSee('Complaints of June 2026');
        $this->post(route('compliance.complaint_report.sent'), ['month' => '2026-06', 'sent_on' => '2026-06-30'])->assertSessionHasErrors('sent_on');
        $this->post(route('compliance.complaint_report.sent'), ['month' => '2026-06', 'sent_on' => '2026-07-01'])->assertSessionHasNoErrors();
        $this->get(route('compliance.complaints'))->assertDontSee('Complaints of June 2026');
    }

    public function test_the_bank_waits_ten_days_for_an_answer(): void
    {
        $one = $this->complain();
        $this->post(route('compliance.complaint_bank', $one), ['what' => 'asked', 'day' => '2026-07-01'])->assertSessionHasNoErrors();
        $this->assertSame(['2026-07-11', true], [$one->fresh()->answerBankBy()->toDateString(), $one->fresh()->bankWaits()]);
        $this->assertContains('The Bank waits for an answer', array_column(app(Alerts::class)->waitingFor($this->director), 'title'));
        $this->get(route('compliance.complaints.show', $one))->assertOk()->assertSee('We answered the Bank');
        $this->get(route('compliance.complaint_form', $one))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->post(route('compliance.complaint_bank', $one), ['what' => 'answered', 'day' => '2026-07-01'])->assertSessionHasNoErrors();
        $this->assertFalse($one->fresh()->bankWaits());
    }

    public function test_the_poster_opens_in_both_languages_for_lenders_and_insurers(): void
    {
        foreach ([null, InstitutionType::INSURER] as $tier) {
            $tier && $this->institution->update(['mfi_tier' => $tier]);
            Tenant::forget();
            foreach (['sw', 'en'] as $lang) {
                $this->get(route('compliance.complaint_poster', ['lang' => $lang]))->assertOk()->assertHeader('content-type', 'application/pdf');
            }
        }
    }

    public function test_a_client_complains_from_their_own_page_and_reads_only_their_own(): void
    {
        InstitutionSetting::setValue($this->institution->id, 'portal_on', '1');
        $theirs = $this->complain(['complainant_name' => 'Somebody', 'description' => 'A secret of another']);
        auth()->logout();
        $this->withSession(['client_page' => ['institution' => $this->institution->id, 'client' => $this->client->id, 'at' => now()->timestamp]]);

        $this->post(route('portal.complain.send', $this->institution->code), ['category' => 'Charges', 'description' => 'Nimekatwa mara mbili'])->assertSessionHasNoErrors();
        $one = Complaint::latest('id')->first();
        $this->assertSame([$this->client->id, 'Client page', 'Open'], [$one->client_id, $one->channel, $one->status]);
        $this->get(route('portal.complain', $this->institution->code))->assertOk()->assertSee('Malalamiko')->assertSee($one->number)->assertDontSee($theirs->description);
        $this->assertSame(1, $this->director->notifications()->where('data->body', 'like', $one->number.'%')->count());
    }

    public function test_a_duty_comes_back_after_it_was_done_and_keeps_its_proof(): void
    {
        Storage::fake('local');
        $this->post(route('compliance.duties.usual'))->assertSessionHasNoErrors();
        $this->post(route('compliance.duties.usual'));
        $this->assertSame(count(ComplianceDuty::USUAL), ComplianceDuty::count());
        $duty = ComplianceDuty::first();
        $this->travelTo('2026-09-01');
        $this->assertTrue($duty->isLate());

        $this->post(route('compliance.duties.done', $duty), ['done_on' => '2026-08-20', 'people' => [$this->director->id], 'file' => UploadedFile::fake()->create('list.pdf', 20, 'application/pdf')])->assertSessionHasNoErrors();
        $record = $duty->records()->sole();
        $this->assertSame(['2027-08-20', [$this->director->name]], [$duty->fresh()->next_on->toDateString(), $record->people]);
        $this->get(route('compliance.duties'))->assertOk()->assertSee('20 Aug 2026');
        $file = Document::sole();
        $this->get(route('documents.show', $file))->assertOk();
        $this->delete(route('documents.destroy', $file))->assertForbidden();
        $this->delete(route('compliance.duties.destroy', $duty));
        $this->assertModelExists($duty);
        $this->actingAs($this->createStaff($this->institution, 'Cashier'))->get(route('documents.show', $file))->assertForbidden();
    }

    public function test_another_institution_sees_none_of_it(): void
    {
        $one = $this->complain();
        $this->post(route('compliance.duties.usual'));
        $other = $this->createInstitution('OTH');
        Tenant::clear();
        $this->actingAs($this->createStaff($other, 'Director'));

        $this->get(route('compliance.complaints.show', $one))->assertNotFound();
        $this->post(route('compliance.duties.done', ComplianceDuty::withoutGlobalScopes()->first()->id), ['done_on' => '2026-07-01'])->assertNotFound();
        $this->get(route('compliance.duties'))->assertOk()->assertSee('No duties yet');
    }

    public function test_a_new_product_is_not_flat_but_an_old_one_stays(): void
    {
        $form = ['name' => 'Biashara', 'code' => 'BB', 'interest_method' => 'flat', 'interest_rate' => 3, 'rate_frequency' => 'monthly', 'min_amount' => 1000, 'max_amount' => 1000000, 'min_duration' => 1, 'max_duration' => 12, 'duration_unit' => 'months'];
        $this->post(route('loans.products.store'), $form)->assertSessionHasErrors('interest_method');
        $this->post(route('loans.products.store'), ['interest_method' => 'declining_balance', 'rate_frequency' => 'once'] + $form)->assertSessionHasErrors('interest_method');
        $this->post(route('loans.products.store'), ['interest_method' => 'declining_balance'] + $form)->assertSessionHasNoErrors();
        $product = LoanProduct::where('code', 'BB')->sole();
        $this->put(route('loans.products.update', $product), $form)->assertSessionHasErrors('interest_method');

        $product->update(['interest_method' => 'flat']);
        $this->put(route('loans.products.update', $product), ['interest_rate' => 2] + $form)->assertSessionHasNoErrors();
        $this->assertSame(['flat', 2.0], [$product->fresh()->interest_method, (float) $product->fresh()->interest_rate]);
        $this->get(route('loans.products.create'))->assertOk()->assertDontSee('Flat Rate');
    }
}

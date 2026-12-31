<?php

namespace Tests\Feature;

use App\Models\Charge;
use App\Models\ChargeApplication;
use App\Models\Client;
use App\Models\Coa;
use App\Models\Group;
use App\Models\Guarantor;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\JournalEntry;
use App\Models\Letter;
use App\Models\LetterTemplate;
use App\Models\LoanRepayment;
use App\Models\PaymentFile;
use App\Models\PayrollEmployee;
use App\Models\SkipRequest;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class OfficeWorkTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->actingAs($this->director);
    }

    private function sendPayments(string $lines): TestResponse
    {
        return $this->post(route('loans.payment_files.store'), ['file' => UploadedFile::fake()->createWithContent('march.csv', "loan_no,amount,paid_on,method,reference\n".$lines)]);
    }

    public function test_a_file_records_each_payment_with_its_own_journal(): void
    {
        $first = $this->createDisbursedLoan($this->institution);
        $second = $this->createDisbursedLoan($this->institution, ['product_id' => $first->product_id]);

        $this->sendPayments("{$first->loan_no},\"130,000\",2027-03-09,Bank,A1\n{$second->loan_no},50000,2027-03-10,mobile money,A2\n")->assertSessionHasNoErrors();

        $file = PaymentFile::sole();
        $this->assertSame([2, 180000.0], [$file->payments, $file->total]);
        $this->assertSame([130000.0, 50000.0], $file->repayments()->orderBy('id')->get()->map(fn ($row) => (float) $row->amount)->all());
        $this->assertJournal(['1100' => 130000, '1500' => -100000, '4000' => -30000], 'loan_repayment', $first->repayments()->sole()->id);
        $this->get(route('loans.payment_files.show', $file))->assertOk()->assertSee('A1');
        $this->get(route('loans.payment_files'))->assertOk()->assertSee('march.csv');

        $this->sendPayments("{$first->loan_no},1000,2027-03-10,Bank,a1\n")->assertSessionHas('problems');
        $this->assertSame(2, LoanRepayment::count());
    }

    public function test_one_wrong_line_stops_the_whole_file(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);

        $this->sendPayments("{$loan->loan_no},1000,2027-03-10,Bank,B1\nLN-NONE,1000,2027-03-10,Bank,B2\n{$loan->loan_no},1000,2027-03-11,Cheque,B1\n{$loan->loan_no},900000,2027-03-10,Bank,\n")->assertSessionHas('problems', fn (array $problems) => array_keys($problems) === [3, 4, 5]);

        $this->assertSame([0, 0], [LoanRepayment::count(), PaymentFile::count()]);
    }

    private function bring(string $type, string $text): TestResponse
    {
        return $this->post(route('admin.import.store'), ['type' => $type, 'file' => UploadedFile::fake()->createWithContent("{$type}.csv", $text)]);
    }

    public function test_teams_guarantors_staff_and_accounts_come_from_files(): void
    {
        $client = $this->createClient($this->institution);
        $this->bring('groups', "code,name\nUMOJA,Umoja Women\n")->assertSessionHasNoErrors()->assertSessionMissing('problems');
        $this->bring('group_members', "group_code,client,role\numoja,{$client->client_no},Chair\n")->assertSessionMissing('problems');
        $this->bring('group_members', "group_code,client\nUMOJA,0712345678\nNONE,0799999999\n")->assertSessionHas('problems', fn (array $problems) => count($problems) === 2);
        $this->bring('guarantors', "first_name,last_name,phone,id_number\nPeter,Juma,0712000003,ID-1\n")->assertSessionMissing('problems');
        $this->bring('guarantors', "first_name,last_name,phone,id_number\nPaul,Juma,0712000004,id-1\n")->assertSessionHas('problems');
        $this->bring('staff', "first_name,last_name,phone,joining_date,basic_salary\nNeema,Said,0712000004,2025-01-15,700000\n")->assertSessionMissing('problems');
        $this->bring('accounts', "code,name,type\n5950,Security Services,Expense\n")->assertSessionMissing('problems');

        $this->assertSame('Chair', Group::sole()->members()->sole()->pivot->role);
        $this->assertSame('Peter', Guarantor::sole()->first_name);
        $this->assertSame(['EMP-001', 'Active'], array_values(PayrollEmployee::sole()->only(['emp_no', 'status'])));
        $this->assertSame('Debit', Coa::where('code', '5950')->sole()->normal_balance);
        $this->get(route('admin.import'))->assertOk()->assertSee('Members of teams');
        $this->get(route('admin.import.template', 'journals'))->assertOk();
    }

    public function test_journals_come_in_as_drafts_and_must_balance(): void
    {
        $head = "reference,date,account_code,debit,credit,description\n";
        $this->bring('journals', $head."O1,2026-12-31,1100,5000,,Bank\nO1,2026-12-31,3900,,4000,Opening\n")->assertSessionHas('problems');
        $this->assertSame(0, JournalEntry::count());

        $this->bring('journals', $head."O1,2026-12-31,1100,5000,,Bank\nO1,2026-12-31,3900,,5000,Opening\nO2,2026-12-31,1000,10,,Cash\nO2,2026-12-31,3900,,10,Opening\n")->assertSessionMissing('problems');
        $this->assertSame(['Draft', 'Draft'], JournalEntry::pluck('status')->all());
        $this->assertSame(4, JournalEntry::withCount('lines')->get()->sum('lines_count'));
    }

    public function test_a_letter_is_filled_in_changed_kept_and_sent(): void
    {
        Mail::fake();
        $loan = $this->createDisbursedLoan($this->institution);
        $loan->client->update(['email' => 'bob@test.example']);
        $this->post(route('letters.examples'))->assertSessionHasNoErrors();
        $this->travelTo('2027-03-20 09:00:00');
        $template = LetterTemplate::where('name', 'Late payment')->sole();

        $this->get(route('letters.create', ['template' => $template->id, 'loan' => $loan->id]))->assertOk()->assertSee('10 days late')->assertSee('TZS 130,000');
        $this->post(route('letters.store'), ['template' => $template->id, 'loan' => $loan->id, 'subject' => 'Late', 'body' => 'Dear <b>Bob</b>, pay.'])->assertSessionHasNoErrors();
        $letter = Letter::sole();
        $this->assertSame([$loan->client_id, $loan->id, 'LTR-000001'], [$letter->client_id, $letter->loan_id, $letter->letter_no]);
        $this->assertStringStartsWith('%PDF', $this->get(route('letters.show', $letter))->assertOk()->getContent());
        $this->assertStringContainsString('&lt;b&gt;', view('letters.pdf', ['letter' => $letter])->render());

        $template->update(['body' => 'Other']);
        $this->assertSame('Dear <b>Bob</b>, pay.', $letter->fresh()->body);
        $this->post(route('letters.email', $letter))->assertSessionHasErrors('general');
        auth()->user()->forceFill(['signature_path' => 'signatures/x.png'])->save();
        $this->post(route('letters.sign', $letter), ['seen' => $letter->fresh()->fingerprint()])->assertSessionHasNoErrors();
        $this->post(route('letters.email', $letter))->assertSessionHasNoErrors();
        $this->assertNotNull($letter->fresh()->emailed_at);
        $this->get(route('loans.show', $loan))->assertOk()->assertSee('LTR-000001');
    }

    public function test_a_template_with_an_unknown_word_is_refused(): void
    {
        $send = fn (string $about, string $body) => $this->post(route('letters.templates.store'), ['name' => $about.$body, 'about' => $about, 'subject' => 'S', 'body' => $body]);

        $send('client', 'Dear {name}, {loan_no}')->assertSessionHasErrors('body');
        $send('loan', 'Dear {name}, {loan_no}')->assertSessionHasNoErrors();
        $this->get(route('letters.templates'))->assertOk();
    }

    public function test_a_refusal_keeps_its_reason_for_the_letter(): void
    {
        $loan = $this->createLoan($this->institution);
        $this->post(route('loans.reject', $loan), ['refusal_reason' => 'other'])->assertSessionHasErrors('notes');
        $this->post(route('loans.reject', $loan), ['refusal_reason' => 'income'])->assertSessionHasNoErrors();
        $this->post(route('letters.examples'));

        $this->assertSame(['Rejected', 'income'], array_values($loan->fresh()->only(['status', 'refusal_reason'])));
        $this->get(route('letters.create', ['template' => LetterTemplate::where('name', 'Loan refused')->sole()->id, 'loan' => $loan->id]))->assertSee('The income does not cover the installments');
    }

    public function test_a_client_fee_is_income_when_paid_and_can_be_forgiven(): void
    {
        $client = $this->createClient($this->institution);
        $this->post(route('accounting.charges.store'), ['name' => 'Membership', 'code' => 'MEM', 'charge_type' => 'flat', 'amount' => 10000, 'module' => 'client', 'is_active' => 1])->assertSessionHasNoErrors();
        $charge = Charge::sole();
        $add = fn (array $more = []) => $this->post(route('clients.fees.store', $client), $more + ['charge_id' => $charge->id]);

        $add(['payment_method' => 'Bank'])->assertSessionHasNoErrors();
        $this->assertJournal(['1100' => 10000, '4200' => -10000], 'charge');
        $add()->assertSessionHasNoErrors();
        $fee = ChargeApplication::where('status', 'Due')->sole();
        $this->assertSame(1, JournalEntry::where('reference_type', 'charge')->count());
        $this->post(route('clients.fees.waive', $fee), ['reason' => 'Poor'])->assertSessionHasNoErrors();
        $this->post(route('clients.fees.pay', $fee), ['payment_method' => 'Cash'])->assertSessionHasErrors('general');
        $this->get(route('clients.show', $client))->assertOk()->assertSee('Forgiven: Poor');

        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'));
        $add(['payment_method' => 'Cash'])->assertForbidden();
        $add()->assertSessionHasNoErrors();
    }

    public function test_skipping_an_installment_moves_it_and_the_later_ones(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $due = fn () => $loan->schedules()->orderBy('installment_no')->pluck('due_date')->map->toDateString()->all();
        $this->assertSame(['2027-03-10', '2027-04-10', '2027-05-10'], $due());

        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))->post(route('loans.skips.store', $loan), ['reason' => 'Harvest is late'])->assertSessionHasNoErrors();
        $this->post(route('loans.skips.store', $loan), ['reason' => 'Again'])->assertSessionHasErrors('general');
        $skip = SkipRequest::sole();
        $this->post(route('loans.skips.decide', $skip), ['agreed' => 1, 'interest' => 'free'])->assertForbidden();
        $this->actingAs($this->director)->get(route('loans.show', $loan))->assertOk()->assertSee('Harvest is late');
        $this->post(route('loans.skips.decide', $skip), ['agreed' => 1, 'interest' => 'free'])->assertSessionHasNoErrors();

        $this->assertSame(['2027-04-10', '2027-05-10', '2027-06-10'], $due());
        $this->assertSame(['Agreed', $loan->pauses()->sole()->id], array_values($skip->fresh()->only(['status', 'loan_pause_id'])));
        $this->assertSame(390000.0, (float) $loan->schedules()->sum('balance'));
        $this->post(route('loans.skips.decide', $skip), ['agreed' => 1, 'interest' => 'free'])->assertSessionHasErrors('general');
    }

    public function test_a_late_borrower_cannot_ask_but_one_on_time_can_from_their_own_page(): void
    {
        InstitutionSetting::setValue($this->institution->id, 'portal_on', '1');
        $loan = $this->createDisbursedLoan($this->institution);
        $this->app['auth']->logout();
        Tenant::clear();
        $page = fn () => $this->withSession(['client_page' => ['institution' => $this->institution->id, 'client' => $loan->client_id, 'at' => now()->timestamp]]);

        $page()->post(route('portal.skip', ['TST', $loan->id]), ['reason' => 'Sick'])->assertSessionHasNoErrors();
        $this->assertTrue(SkipRequest::sole()->by_client);
        $page()->get(route('portal.loan', ['TST', $loan->id]))->assertOk()->assertSee('Linasubiri jibu');
        $this->assertSame(1, $this->director->notifications()->count());

        SkipRequest::query()->delete();
        $this->travelTo('2027-03-15 09:00:00');
        $page()->post(route('portal.skip', ['TST', $loan->id]), ['reason' => 'Sick'])->assertSessionHasErrors('reason');
    }

    public function test_a_fee_for_new_terms_is_paid_with_the_first_new_installment(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);

        $this->post(route('loans.restructure.store', $loan), ['type' => 'tenure_extension', 'reason' => 'Slow', 'new_tenor' => 6, 'new_interest_rate' => 10, 'fee' => 5000])->assertSessionHasNoErrors();

        $rows = $loan->schedules()->where('balance', '>', 0)->orderBy('installment_no')->get();
        $this->assertSame([5000.0, 0.0], [(float) $rows[0]->fees, (float) $rows[1]->fees]);
        $this->assertSame((float) $rows[0]->total, (float) $rows[0]->balance);
        $this->assertSame(5000.0, (float) $loan->restructures()->sole()->fee);
    }

    public function test_another_institution_sees_none_of_it(): void
    {
        $loan = $this->createDisbursedLoan($this->institution);
        $this->post(route('letters.examples'));
        $template = LetterTemplate::first();
        $letter = Letter::create(['institution_id' => $this->institution->id, 'letter_no' => 'L1', 'client_id' => $loan->client_id, 'subject' => 'S', 'body' => 'B', 'written_on' => today()]);
        $this->sendPayments("{$loan->loan_no},1000,2027-03-10,Bank,C1\n");
        $file = PaymentFile::sole();

        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));
        $this->get(route('letters.show', $letter))->assertNotFound();
        $this->put(route('letters.templates.update', $template), [])->assertNotFound();
        $this->get(route('loans.payment_files.show', $file))->assertNotFound();
        $this->post(route('loans.skips.store', $loan), ['reason' => 'x'])->assertNotFound();
        $this->sendPayments("{$loan->loan_no},1000,2027-03-10,Bank,C2\n")->assertSessionHas('problems');
        $this->assertSame(0, Client::count());
    }

    public function test_the_page_of_a_client_is_kept_in_tabs(): void
    {
        $institution = $this->createInstitution('TAB');
        $client = $this->createClient($institution);
        $this->createLoan($institution, ['client_id' => $client->id]);

        $page = $this->actingAs($this->createStaff($institution, 'Director'))->get(route('clients.show', $client))->assertOk();
        foreach (['loans', 'savings', 'profile', 'checks', 'papers'] as $tab) {
            $page->assertSee('id="tab-'.$tab.'"', false)->assertSee('id="panel-'.$tab.'"', false);
        }
        $page->assertSeeInOrder(['id="panel-loans"', 'Next Payment', 'id="panel-savings"', 'Fixed Deposits', 'id="panel-profile"', 'Next of kin', 'Groups &amp; Centers', 'id="panel-checks"', 'Credit bureau', 'id="panel-papers"', 'Photos and papers'], false);
    }
}

<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Client;
use App\Models\Collateral;
use App\Models\CollateralType;
use App\Models\Document;
use App\Models\Guarantor;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Models\User;
use App\Services\Alerts;
use App\Services\LoanPapers;
use App\Services\Stamp;
use App\Support\Pictures;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class LoanPapersTest extends TestCase
{
    use CreatesLendingData;
    use RefreshDatabase;

    private Institution $institution;

    private User $director;

    private User $officer;

    private Loan $loan;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->officer = $this->createStaff($this->institution, 'Loan Officer');
        $this->loan = $this->createLoan($this->institution, ['status' => 'Pending', 'approved_amount' => null, 'disbursed_amount' => null, 'disbursement_date' => null, 'approval_date' => null]);
        $this->loan->schedules()->delete();
    }

    private function ask(array $papers): void
    {
        InstitutionSetting::setValue($this->institution->id, LoanPapers::SETTING, json_encode($papers));
    }

    private function approve(array $more = [])
    {
        return $this->actingAs($this->director)->post(route('loans.approve', $this->loan), ['approved_amount' => 300000] + $more);
    }

    private function pay(User $by, array $more = [])
    {
        return $this->actingAs($by)->post(route('loans.disburse', $this->loan), ['disbursement_date' => today()->toDateString(), 'payment_method' => 'Cash', 'disbursed_amount' => 300000] + $more);
    }

    private function add(string $kind, int $id, string $type, ?UploadedFile $file = null): Document
    {
        $this->actingAs($this->officer)->post(route('documents.store', [$kind, $id]), ['type' => $type, 'file' => $file ?? UploadedFile::fake()->image('paper.jpg', 900, 600)])->assertSessionHasNoErrors();

        return Document::latest('id')->firstOrFail();
    }

    public function test_an_institution_that_has_not_chosen_asks_for_the_face_the_card_and_the_signed_agreement(): void
    {
        InstitutionSetting::where('institution_id', $this->institution->id)->delete();

        $this->assertSame(['passport' => 'approve', 'id_front' => 'approve', 'agreement' => 'pay'], LoanPapers::asked($this->institution->id));
    }

    public function test_a_missing_paper_stops_the_approval_until_it_is_there_or_a_director_says_why(): void
    {
        $this->ask(['id_front' => 'approve']);
        $this->approve();
        $this->assertSame('Pending', $this->loan->fresh()->status);

        $this->add('client', $this->loan->client_id, 'ID card, front');
        $this->approve()->assertSessionHasNoErrors();
        $this->assertSame('Approved', $this->loan->fresh()->status);
    }

    public function test_a_director_may_approve_without_a_paper_in_writing(): void
    {
        $this->ask(['id_front' => 'approve']);

        $this->approve(['approval_note' => 'The card is at the bank'])->assertSessionHasNoErrors();

        $this->assertSame('Approved', $this->loan->fresh()->status);
        $this->assertSame('The card is at the bank', $this->loan->fresh()->approval_note);
    }

    public function test_a_refused_or_expired_paper_does_not_count(): void
    {
        $this->ask(['id_front' => 'approve']);
        $document = $this->add('client', $this->loan->client_id, 'ID card, front');
        $this->post(route('documents.check', $document), ['verdict' => 'Refused'])->assertSessionHasErrors('refusal_reason');
        $this->post(route('documents.check', $document), ['verdict' => 'Refused', 'refusal_reason' => 'It cannot be read'])->assertSessionHasNoErrors();
        $this->assertSame(['ID card of the borrower, front (refused)'], app(LoanPapers::class)->missing($this->loan->fresh(), LoanPapers::APPROVE));

        $this->post(route('documents.check', $document), ['verdict' => 'Accepted', 'expires_on' => today()->subDay()->toDateString()])->assertSessionHasErrors('expires_on');
        $this->post(route('documents.check', $document), ['verdict' => 'Accepted', 'expires_on' => today()->addDay()->toDateString()])->assertSessionHasNoErrors();
        $this->assertSame([], app(LoanPapers::class)->missing($this->loan->fresh(), LoanPapers::APPROVE));

        $this->travel(3)->days();
        $this->assertSame(['ID card of the borrower, front (expired)'], app(LoanPapers::class)->missing($this->loan->fresh(), LoanPapers::APPROVE));
    }

    public function test_money_is_not_paid_out_before_the_signed_agreement_is_back(): void
    {
        $this->ask(['agreement' => 'pay']);
        $this->approve()->assertSessionHasNoErrors();
        $cashier = $this->createStaff($this->institution, 'Cashier');

        $this->pay($cashier, ['papers_note' => 'He is in a hurry']);
        $this->assertSame('Approved', $this->loan->fresh()->status);

        $this->add('loan', $this->loan->id, Document::AGREEMENT, UploadedFile::fake()->create('signed.pdf', 90, 'application/pdf'));
        $this->pay($cashier)->assertSessionHasNoErrors();
        $this->assertContains($this->loan->fresh()->status, ['Disbursed', 'Active']);
        $this->assertNull($this->loan->fresh()->papers_note);
    }

    public function test_a_director_may_pay_out_without_the_agreement_and_the_reason_is_kept(): void
    {
        $this->ask(['agreement' => 'pay']);
        $this->approve()->assertSessionHasNoErrors();

        $this->pay($this->director);
        $this->assertSame('Approved', $this->loan->fresh()->status);

        $this->pay($this->director, ['papers_note' => 'The scanner is broken'])->assertSessionHasNoErrors();
        $this->assertSame('The scanner is broken', $this->loan->fresh()->papers_note);
    }

    public function test_a_product_with_papers_of_its_own_does_not_follow_the_institution(): void
    {
        $this->ask(['id_front' => 'approve', 'local_letter' => 'approve']);
        $this->loan->product->update(['papers' => ['tin' => 'approve']]);

        $this->assertSame(['TIN certificate'], app(LoanPapers::class)->missing($this->loan->fresh(), LoanPapers::APPROVE));
    }

    public function test_each_guarantor_and_each_item_needs_its_own_papers(): void
    {
        $this->ask(['guarantor_id' => 'approve', 'collateral_photo' => 'approve']);
        $guarantors = collect(['Asha', 'Juma'])->map(fn (string $name) => Guarantor::create(['first_name' => $name, 'last_name' => 'Mrisho', 'phone' => '0711111111', 'institution_id' => $this->institution->id, 'is_active' => true]));
        $this->loan->update(['guarantor1_id' => $guarantors[0]->id, 'guarantor2_id' => $guarantors[1]->id]);
        $this->add('guarantor', $guarantors[0]->id, 'ID card, front');

        $this->actingAs($this->officer)->post(route('loans.collaterals.store', $this->loan), [
            'collateral_type_id' => CollateralType::firstOrCreate(['code' => 'VEH'], ['name' => 'Vehicle', 'is_active' => true])->id, 'description' => 'Toyota IST', 'value' => 9000000,
            'photos' => [UploadedFile::fake()->image('front.jpg'), UploadedFile::fake()->image('back.jpg')], 'paper' => UploadedFile::fake()->create('card.pdf', 50, 'application/pdf'),
        ])->assertSessionHasNoErrors();

        $this->assertSame(['Photo of the item', 'Photo of the item', 'Collateral document'], Collateral::firstOrFail()->documents->sortBy('id')->pluck('type')->values()->all());
        $this->assertSame(['ID card of the guarantor, Juma Mrisho'], app(LoanPapers::class)->missing($this->loan->fresh(), LoanPapers::APPROVE));
    }

    public function test_a_client_is_registered_with_a_photo_and_both_sides_of_the_card(): void
    {
        $this->actingAs($this->officer)->post(route('clients.store'), [
            'first_name' => 'Neema', 'last_name' => 'Said', 'gender' => 'Female', 'phone' => '0755000111', 'photo' => UploadedFile::fake()->image('face.jpg', 600, 600),
            'papers' => ['id_front' => UploadedFile::fake()->image('front.jpg'), 'id_back' => UploadedFile::fake()->image('back.jpg')],
        ])->assertSessionHasNoErrors();

        $client = Client::where('first_name', 'Neema')->firstOrFail();
        $this->assertNotNull($client->photoUrl());
        $this->assertEqualsCanonicalizing(['ID card, front', 'ID card, back'], $client->documents->pluck('type')->all());
    }

    public function test_a_paper_a_loan_was_decided_with_is_kept_and_one_added_later_by_mistake_can_go(): void
    {
        $this->ask([]);
        $front = $this->add('client', $this->loan->client_id, 'ID card, front');
        $this->approve()->assertSessionHasNoErrors();

        $this->actingAs($this->officer)->delete(route('documents.destroy', $front))->assertForbidden();

        $this->travel(2)->days();
        $wrong = $this->add('client', $this->loan->client_id, 'ID card, back');
        $agreement = $this->add('loan', $this->loan->id, Document::AGREEMENT);
        $this->delete(route('documents.destroy', $wrong))->assertRedirect();
        $this->delete(route('documents.destroy', $agreement))->assertForbidden();
        $this->assertSame([$front->id, $agreement->id], Document::orderBy('id')->pluck('id')->all());
    }

    public function test_opening_an_identity_card_is_written_down_once_an_hour(): void
    {
        $document = $this->add('client', $this->loan->client_id, 'ID card, front');

        $this->get(route('documents.show', $document))->assertOk();
        $this->get(route('documents.show', $document))->assertOk();
        $this->get(route('documents.thumb', $document))->assertOk()->assertHeader('Content-Type', 'image/jpeg');

        $this->assertSame(1, AuditLog::where('action', 'DOCUMENT_OPEN')->count());
    }

    public function test_another_institution_reaches_none_of_it(): void
    {
        $document = $this->add('client', $this->loan->client_id, 'ID card, front');
        $guarantor = Guarantor::create(['first_name' => 'Asha', 'last_name' => 'Ali', 'phone' => '0711111111', 'institution_id' => $this->institution->id, 'is_active' => true]);
        $this->loan->update(['guarantor1_id' => $guarantor->id]);
        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));

        $this->get(route('documents.show', $document))->assertNotFound();
        $this->get(route('documents.thumb', $document))->assertNotFound();
        $this->post(route('documents.check', $document), ['verdict' => 'Accepted'])->assertNotFound();
        $this->post(route('documents.store', ['guarantor', $guarantor->id]), ['type' => 'Other', 'file' => UploadedFile::fake()->image('a.jpg')])->assertNotFound();
        $this->get(route('clients.guarantors.photo', $guarantor))->assertNotFound();
        $this->get(route('loans.guarantor_statement', [$this->loan->id, $guarantor->id]))->assertNotFound();
    }

    public function test_the_agreement_and_the_guarantor_statement_can_be_seen_before_the_payout(): void
    {
        $guarantor = Guarantor::create(['first_name' => 'Asha', 'last_name' => 'Ali', 'phone' => '0711111111', 'institution_id' => $this->institution->id, 'is_active' => true]);
        $stranger = Guarantor::create(['first_name' => 'Not', 'last_name' => 'His', 'phone' => '0711111112', 'institution_id' => $this->institution->id, 'is_active' => true]);
        $this->loan->update(['guarantor1_id' => $guarantor->id]);
        $this->actingAs($this->officer);

        foreach ([route('loans.agreement', $this->loan), route('loans.guarantor_statement', [$this->loan, $guarantor])] as $url) {
            $answer = $this->get($url)->assertOk();
            $this->assertStringStartsWith('inline', (string) $answer->headers->get('Content-Disposition'));
            $this->assertStringStartsWith('attachment', (string) $this->get($url.'?download=1')->headers->get('Content-Disposition'));
        }
        $this->get(route('loans.guarantor_statement', [$this->loan, $stranger]))->assertNotFound();
        $this->assertSame(0, $this->loan->schedules()->count());
    }

    public function test_the_agreement_names_every_side_and_has_only_the_clauses_this_loan_needs(): void
    {
        $read = function (): string {
            $data = [];
            view()->composer('loans.agreement_pdf', function ($view) use (&$data): void {
                $data = $view->getData();
            });
            $this->actingAs($this->officer)->get(route('loans.agreement', $this->loan))->assertOk();

            return view('loans.agreement_pdf', $data)->render();
        };
        $alone = $read();
        $this->assertStringContainsString('BETWEEN', $alone);
        $this->assertStringContainsString($this->loan->client->full_name, $alone);
        $this->assertStringNotContainsString('Guarantor', $alone);

        $guarantor = Guarantor::create(['first_name' => 'Asha', 'last_name' => 'Ali', 'phone' => '0711111111', 'institution_id' => $this->institution->id, 'is_active' => true]);
        $this->loan->update(['guarantor1_id' => $guarantor->id]);
        $this->loan = $this->loan->fresh();
        $guaranteed = $read();
        $this->assertStringContainsString('“the Guarantor”', $guaranteed);
        $this->assertStringContainsString($guarantor->full_name, $guaranteed);
    }

    public function test_the_list_of_agreements_shows_the_ones_not_returned(): void
    {
        $this->ask([]);
        $this->approve()->assertSessionHasNoErrors();
        $this->actingAs($this->officer)->get(route('loans.agreements'))->assertOk()->assertSee($this->loan->loan_no);

        $this->add('loan', $this->loan->id, Document::AGREEMENT);

        $this->get(route('loans.agreements'))->assertOk()->assertDontSee($this->loan->loan_no);
        $this->get(route('loans.agreements', ['show' => 'back']))->assertOk()->assertSee($this->loan->loan_no);
    }

    public function test_the_loan_page_counts_its_papers_and_every_page_with_papers_opens(): void
    {
        $this->ask(['passport' => 'approve', 'id_front' => 'approve', 'agreement' => 'pay']);
        $this->add('client', $this->loan->client_id, 'ID card, front');
        $guarantor = Guarantor::create(['first_name' => 'Asha', 'last_name' => 'Ali', 'phone' => '0711111111', 'institution_id' => $this->institution->id, 'is_active' => true]);
        $this->loan->update(['guarantor1_id' => $guarantor->id]);

        $this->get(route('loans.show', $this->loan))->assertOk()->assertSee('1 of 3 are here');
        $this->actingAs($this->director);
        foreach (['loans.create', 'loans.limits', 'loans.products.create', 'loans.collaterals', 'clients.create', 'clients.guarantors'] as $page) {
            $this->get(route($page))->assertOk();
        }
        $this->get(route('clients.edit', $this->loan->client_id))->assertOk()->assertSee(route('documents.show', Document::firstOrFail()), false);
        $this->get(route('clients.show', $this->loan->client_id))->assertOk()->assertSee('Photos and papers');
    }

    public function test_the_institution_chooses_the_papers_and_the_words_of_the_agreement(): void
    {
        $values = ['cure_days' => 7, 'notice_days' => 21, 'recovery_costs' => 'The borrower pays the court fees.', 'papers' => ['tin' => 'pay', 'id_back' => '']];
        $this->actingAs($this->director)->post(route('loans.limits.update'), $values)->assertSessionHasNoErrors();

        $this->assertSame(['tin' => 'pay'], LoanPapers::asked($this->institution->id));
        $this->post(route('loans.limits.update'), ['papers' => ['made_up' => 'pay']] + $values)->assertSessionHasErrors('papers');
        $this->post(route('loans.limits.update'), ['recovery_costs' => ''] + $values)->assertSessionHasErrors('recovery_costs');
    }

    /** @return array<string, mixed> What the paper at this address is made from. */
    private function paper(string $view, string $url): array
    {
        $given = [];
        View::composer($view, function ($view) use (&$given): void {
            $given = $view->getData();
        });
        $this->get($url)->assertOk();

        return $given;
    }

    public function test_the_uploaded_stamp_and_the_passport_photo_are_on_the_agreement_once_it_is_approved(): void
    {
        $this->ask([]);
        $this->actingAs($this->director)->post(route('letters.letterhead.save'), ['kind' => 'own', 'ink' => '#1F3F8F', 'stamp' => UploadedFile::fake()->image('stamp.jpg', 400, 300)])->assertSessionHasNoErrors();
        $this->loan->client->update(['profile_photo' => Pictures::face(UploadedFile::fake()->image('face.jpg', 600, 750), 'photos/'.$this->institution->id, 'photo')]);
        $url = route('loans.agreement', $this->loan);

        $draft = $this->paper('loans.agreement_pdf', $url);
        $this->assertNull($draft['stamp'], 'A draft carries no stamp.');
        $size = getimagesizefromstring(base64_decode(explode(',', $draft['face'])[1]));
        $this->assertSame([420, 540], [$size[0], $size[1]]);

        $this->approve()->assertSessionHasNoErrors();
        $this->assertSame(Pictures::data(Stamp::letterhead($this->institution->id)['stamp']), $this->paper('loans.agreement_pdf', $url)['stamp']);

        $this->actingAs($this->director)->post(route('letters.letterhead.save'), ['kind' => 'none', 'ink' => '#1F3F8F'])->assertSessionHasNoErrors();
        $this->assertNull($this->paper('loans.agreement_pdf', $url)['stamp']);
    }

    public function test_a_passport_photo_among_the_papers_stands_in_for_the_photo_and_a_refused_one_does_not(): void
    {
        $client = $this->loan->client;
        $this->assertNull(LoanPapers::face($client));
        $photo = Document::attach($client, UploadedFile::fake()->image('me.jpg', 300, 400), 'Passport photo');

        $this->assertNotNull(LoanPapers::face($client->fresh()));
        $photo->update(['verdict' => Document::REFUSED, 'refusal_reason' => 'Blurred']);
        $this->assertNull(LoanPapers::face($client->fresh()));
    }

    public function test_no_loan_goes_on_until_the_company_stamp_is_uploaded(): void
    {
        $this->ask([]);
        InstitutionSetting::setValue($this->institution->id, Stamp::SETTING, json_encode(['stamp' => null]));
        $this->actingAs($this->director);
        $waits = fn (): bool => in_array('Upload the company stamp', array_column(app(Alerts::class)->waitingFor($this->director), 'title'), true);

        $this->approve()->assertSessionHasErrors('general');
        $this->assertSame('Pending', $this->loan->fresh()->status);
        $this->get(route('loans.show', $this->loan))->assertOk()->assertSee('The company stamp is not uploaded');
        $this->assertTrue($waits());
        $this->assertFalse(in_array('Upload the company stamp', array_column(app(Alerts::class)->waitingFor($this->officer), 'title'), true));

        // A stamp made by the system, or none, does not do.
        $this->post(route('letters.letterhead.save'), ['kind' => 'drawn', 'ink' => '#1F3F8F'])->assertSessionHasNoErrors();
        $this->approve()->assertSessionHasErrors('general');

        $this->post(route('letters.letterhead.save'), ['kind' => 'own', 'ink' => '#1F3F8F', 'stamp' => UploadedFile::fake()->image('stamp.png', 300, 300)])->assertSessionHasNoErrors();
        $this->assertFalse($waits());
        $this->approve()->assertSessionHasNoErrors();

        // Taken away again before the payout.
        $this->post(route('letters.letterhead.save'), ['kind' => 'none', 'ink' => '#1F3F8F'])->assertSessionHasNoErrors();
        $this->pay($this->director)->assertSessionHasErrors('general');
        $this->assertSame('Approved', $this->loan->fresh()->status);
    }

    public function test_the_window_of_a_guarantor_opens_again_with_what_was_written(): void
    {
        $guarantor = Guarantor::create(['first_name' => 'Asha', 'last_name' => 'Mrisho', 'phone' => '0711111111', 'id_type' => 'Voter card', 'institution_id' => $this->institution->id, 'is_active' => true]);
        $this->loan->update(['guarantor1_id' => $guarantor->id, 'status' => 'Active']);
        $this->actingAs($this->director)->get(route('clients.guarantors'))->assertOk()->assertSee('1 loan')->assertSee('Voter card');

        $this->from(route('clients.guarantors'))->followingRedirects()->post(route('clients.guarantors.store'), ['_modal' => 'guarantorNew', 'first_name' => 'Juma', 'last_name' => 'Kito', 'phone' => '12'])
            ->assertSee('value="Juma"', false)->assertSee('value="Asha"', false)->assertSee("getElementById('guarantorNew')", false);

        $this->put(route('clients.guarantors.update', $guarantor), ['_modal' => 'guarantorEdit'.$guarantor->id, 'first_name' => 'Asha', 'middle_name' => 'Ali', 'last_name' => 'Mrisho', 'phone' => '0711111111', 'id_type' => 'Voter card'])->assertSessionHasNoErrors();
        $this->assertSame(['Asha Ali Mrisho', 'Voter card', false], [$guarantor->fresh()->full_name, $guarantor->fresh()->id_type, $guarantor->fresh()->is_active]);
    }
}

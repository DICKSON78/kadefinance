<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\District;
use App\Models\Document;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Models\LoanProduct;
use App\Models\Region;
use App\Models\RepaymentSchedule;
use App\Models\User;
use App\Services\ClientProfile;
use App\Services\LoanLadder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** How complete a profile must be for a loan, how much a borrower starts with, and how it grows. */
class LoanLadderTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private Client $client;

    private LoanProduct $product;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->institution = $this->createInstitution();
        // The rules as every institution gets them.
        InstitutionSetting::where('institution_id', $this->institution->id)->whereIn('setting_key', [ClientProfile::SETTING, LoanLadder::SETTING])->delete();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->actingAs($this->director);
        $this->product = $this->createLoanProduct($this->institution);
        $this->client = $this->createClient($this->institution);
    }

    /** Eight of the ten things: the photo and the ID picture are left. */
    private function fillMost(): void
    {
        $region = Region::create(['name' => 'Dodoma', 'code' => 'DOM']);
        $district = District::create(['name' => 'Kongwa', 'code' => 'KON', 'region_id' => $region->id]);
        $this->client->update([
            'date_of_birth' => '1990-01-01', 'id_type' => 'NIDA', 'region_id' => $region->id, 'district_id' => $district->id, 'address' => 'Kibaigwa',
            'occupation' => 'Trader', 'monthly_income' => 900000, 'next_of_kin_name' => 'Asha', 'next_of_kin_phone' => '0755000001',
        ]);
    }

    private function fillAll(): void
    {
        $this->fillMost();
        $this->client->update(['profile_photo' => 'photos/one.jpg']);
        Document::attach($this->client, UploadedFile::fake()->create('id.pdf', 20, 'application/pdf'), 'ID card, front');
    }

    /** A loan of 400,000 that was repaid, each installment so many days after it was due. */
    private function repaid(int $late = 0): Loan
    {
        $loan = $this->createLoan($this->institution, ['client_id' => $this->client->id, 'product_id' => $this->product->id, 'status' => 'Paid', 'approved_amount' => 400000, 'disbursed_amount' => 400000]);
        foreach ([3, 2, 1] as $number => $ago) {
            $due = today()->subMonths($ago);
            RepaymentSchedule::create(['loan_id' => $loan->id, 'installment_no' => $number + 1, 'due_date' => $due->toDateString(), 'principal' => 100000, 'interest' => 0, 'fees' => 0, 'total' => 100000, 'balance' => 0, 'paid_amount' => 100000, 'paid_principal' => 100000, 'status' => 'Paid', 'paid_at' => $due->copy()->addDays($late)]);
        }

        return $loan;
    }

    private function apply(float $amount, array $more = []): TestResponse
    {
        return $this->post(route('loans.store'), $more + ['client_id' => $this->client->id, 'product_id' => $this->product->id, 'applied_amount' => $amount, 'tenor' => 3, 'payout_method' => 'Cash']);
    }

    public function test_a_loan_waits_until_the_profile_is_eighty_percent_complete(): void
    {
        $this->apply(300000)->assertSessionHasErrors(['client_id' => 'The profile of Bob Client is 20% complete. A loan needs 80%. Still missing: Date of birth, ID type and number, Region, district and address, Occupation or sector of work, Monthly income, Next of kin with a phone number, Passport photo, Picture of the ID card.']);
        $this->assertSame(0, Loan::count());

        $this->fillMost();
        $this->apply(300000)->assertSessionHasNoErrors();
        $this->assertSame(1, Loan::count());
    }

    public function test_what_comes_with_the_application_counts(): void
    {
        $this->fillMost();
        $this->client->update(['next_of_kin_phone' => null, 'date_of_birth' => null]);
        $this->apply(300000)->assertSessionHasErrors('client_id');
        $this->apply(300000, ['photo' => UploadedFile::fake()->image('face.jpg', 300, 300), 'client_papers' => ['id_front' => UploadedFile::fake()->create('id.pdf', 20, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->assertSame(80, app(ClientProfile::class)->of($this->client->fresh())['percent']);
    }

    public function test_a_loan_asked_for_earlier_is_not_approved_either(): void
    {
        $loan = $this->createLoan($this->institution, ['client_id' => $this->client->id, 'product_id' => $this->product->id, 'status' => 'Pending']);
        $this->get(route('loans.show', $loan))->assertOk()->assertSee('This loan cannot be approved yet');
        $this->post(route('loans.approve', $loan), ['approved_amount' => 300000, 'approval_note' => 'I know them']);
        $this->assertSame('Pending', $loan->fresh()->status);

        $this->fillMost();
        $this->post(route('loans.approve', $loan), ['approved_amount' => 300000, 'approval_note' => 'I know them']);
        $this->assertSame('Approved', $loan->fresh()->status);
    }

    public function test_the_same_kind_of_loan_is_not_given_twice(): void
    {
        $this->fillAll();
        $this->apply(300000)->assertSessionHasNoErrors();
        $this->apply(300000)->assertSessionHasErrors('client_id');

        $other = $this->createLoanProduct($this->institution, ['name' => 'School', 'code' => 'SCH']);
        $this->apply(300000, ['product_id' => $other->id])->assertSessionHasNoErrors();

        app(LoanLadder::class)->saveForm($this->institution->id, ['ladder_repeat' => 'any']);
        $third = $this->createLoanProduct($this->institution, ['name' => 'Farm', 'code' => 'FRM']);
        $this->apply(300000, ['product_id' => $third->id])->assertSessionHasErrors('client_id');
    }

    public function test_more_than_before_needs_a_complete_profile(): void
    {
        $this->repaid();
        $this->fillMost();
        $this->apply(450000)->assertSessionHasErrors('client_id');
        $this->apply(400000)->assertSessionHasNoErrors();

        Loan::where('status', 'Pending')->delete();
        $this->client->update(['profile_photo' => 'photos/one.jpg']);
        Document::attach($this->client, UploadedFile::fake()->create('id.pdf', 20, 'application/pdf'), 'ID card, front');
        $this->apply(450000)->assertSessionHasNoErrors();
    }

    public function test_a_new_borrower_starts_small_and_climbs_by_criteria(): void
    {
        $ladder = app(LoanLadder::class);
        $step = $ladder->of($this->client->fresh());
        $this->assertSame([true, 500000.0, 620000.0], [$step['new'], $step['steady'], $step['raised']]);

        // Six months as a client is one step.
        $this->travel(7)->months();
        $this->assertSame([620000.0, 750000.0], array_values(array_intersect_key($ladder->of($this->client->fresh()), ['steady' => 1, 'raised' => 1])));
    }

    public function test_paying_on_time_earns_a_step_and_paying_late_does_not(): void
    {
        $ladder = app(LoanLadder::class);
        $loan = $this->repaid();
        $loan->update(['approved_amount' => 800000]);
        $this->assertSame(1000000.0, $ladder->of($this->client->fresh())['raised']);

        $loan->schedules()->get()->each(fn (RepaymentSchedule $row) => $row->update(['paid_at' => $row->due_date->copy()->addDays(20)]));
        $this->assertSame(800000.0, $ladder->of($this->client->fresh())['raised']);
    }

    public function test_only_a_director_with_a_reason_goes_beyond_the_step(): void
    {
        $this->fillAll();
        $this->apply(2000000)->assertSessionHasNoErrors();
        $loan = Loan::latest('id')->first();
        $this->post(route('loans.approve', $loan), ['approved_amount' => 2000000]);
        $this->assertSame('Pending', $loan->fresh()->status);

        $this->post(route('loans.approve', $loan), ['approved_amount' => 2000000, 'approval_note' => 'Known trader with a shop']);
        $this->assertSame('Approved', $loan->fresh()->status);
    }

    public function test_the_director_sets_the_rules_and_the_client_page_shows_them(): void
    {
        $this->get(route('clients.show', $this->client))->assertOk()->assertSee('20%')->assertSee('A loan needs 80%')->assertSee('First loan up to TZS 500,000')->assertSee('Missing in the profile');
        $this->post(route('loans.limits.update'), ['ladder_profile' => 10, 'ladder_repeat' => 'allow', 'ladder_first' => 200000, 'ladder_complete' => 90, 'ladder_growth' => 50, 'ladder_saves' => 0, 'ladder_months' => 0, 'cure_days' => 7, 'notice_days' => 14, 'recovery_costs' => 'As the law allows.'])->assertSessionHasNoErrors();
        $this->assertSame(10, ClientProfile::needed($this->institution->id));
        $this->assertSame(200000.0, app(LoanLadder::class)->of($this->client->fresh())['steady']);
        $this->assertSame(300000.0, app(LoanLadder::class)->of($this->client->fresh())['raised']);
        $this->get(route('loans.limits'))->assertOk()->assertSee('Who may get a loan, and how much');
        $this->getJson(route('loans.borrowers', ['id' => $this->client->id]))->assertOk()->assertJsonPath('0.step.new', true)->assertJsonPath('0.profile.photo.done', false);
    }

    public function test_every_institution_keeps_its_own_amounts_in_settings(): void
    {
        $other = $this->createInstitution('OTH');
        $before = LoanLadder::formValues($other->id);
        $this->get(route('settings.index'))->assertOk()->assertSee('A new borrower starts with (TZS)');
        $this->post(route('settings.save'), ['ladder_first' => 300000, 'ladder_months' => 3])->assertSessionHasNoErrors();

        $own = LoanLadder::formValues($this->institution->id);
        $this->assertSame([300000.0, 3, 80, 25, 'product'], [$own['ladder_first'], $own['ladder_months'], $own['ladder_profile'], $own['ladder_growth'], $own['ladder_repeat']]);
        $this->assertSame($before, LoanLadder::formValues($other->id));
        $this->assertSame(300000.0, app(LoanLadder::class)->of($this->client->fresh())['steady']);

        // Another part of the settings leaves them as they are, and a wrong figure is refused.
        $this->post(route('settings.save'), ['company_phone' => '0222000000'])->assertSessionHasNoErrors();
        $this->assertSame($own, LoanLadder::formValues($this->institution->id));
        $this->post(route('settings.save'), ['ladder_profile' => 150])->assertSessionHasErrors('ladder_profile');
        $this->actingAs($this->createStaff($this->institution, 'Loan Officer'))->post(route('settings.save'), ['ladder_first' => 1])->assertForbidden();
    }
}

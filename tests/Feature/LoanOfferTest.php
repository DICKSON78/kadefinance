<?php

namespace Tests\Feature;

use App\Http\Middleware\ClientPages;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Loan;
use App\Models\LoanOffer;
use App\Services\LoanOffers;
use App\Services\LoanSchedules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class LoanOfferTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private Loan $loan;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-10 09:00:00');
        $this->institution = $this->createInstitution();
        foreach (['portal_on', 'offer_needed'] as $key) {
            InstitutionSetting::setValue($this->institution->id, $key, '1');
        }
        $this->loan = $this->createLoan($this->institution, ['status' => 'Approved', 'processing_fee' => 5000, 'tenor_unit' => 'months']);
        app(LoanSchedules::class)->build($this->loan, 300000);
    }

    private function answer(string $answer, array $more = []): TestResponse
    {
        $offers = app(LoanOffers::class);

        return $this->withSession([ClientPages::SESSION => ['institution' => $this->institution->id, 'client' => $this->loan->client_id, 'at' => now()->timestamp]])
            ->post(route('portal.offer', ['TST', $this->loan->id]), ['answer' => $answer, 'agreed' => '1', 'seen' => $offers->mark($offers->terms($this->loan->fresh())), ...$more]);
    }

    private function payOut(): TestResponse
    {
        return $this->actingAs($this->createStaff($this->institution, 'Director'))->post(route('loans.disburse', $this->loan), ['disbursement_date' => today()->toDateString(), 'payment_method' => 'Cash']);
    }

    public function test_the_loan_is_paid_out_only_after_the_borrower_agreed(): void
    {
        $this->payOut()->assertSessionHasErrors();
        $this->assertSame('Approved', $this->loan->fresh()->status);
        $this->get(route('loans.show', $this->loan))->assertOk()->assertSee('Waiting for the borrower');

        $this->withSession([ClientPages::SESSION => ['institution' => $this->institution->id, 'client' => $this->loan->client_id, 'at' => now()->timestamp]])
            ->get(route('portal.loan', ['TST', $this->loan->id]))->assertOk()->assertSee('TZS 295,000')->assertSee('kwa mwezi')->assertSee('Ninakubali');
        $this->answer('yes')->assertSessionHasNoErrors();
        $offer = LoanOffer::sole();
        $this->assertSame([true, '0712345678', true], [$offer->is_agreed, $offer->phone, $offer->isUntouched()]);
        $this->answer('yes')->assertSessionHasErrors('answer');

        $this->payOut()->assertSessionHasNoErrors();
        $this->assertSame('Disbursed', $this->loan->fresh()->status);
        $this->get(route('loans.show', $this->loan))->assertSee($offer->code);
        $this->get(route('loans.agreement', $this->loan))->assertOk();
    }

    public function test_changed_terms_must_be_agreed_to_again(): void
    {
        $this->answer('yes')->assertSessionHasNoErrors();
        $old = app(LoanOffers::class)->mark(app(LoanOffers::class)->terms($this->loan->fresh()));
        $this->loan->update(['processing_fee' => 9000]);

        $this->payOut()->assertSessionHasErrors();
        $this->answer('yes', ['seen' => $old])->assertSessionHasErrors('answer');
        $this->answer('yes')->assertSessionHasNoErrors();
        $this->payOut()->assertSessionHasNoErrors();
    }

    public function test_an_answer_changed_in_the_database_does_not_count(): void
    {
        $this->answer('no', ['reason' => 'Too dear'])->assertSessionHasNoErrors();
        DB::table('loan_offers')->update(['is_agreed' => true]);

        $this->assertNull(app(LoanOffers::class)->answer($this->loan->fresh()));
        $this->payOut()->assertSessionHasErrors();
    }

    public function test_only_the_borrower_answers_and_must_tick_the_terms(): void
    {
        $this->answer('yes', ['agreed' => null])->assertSessionHasErrors('agreed');
        $other = $this->createLoan($this->institution, ['product_id' => $this->loan->product_id, 'status' => 'Approved']);
        $this->post(route('portal.offer', ['TST', $other->id]), ['answer' => 'yes', 'agreed' => '1', 'seen' => str_repeat('a', 64)])->assertNotFound();
        $this->flushSession();
        $this->post(route('portal.offer', ['TST', $this->loan->id]), ['answer' => 'yes', 'agreed' => '1', 'seen' => str_repeat('a', 64)])->assertRedirect(route('portal.sign_in', 'TST'));

        $this->assertSame(0, LoanOffer::withoutGlobalScopes()->count());
    }

    public function test_without_the_setting_nothing_is_asked(): void
    {
        InstitutionSetting::setValue($this->institution->id, 'offer_needed', '0');

        $this->payOut()->assertSessionHasNoErrors();

        $this->assertSame('Disbursed', $this->loan->fresh()->status);
    }

    public function test_the_pages_wear_the_colour_of_the_institution(): void
    {
        $this->actingAs($this->createStaff($this->institution, 'Director'));
        $this->post(route('settings.save'), ['portal_colour' => 'red;}body{display:none'])->assertSessionHasErrors('portal_colour');
        $this->post(route('settings.save'), ['portal_colour' => '#6B2A8C'])->assertSessionHasNoErrors();
        $this->get(route('settings.index'))->assertOk()->assertSee('Colour of these pages');

        $this->get(route('portal.sign_in', 'TST'))->assertOk()->assertSee('background-color:#6B2A8C', false);
    }
}

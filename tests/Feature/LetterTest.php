<?php

namespace Tests\Feature;

use App\Mail\PlainMessage;
use App\Models\Institution;
use App\Models\InstitutionSetting;
use App\Models\Letter;
use App\Models\LetterTemplate;
use App\Models\User;
use App\Services\Stamp;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class LetterTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private User $officer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->institution = $this->createInstitution('LET');
        // Here it is about letters, which also take a stamp made by the system.
        InstitutionSetting::setValue($this->institution->id, Stamp::SETTING, '{}');
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->officer = $this->createStaff($this->institution, 'Loan Officer');
        $this->actingAs($this->director);
    }

    /** A drawing as the browser sends it. */
    private function drawing(): string
    {
        $image = imagecreatetruecolor(300, 100);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 255, 255, 255, 127));
        imagesetthickness($image, 5);
        imageline($image, 20, 80, 270, 15, imagecolorallocate($image, 20, 40, 90));
        ob_start();
        imagepng($image);

        return 'data:image/png;base64,'.base64_encode((string) ob_get_clean());
    }

    private function putSignature(): void
    {
        $this->actingAs($this->director)->post(route('letters.signature'), ['title' => 'Managing Director', 'drawn' => $this->drawing()])->assertSessionHasNoErrors();
        $this->director->refresh();
    }

    /** @param  array<string, mixed>  $more */
    private function write(User $author, array $more = []): Letter
    {
        $this->actingAs($author)->post(route('letters.store'), $more + ['to_name' => 'Bank Manager', 'to_address' => 'Dodoma', 'to_email' => 'bank@test.example', 'subject' => 'New account', 'html' => '<p>Please <b>open</b> it.</p>'])->assertSessionHasNoErrors();

        return Letter::latest('id')->firstOrFail();
    }

    private function sign(Letter $letter): void
    {
        $this->actingAs($this->director)->post(route('letters.sign', $letter), ['seen' => $letter->fresh()->fingerprint()])->assertSessionHasNoErrors();
    }

    public function test_a_letter_goes_from_its_writer_to_its_signer_and_out(): void
    {
        Mail::fake();
        $this->putSignature();
        $letter = $this->write($this->officer, ['do' => 'ask', 'signer_id' => $this->director->id]);
        $this->assertSame(Letter::WAITING, $letter->status);
        $this->assertSame(1, $this->director->notifications()->where('data', 'like', '%Letter to sign%')->count());
        $this->post(route('letters.sign', $letter), ['seen' => $letter->fingerprint()])->assertForbidden();
        $this->post(route('letters.email', $letter))->assertSessionHasErrors('general');

        $this->sign($letter);
        $letter->refresh();
        $this->assertSame([Letter::SIGNED, $this->director->name, 'Managing Director', $this->director->signature_path], [$letter->status, $letter->signer_name, $letter->signer_title, $letter->signature_path]);
        Storage::disk('local')->assertExists([$letter->signature_path, $letter->stamp_path]);
        $this->assertSame(1, $this->officer->notifications()->count());
        $this->get(route('letters.open', $letter))->assertOk()->assertSee('alt="Stamp"', false)->assertSee('Signature of '.$this->director->name)->assertDontSee('NOT SIGNED');
        $pdf = $this->get(route('letters.show', $letter))->assertOk()->getContent();
        $this->assertStringStartsWith('%PDF', $pdf);
        $this->assertGreaterThanOrEqual(2, substr_count($pdf, '/Subtype /Image'));

        $this->actingAs($this->officer)->post(route('letters.email', $letter))->assertSessionHasNoErrors();
        Mail::assertSent(PlainMessage::class, fn (PlainMessage $mail) => $mail->hasTo('bank@test.example'));
        $this->get(route('letters.index', ['folder' => 'sent']))->assertOk()->assertSee('New account');
    }

    public function test_a_signed_letter_does_not_change_any_more(): void
    {
        $this->putSignature();
        $letter = $this->write($this->director, ['do' => 'sign']);
        $before = $letter->only('body', 'seal', 'status');
        $this->put(route('letters.update', $letter), ['to_name' => 'X', 'subject' => 'X', 'html' => '<p>X</p>'])->assertSessionHasErrors('general');
        $this->delete(route('letters.destroy', $letter))->assertSessionHasErrors('general');
        $this->post(route('letters.sign', $letter), ['seen' => $letter->fingerprint()])->assertSessionHasErrors('general');
        $this->assertSame($before, $letter->fresh()->only('body', 'seal', 'status'));
    }

    public function test_only_the_words_that_were_read_are_signed(): void
    {
        $this->putSignature();
        $letter = $this->write($this->officer, ['do' => 'ask', 'signer_id' => $this->director->id]);
        $seen = $letter->fingerprint();
        $this->put(route('letters.update', $letter), ['do' => 'ask', 'signer_id' => $this->director->id, 'to_name' => 'Bank Manager', 'subject' => 'Something else', 'html' => '<p>Other</p>'])->assertSessionHasNoErrors();
        $this->actingAs($this->director)->post(route('letters.sign', $letter), ['seen' => $seen])->assertSessionHasErrors('general');
        $this->assertSame(Letter::WAITING, $letter->fresh()->status);
    }

    public function test_the_signer_needs_a_signature_and_a_filled_letter(): void
    {
        $letter = $this->write($this->director);
        $this->post(route('letters.sign', $letter), ['seen' => $letter->fingerprint()])->assertSessionHasErrors('general');
        $this->putSignature();
        $letter->update(['body' => '<p>Dear {name}</p>']);
        $this->post(route('letters.sign', $letter), ['seen' => $letter->fingerprint()])->assertSessionHasErrors('general');
        $this->assertSame(Letter::DRAFT, $letter->fresh()->status);
    }

    public function test_a_letter_is_sent_back_with_the_reason(): void
    {
        $letter = $this->write($this->officer, ['do' => 'ask', 'signer_id' => $this->director->id]);
        $this->actingAs($this->director)->post(route('letters.back', $letter), [])->assertSessionHasErrors('note');
        $this->post(route('letters.back', $letter), ['note' => 'Name the branch'])->assertSessionHasNoErrors();
        $this->assertSame([Letter::DRAFT, 'Name the branch'], [$letter->fresh()->status, $letter->fresh()->note]);
        $this->actingAs($this->officer)->get(route('letters.open', $letter))->assertOk()->assertSee('Name the branch')->assertSee('NOT SIGNED');
    }

    public function test_a_template_signs_by_itself_only_what_its_signer_agreed_to(): void
    {
        $this->putSignature();
        $client = $this->createDisbursedLoan($this->institution)->client;
        $values = ['name' => 'Introduction', 'about' => 'client', 'subject' => 'About {name}', 'html' => '<p>{name} is <b>our</b> client.</p>', 'signer_id' => $this->director->id, 'signs_itself' => 1, 'is_active' => 1];
        $this->post(route('letters.templates.store'), $values)->assertSessionHasNoErrors();
        $template = LetterTemplate::sole();
        $this->assertTrue($template->signs_itself);
        $words = ['template' => $template->id, 'client' => $client->id, 'subject' => 'About '.$client->full_name, 'do' => 'ask', 'signer_id' => $this->director->id];

        $this->assertSame(Letter::SIGNED, $this->write($this->officer, $words + ['html' => "<p>{$client->full_name} is <b>our</b> client.</p>"])->status);
        $this->assertSame(Letter::WAITING, $this->write($this->officer, $words + ['html' => "<p>{$client->full_name} is our best client.</p>"])->status);

        $other = $this->createStaff($this->institution, 'Director');
        $this->actingAs($other)->put(route('letters.templates.update', $template), ['html' => '<p>We owe {name} money.</p>'] + $values)->assertSessionHasNoErrors();
        $this->assertFalse($template->fresh()->signs_itself);
    }

    public function test_anybody_can_check_a_letter_by_its_code(): void
    {
        $this->putSignature();
        $letter = $this->write($this->director, ['do' => 'sign']);
        auth()->logout();
        Tenant::clear();
        $check = fn (string $code) => $this->get(route('letters.check', ['code' => $code]))->assertOk();
        $check(implode('-', str_split($letter->check_code, 4)))->assertSee('This letter is true')->assertSee('Bank Manager')->assertDontSee('Please');
        $check('AAAABBBBCCCC')->assertSee('We do not know this letter');

        Letter::withoutGlobalScopes()->whereKey($letter->id)->update(['status' => Letter::CANCELLED]);
        $check($letter->check_code)->assertSee('was cancelled');
        Letter::withoutGlobalScopes()->whereKey($letter->id)->update(['status' => Letter::SIGNED, 'body' => 'Pay me']);
        $check($letter->check_code)->assertSee('We do not know this letter');
    }

    public function test_letters_to_others_are_seen_by_those_who_work_on_them(): void
    {
        $letter = $this->write($this->director);
        $this->actingAs($this->officer)->get(route('letters.open', $letter))->assertNotFound();
        $this->get(route('letters.show', $letter))->assertNotFound();
        $this->get(route('letters.index'))->assertOk()->assertDontSee('New account');
        $this->put(route('letters.update', $letter), [])->assertNotFound();

        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'));
        $this->get(route('letters.open', $letter))->assertNotFound();
        $this->post(route('letters.sign', $letter), ['seen' => 'x'])->assertNotFound();
        $this->getJson(route('letters.people', ['q' => 'a']))->assertExactJson([]);
    }

    public function test_nothing_in_a_letter_can_run(): void
    {
        $letter = $this->write($this->director, ['html' => '<p onclick="x()">Hello</p><script>alert(1)</script>']);
        $this->assertSame('<p>Hello</p>', $letter->body);
    }

    public function test_the_letterhead_and_the_stamp_are_chosen(): void
    {
        $this->get(route('letters.letterhead'))->assertOk()->assertSee('alt="Stamp"', false);
        $this->post(route('letters.letterhead.save'), ['kind' => 'own', 'ink' => '#1F3F8F'])->assertSessionHasErrors('stamp');
        $this->post(route('letters.letterhead.save'), ['kind' => 'none', 'ink' => '#6B2A8C', 'motto' => 'We grow together', 'logo' => UploadedFile::fake()->image('logo.png', 200, 100)])->assertSessionHasNoErrors();
        $this->assertNotNull(InstitutionSetting::getValue($this->institution->id, Stamp::SETTING));
        $this->get(route('letters.letterhead'))->assertOk()->assertSee('We grow together')->assertDontSee('alt="Stamp"', false);
        $this->actingAs($this->officer)->get(route('letters.letterhead'))->assertForbidden();
        $this->post(route('letters.signature'), ['drawn' => $this->drawing()])->assertForbidden();
    }

    public function test_all_pages_of_letters_open(): void
    {
        $this->post(route('letters.examples'));
        $loan = $this->createDisbursedLoan($this->institution);
        foreach ([route('letters.index', ['q' => 'x', 'since' => '2026-01-01']), route('letters.templates'), route('letters.templates.create'), route('letters.templates.edit', LetterTemplate::first()), route('letters.create'), route('letters.create', ['client' => $loan->client_id]), route('letters.create', ['template' => LetterTemplate::where('about', 'anyone')->value('id')]), route('clients.show', $loan->client_id)] as $address) {
            $this->get($address)->assertOk();
        }
        $this->getJson(route('letters.people', ['q' => $loan->loan_no]))->assertJsonPath('0.loans.0.no', $loan->loan_no);
    }
}

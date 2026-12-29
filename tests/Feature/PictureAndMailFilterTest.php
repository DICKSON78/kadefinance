<?php

namespace Tests\Feature;

use App\Models\Institution;
use App\Models\NotificationLog;
use App\Support\Pictures;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class PictureAndMailFilterTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    protected function setUp(): void
    {
        parent::setUp();
        $this->institution = $this->createInstitution('PIC');
        $this->actingAs($this->createStaff($this->institution, 'Director'));
    }

    public function test_the_photo_of_a_client_is_kept_square_and_only_for_its_institution(): void
    {
        $client = $this->createClient($this->institution);
        $path = Pictures::face(UploadedFile::fake()->image('bob.jpg', 900, 1200), 'photos/'.$this->institution->id, 'photo');
        $client->update(['profile_photo' => $path]);
        $this->assertSame([480, 480], array_slice((array) getimagesizefromstring((string) Storage::disk('local')->get($path)), 0, 2));
        $this->get(route('clients.photo', $client))->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get(route('clients.show', $client))->assertOk()->assertSee($client->photoUrl());

        Tenant::clear();
        $this->actingAs($this->createStaff($this->createInstitution('OTH'), 'Director'))->get(route('clients.photo', $client))->assertNotFound();
    }

    public function test_the_loan_form_takes_a_photo(): void
    {
        $this->get(route('loans.create'))->assertOk()->assertSee('name="photo"', false)->assertSee('multipart/form-data', false);
        $this->get(route('clients.create'))->assertOk()->assertSee('name="photo"', false);
    }

    public function test_a_file_that_is_no_picture_is_refused(): void
    {
        $this->expectException(ValidationException::class);
        Pictures::ink('data:image/png;base64,'.base64_encode('<?php echo 1;'), 'x', 'drawn');
    }

    public function test_an_empty_drawing_is_no_signature(): void
    {
        $image = imagecreatetruecolor(200, 100);
        imagefill($image, 0, 0, imagecolorallocate($image, 255, 255, 255));
        $white = 'data:image/png;base64,'.base64_encode(Pictures::bytes(fn () => imagepng($image)));

        $this->expectException(ValidationException::class);
        Pictures::ink($white, 'x', 'drawn');
    }

    /** @return array<string, array{array<string, string>, list<string>}> */
    public static function filters(): array
    {
        return [
            'to' => [['to' => 'ann'], ['Rent']], 'subject' => [['subject' => 'loan'], ['Loan paid']], 'words' => [['words' => 'thanks'], ['Loan paid']],
            'without' => [['without' => 'thanks'], ['Rent']], 'since' => [['since' => '2027-03-05'], ['Rent']], 'until' => [['until' => '2027-03-05'], ['Loan paid']],
            'two at once' => [['to' => 'ann', 'subject' => 'loan'], []],
        ];
    }

    /**
     * @param  array<string, string>  $filter
     * @param  list<string>  $subjects
     */
    #[DataProvider('filters')]
    public function test_mail_is_found_by_its_parts(array $filter, array $subjects): void
    {
        foreach ([['bob@test.example', 'Loan paid', 'Many thanks', '2027-03-01'], ['ann@test.example', 'Rent', 'Please pay', '2027-03-08']] as [$to, $subject, $content, $day]) {
            NotificationLog::create(['institution_id' => $this->institution->id, 'channel' => 'email', 'recipient' => $to, 'subject' => $subject, 'content' => $content, 'status' => 'Sent', 'sent_at' => $day.' 09:00:00']);
        }
        $page = $this->get(route('campaigns.mailings', ['folder' => 'sent'] + $filter))->assertOk();
        $this->assertEqualsCanonicalizing($subjects, $page->viewData('messages')->pluck('subject')->all());
    }

    public function test_a_filter_with_a_day_that_is_none_is_refused(): void
    {
        $this->get(route('campaigns.mailings', ['since' => 'soon']))->assertSessionHasErrors('since');
    }
}

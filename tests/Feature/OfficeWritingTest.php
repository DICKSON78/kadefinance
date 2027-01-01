<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Department;
use App\Models\Institution;
use App\Models\OfficeCabinet;
use App\Models\OfficeFile;
use App\Models\OfficePaper;
use App\Models\OfficePaperStep;
use App\Models\User;
use App\Services\OfficeFiles;
use App\Support\Docx;
use App\Support\SafeHtml;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** Papers written in the office: saving, secrets, departments, and requests that are signed stage by stage. */
class OfficeWritingTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private User $officer;

    private User $head;

    private User $stranger;

    private User $auditor;

    private Department $credit;

    private Department $finance;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->officer = $this->createStaff($this->institution, 'Loan Officer');
        $this->head = $this->createStaff($this->institution, 'Accountant');
        $this->stranger = $this->createStaff($this->institution, 'Cashier');
        $this->auditor = $this->createStaff($this->institution, 'Auditor');
        $this->credit = $this->department('Credit', null, [$this->officer]);
        $this->finance = $this->department('Finance', $this->head, [$this->head]);
        Tenant::runAs($this->institution->id, fn () => app(OfficeFiles::class)->begin($this->institution->id));
    }

    // ---- Writing

    public function test_a_pattern_is_filled_in_and_opens_in_the_editor(): void
    {
        $paper = $this->begin($this->officer, 'ask', ['to_department_id' => $this->finance->id, 'from_department_id' => $this->credit->id]);

        $this->assertSame(OfficePaper::REQUEST, $paper->kind);
        $this->assertSame('REQ-'.now()->format('Y').'-0001', $paper->number);
        $this->assertStringContainsString('Head of Finance', $paper->html);
        $this->assertStringContainsString($this->officer->name, $paper->html);
        $this->get(route('files.written.edit', $paper))->assertOk()->assertSee('writer-setup')->assertSee('Head of Finance');
        $this->signIn($this->stranger)->get(route('files.written.show', $paper))->assertNotFound();
    }

    public function test_the_words_are_saved_cleaned_and_counted(): void
    {
        $paper = $this->begin($this->officer);

        $this->save($paper, '<p onclick="x()">Habari <b>ya leo</b></p><script>alert(1)</script><img src="https://far.example/a.png"><p style="background:url(x);color:#C00000">nyekundu</p>')
            ->assertOk()->assertJson(['version' => 2, 'words' => 4]);

        $html = $paper->refresh()->html;
        $this->assertStringContainsString('<b>ya leo</b>', $html);
        $this->assertStringContainsString('color:#C00000', $html);
        foreach (['onclick', 'script', 'far.example', 'url('] as $bad) {
            $this->assertStringNotContainsString($bad, $html);
        }
    }

    public function test_two_who_write_at_once_do_not_write_over_each_other(): void
    {
        $paper = $this->begin($this->officer);
        $this->save($paper, '<p>First</p>', 1)->assertOk();
        $this->save($paper, '<p>Second</p>', 1)->assertStatus(409)->assertJsonPath('message', fn (string $message) => str_contains($message, $this->officer->name));

        $this->assertStringContainsString('First', $paper->refresh()->html);
    }

    public function test_settings_stay_within_what_can_be_printed(): void
    {
        $paper = $this->begin($this->officer);
        $this->save($paper, '<p>x</p>', null, ['size' => 'Poster', 'font' => 'Evil', 'points' => 900, 'left' => -4, 'watermark' => str_repeat('A', 90), 'orientation' => 'landscape', 'foreign' => 'x'])->assertOk();

        $look = $paper->refresh()->look();
        $this->assertSame(['A4', 'Poppins', 5, 'landscape', 30], [$look['size'], $look['font'], $look['left'], $look['orientation'], strlen($look['watermark'])]);
        $this->assertEquals(36, $look['points']);
        $this->assertArrayNotHasKey('foreign', $look);
    }

    public function test_an_older_state_comes_back(): void
    {
        $paper = $this->begin($this->officer);
        $this->save($paper, '<p>The first words</p>')->assertOk();
        $this->travel(11)->minutes();
        $this->save($paper->refresh(), '<p>Other words</p>')->assertOk();

        $old = $this->getJson(route('files.written.versions', $paper))->assertOk()->json();
        $with = collect($old)->first(fn (array $one): bool => str_contains((string) $this->getJson($one['url'])->json('html'), 'The first words'));
        $this->assertNotNull($with);
        $this->post($with['url'])->assertSessionHasNoErrors();
        $this->assertStringContainsString('The first words', $paper->refresh()->html);
    }

    public function test_pictures_belong_to_their_paper_and_a_passport_is_cut_to_size(): void
    {
        $paper = $this->begin($this->officer);
        $other = $this->begin($this->officer);
        $url = $this->post(route('files.written.pictures', $paper), ['picture' => UploadedFile::fake()->image('me.jpg', 900, 700), 'passport' => 1], ['Accept' => 'application/json'])->assertOk()->json('url');

        $picture = $paper->documents()->sole();
        $this->assertSame(OfficePaper::PASSPORT, $picture->type);
        [$wide, $high] = getimagesizefromstring(Storage::disk('local')->get($picture->path));
        $this->assertEqualsWithDelta(35 / 45, $wide / $high, .01);
        $this->save($paper, '<p><img src="'.$url.'" class="w-passport"></p>')->assertOk();
        $this->assertStringContainsString($url, $paper->refresh()->html);
        // Another paper cannot borrow it.
        $this->save($other, '<p><img src="'.$url.'">x</p>')->assertOk();
        $this->assertStringNotContainsString('<img', $other->refresh()->html);
        $this->get(route('files.written.picture', [$other, $picture]))->assertNotFound();
        $this->signIn($this->stranger)->get($url)->assertNotFound();
    }

    public function test_it_becomes_a_pdf_and_a_word_file_and_word_comes_back(): void
    {
        $paper = $this->begin($this->officer);
        $this->save($paper, '<h1>Kichwa</h1><p>Maneno <b>mazito</b></p><ol><li>Moja<ul><li>Ndani</li></ul></li></ol><table><tr><th colspan="2">Jumla</th></tr><tr><td>1</td><td>2</td></tr></table><div class="page-break"></div><p>Ukurasa wa pili</p>')->assertOk();

        $this->assertStringStartsWith('%PDF', $this->get(route('files.written.pdf', $paper))->assertOk()->getContent());
        $word = $this->get(route('files.written.word', $paper))->assertOk()->getContent();
        $path = tempnam(sys_get_temp_dir(), 'docx');
        file_put_contents($path, $word);
        $read = Docx::read($path, fn () => null)['html'];
        foreach (['<h1', 'Kichwa', '<b>mazito</b>', '<ol', '<ul', 'colspan="2"', 'page-break', 'Ukurasa wa pili'] as $part) {
            $this->assertStringContainsString($part, $read);
        }

        $this->post(route('files.written.open'), ['word' => new UploadedFile($path, 'Mkataba wangu.docx', null, null, true)])->assertSessionHasNoErrors();
        $opened = OfficePaper::withoutGlobalScopes()->latest('id')->first();
        $this->assertSame('Mkataba wangu', $opened->title);
        $this->assertStringContainsString('Ukurasa wa pili', $opened->html);
        @unlink($path);
    }

    public function test_a_file_that_is_not_word_opens_nothing(): void
    {
        $this->signIn($this->officer)->post(route('files.written.open'), ['word' => UploadedFile::fake()->createWithContent('fake.docx', 'not a zip')])->assertSessionHasErrors('word');
        $this->assertSame(0, OfficePaper::withoutGlobalScopes()->count());
    }

    // ---- Requests

    public function test_a_request_goes_through_every_stage_and_shows_where_it_is(): void
    {
        $paper = $this->sent();
        $this->assertSame([$this->officer->id, $this->head->id, $this->director->id], $paper->stages()->pluck('user_id')->all());
        $this->assertSame($this->head->id, $paper->stageNow()->user_id);
        $this->signIn($this->head)->get(route('files.requests'))->assertOk()->assertSee($paper->title);

        // The second cannot sign before the first.
        $this->decide($this->director, $paper, 'approve')->assertSessionHasErrors();
        $this->decide($this->head, $paper, 'approve', 'In the budget')->assertSessionHasNoErrors();
        $this->assertSame($this->director->id, $paper->refresh()->stageNow()->user_id);
        $this->decide($this->director, $paper, 'approve')->assertSessionHasNoErrors();

        $paper->refresh();
        $this->assertSame(OfficePaper::APPROVED, $paper->status);
        $this->assertTrue($paper->isUntouched());
        $this->get(route('files.written.show', $paper))->assertOk()->assertSeeInOrder([$this->officer->name, $this->head->name, 'In the budget', $this->director->name]);
        $this->get(route('letters.check', ['code' => $paper->check_code]))->assertOk()->assertSee('This paper is true')->assertSee($paper->number);

        $this->signIn($this->head)->post(route('files.written.finish', $paper), ['note' => 'Two laptops handed over'])->assertSessionHasNoErrors();
        $this->assertSame(OfficePaper::HANDLED, $paper->refresh()->status);
    }

    public function test_nobody_signs_without_a_signature_of_their_own(): void
    {
        $paper = $this->ready();
        $this->officer->forceFill(['signature_path' => null])->save();
        $this->send($paper, [$this->head->id])->assertSessionHasErrors();
        $this->assertSame(OfficePaper::DRAFT, $paper->refresh()->status);

        $this->ink($this->officer);
        $this->send($paper, [$this->head->id])->assertSessionHasNoErrors();
        $this->head->forceFill(['signature_path' => null])->save();
        $this->decide($this->head, $paper, 'approve')->assertSessionHasErrors();
        $this->assertSame(OfficePaper::WAITING, $paper->refresh()->status);
    }

    public function test_the_author_puts_their_signature_on_the_letter_itself(): void
    {
        $paper = $this->ready();
        $ink = route('files.written.ink', $paper, false);
        $this->save($paper, '<p>Yours faithfully,</p><p><img src="'.$ink.'" alt="Signature" class="w-ink" style="width:30%"></p><p><b>'.$this->officer->name.'</b></p>')->assertOk();
        $this->assertTrue($paper->refresh()->hasInk());
        $this->get($ink)->assertOk();
        // While it is a draft nobody else is given the signature.
        $this->assertNull($paper->inkFor($this->head));
        $this->signIn($this->head)->get($ink)->assertNotFound();

        $this->send($paper, [$this->head->id])->assertSessionHasNoErrors();
        $this->assertTrue($paper->refresh()->unsetRelation('steps')->isUntouched());
        $this->signIn($this->head)->get($ink)->assertOk();
        // It stands once on the page, and not a second time under it.
        $page = (string) $this->get(route('files.written.show', $paper))->assertOk()->getContent();
        $this->assertSame(1, substr_count($page, $ink));
        $this->assertStringNotContainsString('wr-signs', $page);
        $this->get(route('files.written.pdf', $paper))->assertOk();
        $this->get(route('files.written.word', $paper))->assertOk();
    }

    public function test_nobody_else_puts_the_signature_of_the_author_on_it(): void
    {
        $paper = $this->ready();
        $this->credit->people()->attach($this->stranger->id);
        $paper->update(['shared' => 'department_write']);
        $ink = '<p>Words</p><p><img src="'.route('files.written.ink', $paper, false).'" class="w-ink"></p>';

        $this->signIn($this->stranger->fresh())->save($paper->refresh(), $ink)->assertOk();
        $this->assertFalse($paper->refresh()->hasInk());
        // Of another paper it is not taken at all.
        $this->signIn($this->officer)->save($paper, '<p>Words</p><img src="/office-files/written/'.($paper->id + 1).'/ink">')->assertOk();
        $this->assertStringNotContainsString('<img', $paper->refresh()->html);
    }

    public function test_it_is_not_sent_before_what_was_asked_is_attached(): void
    {
        $paper = $this->ready();
        $this->putJson(route('files.written.about', $paper), ['from_department_id' => $this->credit->id, 'to_department_id' => $this->finance->id, 'shared' => 'me', 'needs' => [OfficePaper::PASSPORT]])->assertOk()->assertJson(['missing' => [OfficePaper::PASSPORT]]);
        $this->send($paper, [$this->head->id])->assertSessionHasErrors();

        $this->post(route('files.written.attach', $paper), ['files' => [UploadedFile::fake()->image('me.jpg', 400, 500)], 'type' => OfficePaper::PASSPORT], ['Accept' => 'application/json'])->assertOk()->assertJson(['missing' => []]);
        $this->send($paper->refresh(), [$this->head->id])->assertSessionHasNoErrors();
        $this->assertSame(OfficePaper::WAITING, $paper->refresh()->status);
        $this->assertStringStartsWith('%PDF', $this->get(route('files.written.pdf', $paper))->assertOk()->getContent());
    }

    public function test_the_head_who_is_asked_cannot_be_left_out(): void
    {
        $paper = $this->ready();
        $this->send($paper, [$this->director->id])->assertSessionHasErrors();
        $this->send($paper, [$this->head->id, $this->auditor->id])->assertSessionHasErrors();
        $this->send($paper, [$this->head->id, $this->officer->id])->assertSessionHasErrors();
        $this->assertSame(OfficePaper::DRAFT, $paper->refresh()->status);
    }

    public function test_sent_back_it_is_changed_and_begins_a_new_round(): void
    {
        $paper = $this->sent();
        $this->decide($this->head, $paper, 'back')->assertSessionHasErrors('note');
        $this->decide($this->head, $paper, 'back', 'Write the price')->assertSessionHasNoErrors();
        $this->assertSame(OfficePaper::DRAFT, $paper->refresh()->status);

        $this->signIn($this->officer)->get(route('files.written.edit', $paper))->assertOk()->assertSee('Write the price');
        $this->save($paper, '<p>Two laptops for 2,900,000</p>')->assertOk();
        $this->send($paper->refresh(), [$this->head->id, $this->director->id])->assertSessionHasNoErrors();
        $paper->refresh();
        $this->assertSame(2, $paper->round);
        $this->assertSame(1, $paper->steps()->where('status', OfficePaperStep::SENT_BACK)->count());
        $this->delete(route('files.written.destroy', $paper))->assertSessionHasErrors();
        $this->assertModelExists($paper);
    }

    #[DataProvider('ends')]
    public function test_it_ends_when_refused_or_taken_back(string $how, string $status): void
    {
        $paper = $this->sent();
        $how === 'refuse' ? $this->decide($this->head, $paper, 'refuse', 'No money this year')->assertSessionHasNoErrors() : $this->signIn($this->officer)->post(route('files.written.withdraw', $paper), ['reason' => 'Not needed now'])->assertSessionHasNoErrors();

        $this->assertSame($status, $paper->refresh()->status);
        $this->assertNull($paper->stageNow());
        $this->decide($this->head, $paper, 'approve')->assertSessionHasErrors();
    }

    /** @return array<string, array{string, string}> */
    public static function ends(): array
    {
        return ['refused' => ['refuse', OfficePaper::REFUSED], 'taken back' => ['back', OfficePaper::CANCELLED]];
    }

    public function test_another_person_signs_for_who_is_away(): void
    {
        $paper = $this->sent();
        $pass = fn (User $by, User $to): TestResponse => $this->signIn($by)->post(route('files.written.pass', $paper), ['user_id' => $to->id, 'reason' => 'On leave']);
        $pass($this->officer, $this->stranger)->assertSessionHasErrors();
        $pass($this->director, $this->officer)->assertSessionHasErrors();
        $pass($this->director, $this->stranger)->assertSessionHasNoErrors();

        $this->assertSame($this->stranger->id, $paper->refresh()->stageNow()->user_id);
        $this->get(route('files.written.show', $paper))->assertSee('In place of '.$this->head->name);
    }

    public function test_what_was_sent_does_not_change_and_a_change_in_the_records_shows(): void
    {
        $paper = $this->sent();
        $seen = $paper->fingerprint();
        $this->signIn($this->officer);
        $this->save($paper, '<p>More money</p>')->assertUnprocessable();
        $this->postJson(route('files.written.attach', $paper), ['files' => [UploadedFile::fake()->image('b.jpg')], 'type' => 'Other'])->assertUnprocessable();
        $this->assertSame($seen, $paper->refresh()->fingerprint());

        // The next signature is for what was on the screen, not for what stands there now.
        OfficePaper::withoutGlobalScopes()->whereKey($paper->id)->update(['html' => '<p>Forged</p>']);
        $this->signIn($this->head)->post(route('files.written.decide', $paper), ['do' => 'approve', 'seen' => $seen])->assertSessionHasErrors();
        $this->assertFalse($paper->refresh()->isUntouched());
        $this->get(route('files.written.show', $paper))->assertSee('The words are not those that were signed');
    }

    public function test_a_changed_paper_is_not_called_true(): void
    {
        $paper = $this->approved();
        OfficePaper::withoutGlobalScopes()->whereKey($paper->id)->update(['html' => '<p>Forged</p>']);

        $this->get(route('letters.check', ['code' => $paper->check_code]))->assertOk()->assertDontSee('This paper is true')->assertSee('do not trust the paper');
    }

    // ---- Departments and secrets

    public function test_departments_do_not_see_what_is_not_theirs(): void
    {
        $paper = $this->sent();
        $this->signIn($this->stranger)->get(route('files.written.show', $paper))->assertNotFound();
        $this->get(route('files.requests', ['show' => 'all']))->assertOk()->assertDontSee($paper->title);

        $cabinet = OfficeCabinet::withoutGlobalScopes()->where('institution_id', $this->institution->id)->where('name', 'Contracts')->sole();
        $file = Tenant::runAs($this->institution->id, fn (): OfficeFile => app(OfficeFiles::class)->put($this->institution->id, $this->director, ['office_cabinet_id' => $cabinet->id, 'kind' => 'contract', 'title' => 'Bank agreement', 'department_id' => $this->finance->id], []));
        $this->get(route('files.show', $file))->assertNotFound();
        $this->get(route('files.all'))->assertOk()->assertDontSee('Bank agreement');
        $this->signIn($this->head)->get(route('files.show', $file))->assertOk()->assertSee('Bank agreement');
    }

    public function test_a_code_hides_the_paper_even_from_who_may_open_it(): void
    {
        $paper = $this->approved();
        $this->signIn($this->officer)->post(route('files.locks.set', ['paper', $paper]), ['code' => '1234', 'again' => '1234'])->assertSessionHasErrors('code');
        $this->post(route('files.locks.set', ['paper', $paper]), ['code' => '7392', 'again' => '7392'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('7392', (string) $paper->refresh()->lock_code);

        $this->signIn($this->head)->flushSession();
        $this->actingAs($this->head);
        $this->get(route('files.written.show', $paper))->assertRedirect(route('files.requests'))->assertSessionHas('ask_code.name', $paper->number);
        $this->followingRedirects()->get(route('files.written.show', $paper))->assertOk()->assertSee('closed with a code')->assertSee($paper->number)->assertDontSee($paper->title);
        $this->get(route('files.written.pdf', $paper))->assertStatus(423);
        $this->get(route('files.requests', ['show' => 'department']))->assertOk()->assertDontSee($paper->title);
        $this->get(route('files.requests', ['show' => 'department', 'search' => 'Laptops']))->assertOk()->assertDontSee($paper->number);
        $this->get(route('letters.check', ['code' => $paper->check_code]))->assertSee('This paper is true')->assertDontSee($paper->title);

        $this->post(route('files.locks.open', ['paper', $paper]), ['code' => '1111'])->assertSessionHasErrors('code');
        $this->post(route('files.locks.open', ['paper', $paper]), ['code' => '7392'])->assertSessionHasNoErrors();
        $this->get(route('files.written.show', $paper))->assertOk()->assertSee($paper->title);
        $this->travel(21)->minutes();
        $this->followingRedirects()->get(route('files.written.show', $paper))->assertOk()->assertDontSee($paper->title);
        $this->assertTrue(AuditLog::withoutGlobalScopes()->where('entity_type', 'OfficePaper')->where('summary', 'like', '%code%')->exists());
    }

    public function test_the_code_is_asked_over_the_page_somebody_came_from(): void
    {
        $paper = $this->approved();
        $this->signIn($this->officer)->post(route('files.locks.set', ['paper', $paper]), ['code' => '7392', 'again' => '7392'])->assertSessionHasNoErrors();
        $this->signIn($this->head)->flushSession();
        $this->actingAs($this->head);
        $page = route('files.written.show', $paper);

        $this->from(route('alerts.index'))->get($page)->assertRedirect(route('alerts.index'))->assertSessionHas('ask_code.go', $page);
        // Never back to a page that is closed itself, nor to another site.
        $this->from($page)->get($page)->assertRedirect(route('files.requests'));
        $this->from(route('files.written.edit', $paper))->get($page)->assertRedirect(route('files.requests'));
        $this->from('https://elsewhere.example/alerts')->get($page)->assertRedirect(route('files.requests'));

        $this->postJson(route('files.locks.open', ['paper', $paper]), ['code' => '1111'])->assertUnprocessable()->assertJsonStructure(['message']);
        $this->postJson(route('files.locks.open', ['paper', $paper]), ['code' => '7392'])->assertOk()->assertJson(['open' => true]);
        $this->get($page)->assertOk()->assertSee($paper->title);
    }

    public function test_a_contract_begins_with_sides_clauses_and_places_to_sign(): void
    {
        $paper = $this->begin($this->officer, 'contract');

        foreach (['CONTRACT OF SERVICE', 'BETWEEN', $this->institution->name, 'WHEREAS', 'THE SERVICES', 'SIGNATURES', 'Witness of the Client'] as $words) {
            $this->assertStringContainsString($words, $paper->html);
        }
        $this->assertStringStartsWith('%PDF', $this->get(route('files.written.pdf', $paper))->assertOk()->getContent());
        $this->assertStringContainsString('QUOTATION', $this->begin($this->officer, 'quotation')->html);
    }

    public function test_every_pattern_is_in_the_language_of_the_system(): void
    {
        $this->assertSame(['en'], collect(config('office_papers'))->pluck('lang')->filter()->unique()->values()->all());
        $this->signIn($this->officer)->get(route('files.written'))->assertOk()->assertSee('Minutes of a meeting')->assertDontSee('Barua ya maombi');
    }

    public function test_guessing_the_code_is_stopped(): void
    {
        $paper = $this->approved();
        $this->signIn($this->officer)->post(route('files.locks.set', ['paper', $paper]), ['code' => '7392', 'again' => '7392'])->assertSessionHasNoErrors();
        $this->signIn($this->head)->flushSession();
        $this->actingAs($this->head);
        foreach (range(1, 5) as $ignored) {
            $this->post(route('files.locks.open', ['paper', $paper]), ['code' => '1111'])->assertSessionHasErrors('code');
        }
        // The right one does not help any more.
        $this->post(route('files.locks.open', ['paper', $paper]), ['code' => '7392'])->assertSessionHasErrors('code');
        $this->get(route('files.written.show', $paper))->assertDontSee($paper->title);
    }

    public function test_only_who_looks_after_the_cabinets_makes_departments(): void
    {
        $form = ['name' => 'Marketing', 'head_id' => $this->stranger->id, 'people' => [$this->officer->id]];
        $this->signIn($this->officer)->post(route('files.departments.store'), $form)->assertForbidden();
        $this->signIn($this->director)->post(route('files.departments.store'), $form)->assertSessionHasNoErrors();
        $made = Department::withoutGlobalScopes()->where('name', 'Marketing')->sole();
        $this->assertEqualsCanonicalizing([$this->stranger->id, $this->officer->id], $made->people()->pluck('users.id')->all());

        $this->delete(route('files.departments.destroy', $made))->assertSessionHasNoErrors();
        $this->approved();
        $this->signIn($this->director)->delete(route('files.departments.destroy', $this->finance))->assertSessionHasErrors();
        $this->assertModelExists($this->finance);
        $this->post(route('files.departments.store'), ['name' => 'Else', 'head_id' => $this->createStaff($this->createInstitution('OTHER'), 'Director')->id])->assertSessionHasErrors('head_id');
    }

    public function test_the_auditor_reads_and_signs_nothing(): void
    {
        $paper = $this->sent();
        $this->signIn($this->auditor)->get(route('files.written.show', $paper))->assertOk()->assertSee($paper->title);
        $this->assertNotSame(200, $this->post(route('files.written.store'), ['template' => 'blank'])->status());
        $this->assertSame(1, OfficePaper::withoutGlobalScopes()->count());
    }

    public function test_another_institution_finds_nothing(): void
    {
        $paper = $this->approved();
        $other = $this->createStaff($this->createInstitution('OTHER'), 'Director');
        $this->signIn($other);

        foreach (['show', 'edit', 'pdf', 'word', 'versions'] as $page) {
            $this->get(route('files.written.'.$page, $paper))->assertNotFound();
        }
        $this->get(route('files.written'))->assertOk()->assertDontSee($paper->title);
    }

    public function test_the_signed_pdf_goes_into_a_cabinet_once(): void
    {
        $paper = $this->approved();
        $cabinet = OfficeCabinet::withoutGlobalScopes()->where('institution_id', $this->institution->id)->where('name', 'Letters')->sole();
        $keep = fn (): TestResponse => $this->signIn($this->director)->post(route('files.written.keep', $paper), ['cabinet_id' => $cabinet->id, 'kind' => 'letter_out']);
        $keep()->assertSessionHasNoErrors();

        $file = OfficeFile::withoutGlobalScopes()->sole();
        $this->assertSame($paper->title, $file->title);
        $this->assertStringStartsWith('%PDF', Storage::disk('local')->get($file->documents()->sole()->path));
        $keep()->assertSessionHasErrors();
    }

    public function test_a_copy_has_the_words_and_none_of_the_signatures(): void
    {
        $paper = $this->approved();
        $this->signIn($this->officer)->post(route('files.written.copy', $paper))->assertSessionHasNoErrors();
        $copy = OfficePaper::withoutGlobalScopes()->latest('id')->first();

        $this->assertSame($paper->html, $copy->html);
        $this->assertSame([OfficePaper::DRAFT, 0, null], [$copy->status, $copy->steps()->count(), $copy->check_code]);
    }

    public function test_every_pattern_is_kept_whole_when_it_is_cleaned(): void
    {
        foreach (config('office_papers') as $key => $of) {
            $clean = SafeHtml::paper($of['html'] ?? '', 1);
            $this->assertSame(SafeHtml::text($of['html'] ?? ''), SafeHtml::text($clean), $key);
            $this->assertArrayHasKey('name', $of);
        }
    }

    // ---- Helpers

    /** @param  list<User>  $people */
    private function department(string $name, ?User $head, array $people): Department
    {
        $department = Department::create(['institution_id' => $this->institution->id, 'name' => $name, 'head_id' => $head?->id]);
        $department->people()->sync(array_map(fn (User $one): int => $one->id, $people));

        return $department;
    }

    /** @param  array<string, mixed>  $about */
    private function begin(User $author, string $template = 'blank', array $about = []): OfficePaper
    {
        $this->signIn($author)->post(route('files.written.store'), ['template' => $template] + $about)->assertSessionHasNoErrors();

        return OfficePaper::withoutGlobalScopes()->latest('id')->firstOrFail();
    }

    /** @param  array<string, mixed>  $settings */
    private function save(OfficePaper $paper, string $html, ?int $version = null, array $settings = []): TestResponse
    {
        return $this->putJson(route('files.written.update', $paper), ['version' => $version ?? $paper->version, 'title' => $paper->title, 'html' => $html, 'settings' => $settings]);
    }

    private function ink(User ...$people): void
    {
        foreach ($people as $user) {
            Storage::disk('local')->put("signatures/{$user->id}.png", UploadedFile::fake()->image('ink.png', 200, 80)->getContent());
            $user->forceFill(['signature_path' => "signatures/{$user->id}.png"])->save();
        }
    }

    /** A request with words, and everybody has a signature. */
    private function ready(): OfficePaper
    {
        $this->ink($this->officer, $this->head, $this->director, $this->stranger);
        $paper = $this->begin($this->officer, 'ask', ['title' => 'Laptops for the field', 'from_department_id' => $this->credit->id, 'to_department_id' => $this->finance->id]);
        $this->save($paper, '<p>Two laptops for the officers</p>')->assertOk();

        return $paper->refresh();
    }

    /** @param  list<int>  $people */
    private function send(OfficePaper $paper, array $people): TestResponse
    {
        return $this->signIn($this->officer)->post(route('files.written.send', $paper), ['people' => $people, 'seen' => $paper->fingerprint()]);
    }

    private function sent(): OfficePaper
    {
        $paper = $this->ready();
        $this->send($paper, [$this->head->id, $this->director->id])->assertSessionHasNoErrors();

        return $paper->refresh();
    }

    private function approved(): OfficePaper
    {
        $paper = $this->sent();
        $this->decide($this->head, $paper, 'approve')->assertSessionHasNoErrors();
        $this->decide($this->director, $paper, 'approve')->assertSessionHasNoErrors();

        return $paper->refresh();
    }

    private function decide(User $by, OfficePaper $paper, string $do, ?string $note = null): TestResponse
    {
        return $this->signIn($by)->post(route('files.written.decide', $paper), array_filter(['do' => $do, 'note' => $note, 'seen' => $paper->fingerprint()]));
    }

    private function signIn(User $user): static
    {
        Tenant::clear();

        return $this->actingAs($user);
    }
}

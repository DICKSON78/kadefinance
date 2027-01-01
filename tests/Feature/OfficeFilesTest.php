<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Document;
use App\Models\Institution;
use App\Models\OfficeCabinet;
use App\Models\OfficeFile;
use App\Models\PayrollEmployee;
use App\Models\User;
use App\Services\OfficeFiles;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** The cabinets of the office: who opens which, what is followed, and what cannot disappear. */
class OfficeFilesTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    private User $accountant;

    private User $cashier;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->accountant = $this->createStaff($this->institution, 'Accountant');
        $this->cashier = $this->createStaff($this->institution, 'Cashier');
        Tenant::runAs($this->institution->id, fn () => app(OfficeFiles::class)->begin($this->institution->id));
    }

    public function test_a_file_goes_into_a_folder_with_its_scan_and_gets_the_next_number(): void
    {
        $this->signIn($this->accountant)->post(route('files.store'), $this->form('Contracts', ['folder' => 'Rent', 'files' => [UploadedFile::fake()->create('lease.pdf', 40, 'application/pdf')]]))->assertSessionHasNoErrors();
        $this->post(route('files.store'), $this->form('Contracts', ['title' => 'Cleaning', 'folder' => 'Rent']))->assertSessionHasNoErrors();

        $files = OfficeFile::withoutGlobalScopes()->orderBy('id')->get();
        $year = now()->format('Y');
        $this->assertSame(["OF-{$year}-0001", "OF-{$year}-0002"], $files->pluck('number')->all());
        $this->assertSame($files[0]->office_folder_id, $files[1]->office_folder_id);
        $paper = $files[0]->documents()->sole();
        Storage::disk('local')->assertExists($paper->path);
        $this->get(route('documents.show', $paper))->assertOk();
        $this->get(route('files.show', $files[0]))->assertOk()->assertSee('lease.pdf')->assertSee('Rent');
        $this->get(route('files.all', ['search' => 'lease.pdf']))->assertOk()->assertSee($files[0]->number)->assertDontSee($files[1]->number);
    }

    public function test_a_cabinet_does_not_exist_for_a_role_it_does_not_open_to(): void
    {
        $file = $this->file('Contracts', ['title' => 'Secret supplier'], true);
        $paper = $file->documents()->sole();
        $stranger = $this->createStaff($this->createInstitution('OTHER'), 'Director');

        foreach ([$this->cashier, $stranger] as $user) {
            $this->signIn($user);
            foreach ([route('files.show', $file), route('files.label', $file), route('files.cabinet', $file->office_cabinet_id), route('files.register', ['cabinet' => $file->office_cabinet_id]), route('documents.show', $paper)] as $url) {
                $this->get($url)->assertNotFound();
            }
            $this->put(route('files.update', $file), $this->form('Letters'))->assertNotFound();
            $this->post(route('files.take', $file), ['user_id' => $user->id, 'back_by' => today()->toDateString()])->assertNotFound();
            $this->get(route('files.index'))->assertOk()->assertDontSee('Secret supplier');
            $this->get(route('files.all', ['search' => 'Secret']))->assertOk()->assertDontSee('Secret supplier');
        }
        $this->signIn($this->cashier)->post(route('files.store'), $this->form('Contracts'))->assertSessionHasErrors('cabinet_id');
        $this->signIn($this->accountant)->get(route('files.show', $file))->assertOk();
    }

    public function test_who_answers_for_a_file_opens_it_though_the_cabinet_is_closed_to_them(): void
    {
        $file = $this->file('Contracts', ['owner_id' => $this->cashier->id], true);

        $this->assertSame('A file for you', $this->cashier->notifications()->first()->data['title']);
        $this->signIn($this->cashier)->get(route('files.show', $file))->assertOk();
        $this->get(route('files.all'))->assertOk()->assertSee($file->number);
        $this->get(route('files.cabinet', $file->office_cabinet_id))->assertNotFound();
    }

    public function test_a_secret_file_is_closed_to_the_rest_of_the_cabinet_and_each_opening_is_written_down(): void
    {
        $file = $this->file('Contracts', ['is_secret' => true, 'owner_id' => null], true);

        $this->signIn($this->accountant)->get(route('files.show', $file))->assertNotFound();
        $this->get(route('documents.show', $file->documents()->sole()))->assertNotFound();
        $this->get(route('files.contracts'))->assertOk()->assertDontSee($file->number);

        $this->signIn($this->director)->get(route('files.show', $file))->assertOk();
        $this->get(route('documents.show', $file->documents()->sole()))->assertOk();
        $this->assertSame(1, AuditLog::withoutGlobalScopes()->where('action', 'DOCUMENT_OPEN')->where('user_id', $this->director->id)->where('entity_id', $file->id)->count());
    }

    public function test_a_letter_is_answered_once_by_whoever_it_was_given_to(): void
    {
        $this->signIn($this->director)->post(route('files.store'), $this->form('Letters', ['kind' => 'letter_in', 'came_on' => '']))->assertSessionHasErrors('came_on');
        $letter = $this->file('Letters', ['kind' => 'letter_in', 'came_on' => today()->subDays(5), 'answer_by' => today()->subDay(), 'owner_id' => $this->accountant->id]);
        $this->assertSame('Answer is late', $letter->state()[1]);

        app(OfficeFiles::class)->remindAll();
        $this->assertContains('The answer to a letter is late', $this->accountant->notifications->pluck('data.title'));

        $this->signIn($this->cashier)->post(route('files.answer', $letter), ['answer' => 'Not mine'])->assertForbidden();
        $this->signIn($this->accountant)->post(route('files.answer', $letter), ['answer' => 'By our letter of today', 'files' => [UploadedFile::fake()->create('answer.pdf', 10, 'application/pdf')]])->assertSessionHasNoErrors();
        $this->assertSame('Answered', $letter->refresh()->state()[1]);
        $this->assertSame('Reply', $letter->documents()->sole()->type);
        $this->post(route('files.answer', $letter), ['answer' => 'Again'])->assertSessionHasErrors('general');
    }

    #[DataProvider('daysAhead')]
    public function test_the_last_day_of_a_contract_is_told_in_time(int $days, bool $isTold): void
    {
        $file = $this->file('Contracts', ['ends_on' => today()->addDays($days), 'owner_id' => null]);
        $this->file('Contracts', ['ends_on' => today()->addDays($days), 'closed_at' => now(), 'title' => 'Let go']);

        app(OfficeFiles::class)->remindAll();

        $told = $this->director->notifications->pluck('data.body');
        $this->assertCount($isTold ? 1 : 0, $told);
        $this->assertSame($days <= 60 ? 'Ends soon' : 'In force', $file->state()[1]);
    }

    /** @return array<string, array{int, bool}> */
    public static function daysAhead(): array
    {
        return ['two months' => [60, true], 'between' => [45, false], 'a week' => [7, true], 'today' => [0, true], 'far' => [61, false]];
    }

    public function test_a_contract_is_renewed_with_later_days_and_keeps_its_history(): void
    {
        $file = $this->file('Contracts', ['starts_on' => '2026-01-01', 'ends_on' => '2026-12-31', 'amount' => 1200000]);
        $this->signIn($this->director);

        $this->post(route('files.renew', $file), ['starts_on' => '2026-01-01', 'ends_on' => '2026-06-30'])->assertSessionHasErrors('general');
        $this->post(route('files.renew', $file), ['starts_on' => '2027-01-01', 'ends_on' => '2027-12-31', 'amount' => 1500000])->assertSessionHasNoErrors();

        $this->assertSame('2027-12-31', $file->refresh()->ends_on->toDateString());
        $this->assertEquals(1500000, $file->amount);
        $this->get(route('files.show', $file))->assertSee('Before it was 01 Jan 2026 to 31 Dec 2026, TZS 1,200,000');
    }

    public function test_one_person_at_a_time_has_the_paper_and_it_stays_out_of_the_bin_until_it_is_back(): void
    {
        $file = $this->file('Contracts');
        $this->signIn($this->accountant)->post(route('files.take', $file), ['user_id' => $this->accountant->id, 'back_by' => today()->addDays(2)->toDateString()])->assertSessionHasNoErrors();
        $this->signIn($this->director)->post(route('files.take', $file), ['name' => 'Advocate', 'back_by' => today()->addDay()->toDateString()])->assertSessionHasErrors('general');
        $this->post(route('files.destroy', $file), ['reason' => 'No longer needed'])->assertSessionHasErrors('general');

        $this->travel(3)->days();
        app(OfficeFiles::class)->remindAll();
        $this->assertContains('A paper did not come back', $this->accountant->notifications->pluck('data.title'));
        $this->get(route('files.out'))->assertOk()->assertSee($file->title)->assertSee('late');

        $loan = $file->loans()->sole();
        $this->post(route('files.back', $loan))->assertSessionHasNoErrors();
        $this->post(route('files.back', $loan))->assertSessionHasErrors('general');
        $this->post(route('files.destroy', $file), ['reason' => 'No longer needed'])->assertSessionHasNoErrors();
        $this->assertSoftDeleted($file);
    }

    public function test_the_bin_gives_back_and_deletes_for_good_only_when_the_law_lets_it(): void
    {
        $file = $this->file('Contracts', ['keep_until' => today()->addYear(), 'owner_id' => $this->accountant->id], true);
        $paper = $file->documents()->sole();
        $this->signIn($this->accountant)->post(route('files.destroy', $file), ['reason' => 'Put in twice'])->assertSessionHasNoErrors();
        $this->get(route('files.show', $file))->assertNotFound();
        $this->get(route('documents.show', $paper))->assertNotFound();
        $this->get(route('files.bin'))->assertForbidden();

        $this->signIn($this->director)->get(route('files.bin'))->assertOk()->assertSee('Put in twice');
        $this->delete(route('files.purge', $file->id))->assertSessionHasErrors('general');
        $this->post(route('files.restore', $file->id))->assertSessionHasNoErrors();
        $this->delete(route('documents.destroy', $paper))->assertForbidden();
        $this->get(route('files.show', $file))->assertOk();

        $file->refresh()->update(['keep_until' => today()->subDay()]);
        $this->delete(route('files.purge', $file->id))->assertNotFound();
        $this->post(route('files.destroy', $file), ['reason' => 'Old']);
        $this->delete(route('files.purge', $file->id))->assertSessionHasNoErrors();
        $this->assertNull(OfficeFile::withTrashed()->find($file->id));
        $this->assertNull(Document::find($paper->id));
        Storage::disk('local')->assertMissing($paper->path);
    }

    public function test_only_a_director_makes_cabinets_and_a_full_one_stays(): void
    {
        $new = ['name' => 'Vehicles', 'icon' => 'ph-car', 'open' => 'some', 'roles' => ['cashier']];
        $this->signIn($this->accountant)->post(route('files.cabinets.store'), $new)->assertForbidden();
        $this->signIn($this->director)->post(route('files.cabinets.store'), $new)->assertSessionHasNoErrors();
        $this->post(route('files.cabinets.store'), $new)->assertSessionHasErrors('name');

        $cabinet = OfficeCabinet::where('name', 'Vehicles')->sole();
        $this->signIn($this->cashier)->get(route('files.cabinet', $cabinet))->assertOk();
        $this->signIn($this->accountant)->get(route('files.cabinet', $cabinet))->assertNotFound();

        $file = $this->file('Vehicles');
        $this->signIn($this->director)->delete(route('files.cabinets.destroy', $cabinet))->assertSessionHasErrors('general');
        $file->forceDelete();
        $this->delete(route('files.cabinets.destroy', $cabinet))->assertSessionHasNoErrors();
        $this->assertModelMissing($cabinet);
    }

    public function test_papers_of_other_apps_show_only_to_those_who_may_open_them_there(): void
    {
        $employee = PayrollEmployee::create(['emp_no' => 'EMP-9', 'first_name' => 'Neema', 'last_name' => 'Mushi', 'joining_date' => '2026-01-01', 'contract_ends_on' => today()->addDays(20), 'basic_salary' => 1, 'status' => 'Active', 'institution_id' => $this->institution->id]);
        Document::attach($employee, UploadedFile::fake()->create('neema-contract.pdf', 10, 'application/pdf'), 'Contract');

        $this->signIn($this->accountant)->get(route('files.elsewhere', ['in' => 'staff']))->assertOk()->assertSee('neema-contract.pdf')->assertSee('Neema Mushi');
        $this->get(route('files.contracts', ['show' => 'staff']))->assertOk()->assertSee('1 on file')->assertSee('Ends soon');
        $this->signIn($this->cashier)->get(route('files.elsewhere'))->assertOk()->assertDontSee('neema-contract.pdf');
        $this->get(route('files.elsewhere', ['in' => 'staff']))->assertNotFound();
        $this->get(route('files.contracts', ['show' => 'staff']))->assertNotFound();
    }

    public function test_an_auditor_reads_the_cabinets_and_changes_nothing(): void
    {
        $file = $this->file('Contracts');
        $this->signIn($this->createStaff($this->institution, 'Auditor'))->get(route('files.show', $file))->assertOk()->assertDontSee('id="editFile"', false);
        $this->post(route('files.destroy', $file), ['reason' => 'Hide it'])->assertSessionHasErrors('general');
        $this->assertNotSoftDeleted($file);
    }

    public function test_a_file_that_could_run_in_the_browser_is_refused(): void
    {
        $this->signIn($this->director)->post(route('files.store'), $this->form('Letters', ['files' => [UploadedFile::fake()->createWithContent('page.html', '<html><script>alert(1)</script></html>')]]))->assertSessionHasErrors('files.0');
        $this->assertSame(0, OfficeFile::withoutGlobalScopes()->count());
    }

    public function test_every_page_and_paper_opens_with_files_of_every_kind(): void
    {
        foreach (array_keys(OfficeFile::KINDS) as $kind) {
            $file = $this->file('Letters', ['kind' => $kind, 'title' => "Kind {$kind}", 'came_on' => $kind === 'letter_in' ? today() : null, 'ends_on' => today()->addDays(9), 'starts_on' => today()->subYear(), 'dated_on' => today()], true);
            $this->signIn($this->director)->get(route('files.show', $file))->assertOk();
            $this->get(route('files.all', ['kind' => $kind]))->assertOk()->assertSee($file->number);
        }
        $cabinet = OfficeCabinet::where('name', 'Letters')->sole();
        foreach ([route('files.index'), route('files.cabinet', $cabinet), route('files.cabinet', [$cabinet, 'folder' => 0]), route('files.contracts', ['show' => 'soon']), route('files.contracts', ['show' => 'ended']), route('files.letters'), route('files.letters', ['show' => 'sent']), route('files.letters', ['show' => 'written']), route('files.out', ['show' => 'back'])] as $url) {
            $this->get($url)->assertOk();
        }
        foreach ([route('files.register'), route('files.register', ['kind' => 'letter_in']), route('files.label', $file)] as $url) {
            $this->assertStringStartsWith('%PDF', $this->get($url)->assertOk()->getContent());
        }
    }

    /** @param  array<string, mixed>  $about */
    private function file(string $cabinet, array $about = [], bool $withPaper = false): OfficeFile
    {
        return Tenant::runAs($this->institution->id, fn () => app(OfficeFiles::class)->put($this->institution->id, $this->director, $about + [
            'office_cabinet_id' => OfficeCabinet::where('name', $cabinet)->value('id'), 'kind' => 'contract', 'title' => 'Rent of the office',
        ], $withPaper ? [UploadedFile::fake()->create('scan.pdf', 20, 'application/pdf')] : []));
    }

    /**
     * @param  array<string, mixed>  $more
     * @return array<string, mixed>
     */
    private function form(string $cabinet, array $more = []): array
    {
        return $more + ['cabinet_id' => OfficeCabinet::withoutGlobalScopes()->where('institution_id', $this->institution->id)->where('name', $cabinet)->value('id'), 'kind' => 'contract', 'title' => 'Rent of the office'];
    }

    private function signIn(User $user): static
    {
        Tenant::clear();

        return $this->actingAs($user);
    }
}

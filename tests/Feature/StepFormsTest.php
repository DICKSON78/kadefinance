<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\FormDraft;
use App\Models\Institution;
use App\Models\User;
use App\Support\Tenant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class StepFormsTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private Institution $institution;

    private User $director;

    protected function setUp(): void
    {
        parent::setUp();
        $this->institution = $this->createInstitution();
        $this->director = $this->createStaff($this->institution, 'Director');
        $this->actingAs($this->director);
    }

    /** @param  array<string, mixed>  $values */
    private function keep(array $values = []): FormDraft
    {
        $id = $this->postJson(route('drafts.store'), $values + ['_draft_page' => 'clients/create', '_draft_query' => '', 'first_name' => 'Neema', 'last_name' => ''])->assertOk()->json('id');

        return FormDraft::findOrFail($id);
    }

    #[DataProvider('longPages')]
    public function test_long_pages_open_in_steps(string $route): void
    {
        $this->get(route($route))->assertOk()->assertSee('data-steps', false)->assertSee('data-steps-next', false);
    }

    /** @return array<string, array{string}> */
    public static function longPages(): array
    {
        return array_map(fn (string $route) => [$route], array_combine($all = [
            'settings.index', 'clients.create', 'loans.create', 'loans.products.create', 'savings.products.create', 'savings.fixed_deposits.create',
            'savings.recurring_deposits.create', 'hr.staff.create', 'users.create', 'campaigns.create', 'reports.own.create',
        ], $all));
    }

    public function test_an_unfinished_form_is_kept_and_opens_again_as_it_was(): void
    {
        $draft = $this->keep(['phone' => '0712', '_draft_query' => 'from=board']);

        $this->get(route('clients.create'))->assertOk()->assertSee('Neema')->assertSee(route('drafts.show', $draft->id));
        $this->get(route('drafts.show', $draft->id))->assertRedirect('/clients/create?from=board');
        $this->get(route('clients.create'))->assertOk()->assertSee('value="Neema"', false)->assertSee('name="_draft" value="'.$draft->id.'"', false);
    }

    public function test_saving_a_draft_again_changes_the_same_one(): void
    {
        $draft = $this->keep();
        $this->keep(['_draft' => $draft->id, 'first_name' => 'Zawadi']);

        $this->assertSame('Zawadi', FormDraft::sole()->label());
    }

    public function test_a_draft_goes_away_only_when_the_form_itself_is_saved(): void
    {
        $draft = $this->keep();

        $this->post(route('clients.store'), ['_draft' => $draft->id, 'first_name' => 'Neema'])->assertSessionHasErrors('last_name');
        $this->assertModelExists($draft);

        $this->post(route('clients.store'), ['_draft' => $draft->id, 'first_name' => 'Neema', 'last_name' => 'Juma', 'gender' => 'Female', 'phone' => '+255712000111'])->assertSessionHasNoErrors();
        $this->assertModelMissing($draft);
        $this->assertSame(1, Client::where('first_name', 'Neema')->count());
    }

    public function test_passwords_and_files_are_not_kept_and_the_rest_is_encrypted(): void
    {
        $id = $this->post(route('drafts.store'), ['_draft_page' => 'users/create', 'name' => 'Asha Mushi', 'password' => 'Ndizi-Mbivu-7', 'password_confirmation' => 'Ndizi-Mbivu-7', 'photo' => UploadedFile::fake()->create('a.pdf', 5)])->assertOk()->json('id');

        $this->assertSame(['name' => 'Asha Mushi'], FormDraft::find($id)->data);
        $this->assertStringNotContainsString('Asha', DB::table('form_drafts')->value('data'));
    }

    public function test_nobody_else_can_open_or_delete_a_draft(): void
    {
        $draft = $this->keep();
        $other = $this->createStaff($this->institution, 'Director');

        $this->actingAs($other);
        $this->get(route('clients.create'))->assertDontSee('Neema');
        $this->get(route('drafts.show', $draft->id))->assertNotFound();
        $this->delete(route('drafts.destroy', $draft->id))->assertNotFound();
        $this->post(route('clients.store'), ['_draft' => $draft->id, 'first_name' => 'A', 'last_name' => 'B', 'gender' => 'Male', 'phone' => '+255712000112'])->assertSessionHasNoErrors();
        $this->assertModelExists($draft);

        $this->actingAs($this->director);
        $this->delete(route('drafts.destroy', $draft->id))->assertNoContent();
        $this->assertModelMissing($draft);
    }

    public function test_a_draft_never_leads_out_of_the_system(): void
    {
        foreach (['/evil.example', '//evil.example', 'https://evil.example', '../x'] as $page) {
            $this->postJson(route('drafts.store'), ['_draft_page' => $page, 'name' => 'A'])->assertUnprocessable();
        }
    }

    public function test_one_step_of_settings_is_saved_without_touching_the_others(): void
    {
        $this->post(route('settings.save'), ['sms_sender_id' => 'TUJENGE'])->assertSessionHasNoErrors();
        $this->post(route('settings.save'), ['company_name' => 'Tujenge'])->assertSessionHasNoErrors();

        Tenant::clear();
        $this->get(route('settings.index'))->assertOk()->assertSee('value="TUJENGE"', false)->assertSee('value="Tujenge"', false);
    }
}

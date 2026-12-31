<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Institution;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class OwnProfileTest extends TestCase
{
    use RefreshDatabase;

    private User $asha;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->asha = $this->person('Asha Juma', 'Director', 'asha');
        $this->actingAs($this->asha);
    }

    private function person(string $name, string $type, string $username, ?Institution $of = null): User
    {
        $of ??= Institution::firstOrCreate(['code' => 'OWN'], ['name' => 'Own MFI', 'is_active' => true]);

        return User::create(['name' => $name, 'username' => $username, 'email' => $username.'@own.test', 'password' => 'Ndizi-Mbivu-7', 'account_type' => $type, 'institution_id' => $of->id, 'is_active' => true]);
    }

    public function test_the_banner_of_the_person_signed_in_has_both_buttons(): void
    {
        foreach (['home', 'users.profile'] as $page) {
            $this->get(route($page))->assertOk()->assertSee('aria-label="Change your picture"', false)->assertSee('aria-label="Edit your details"', false);
        }
    }

    public function test_a_picture_is_kept_replaced_and_taken_away(): void
    {
        $this->post(route('users.photo.store'), ['photo' => UploadedFile::fake()->image('me.jpg', 600, 800)])->assertSessionHasNoErrors();
        $first = $this->asha->fresh()->photo;
        Storage::disk('local')->assertExists($first);
        $this->get($this->asha->fresh()->photoUrl())->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->get(route('home'))->assertSee('<img src="'.$this->asha->fresh()->photoUrl().'"', false);

        $image = imagecreatetruecolor(300, 200);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 40, 40));
        ob_start();
        imagepng($image);
        $red = (string) ob_get_clean();
        $this->post(route('users.photo.store'), ['photo' => UploadedFile::fake()->createWithContent('new.png', $red)])->assertSessionHasNoErrors();
        $second = $this->asha->fresh()->photo;
        $this->assertNotSame($first, $second);
        Storage::disk('local')->assertMissing($first);

        $this->delete(route('users.photo.destroy'))->assertSessionHasNoErrors();
        $this->assertNull($this->asha->fresh()->photo);
        Storage::disk('local')->assertMissing($second);
    }

    public function test_only_a_picture_is_taken(): void
    {
        $this->post(route('users.photo.store'), ['photo' => UploadedFile::fake()->create('me.pdf', 20, 'application/pdf')])->assertSessionHasErrors('photo');
        $this->post(route('users.photo.store'))->assertSessionHasErrors('photo');
        $this->assertNull($this->asha->fresh()->photo);
    }

    public function test_a_picture_is_seen_by_colleagues_and_not_by_other_institutions(): void
    {
        $this->post(route('users.photo.store'), ['photo' => UploadedFile::fake()->image('me.jpg')]);
        $url = $this->asha->fresh()->photoUrl();

        $this->actingAs($this->person('Juma', 'Cashier', 'juma'))->get($url)->assertOk();
        $this->actingAs($this->person('Other', 'Director', 'other', Institution::create(['name' => 'Other MFI', 'code' => 'OTH', 'is_active' => true])))->get($url)->assertNotFound();
    }

    public function test_details_are_saved_and_nothing_else_can_be_changed_with_them(): void
    {
        $this->put(route('users.details'), ['name' => 'Asha J. Mrema', 'phone' => '0712000111', 'email' => 'asha@own.test', 'account_type' => 'Super', 'institution_id' => null, 'approval_limit' => 9])->assertSessionHasNoErrors();

        $after = $this->asha->fresh();
        $this->assertSame(['Asha J. Mrema', '0712000111', 'Director', $this->asha->institution_id], [$after->name, $after->phone, $after->account_type, $after->institution_id]);
        $this->assertNull($after->approval_limit);
        $this->assertStringContainsString('from Asha Juma to Asha J. Mrema', AuditLog::withoutGlobalScopes()->latest('id')->first()->summary);
    }

    public function test_the_email_changes_only_with_the_password(): void
    {
        $new = ['name' => 'Asha Juma', 'email' => 'new@own.test'];
        $this->put(route('users.details'), $new)->assertSessionHasErrors('current_password');
        $this->put(route('users.details'), $new + ['current_password' => 'wrong'])->assertSessionHasErrors('current_password');
        $this->assertSame('asha@own.test', $this->asha->fresh()->email);

        $this->put(route('users.details'), $new + ['current_password' => 'Ndizi-Mbivu-7'])->assertSessionHasNoErrors();
        $this->assertSame('new@own.test', $this->asha->fresh()->email);
    }

    public function test_the_email_of_somebody_else_is_refused(): void
    {
        $this->person('Juma', 'Cashier', 'juma');
        $this->put(route('users.details'), ['name' => 'Asha Juma', 'email' => 'juma@own.test', 'current_password' => 'Ndizi-Mbivu-7'])->assertSessionHasErrors('email');
    }

    public function test_an_auditor_may_change_their_own_account(): void
    {
        $this->actingAs($auditor = $this->person('Neema', 'Auditor', 'neema'));
        $this->put(route('users.details'), ['name' => 'Neema Kileo', 'email' => 'neema@own.test'])->assertSessionHasNoErrors();
        $this->assertSame('Neema Kileo', $auditor->fresh()->name);
    }
}

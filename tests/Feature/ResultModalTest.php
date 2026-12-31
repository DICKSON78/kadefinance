<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

/** Problems and good news are told in one window with a moving mark. */
class ResultModalTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    public function test_a_form_that_is_not_right_opens_the_window_with_a_cross(): void
    {
        $this->actingAs($this->createStaff($this->createInstitution(), 'Director'));

        $this->from(route('users.profile'))->followingRedirects()->post(route('users.password'), ['old_password' => 'x', 'new_password' => ''])
            ->assertOk()->assertSee('Please correct this')->assertSee('mark-error')->assertSee('The new password field is required.')->assertDontSee('Please fix the following errors');
    }

    public function test_a_page_without_news_keeps_the_window_shut(): void
    {
        $this->get(route('login'))->assertSee('class="modal-overlay hidden"', false);
        $this->get(route('login.code'))->assertRedirect();
        $this->from(route('login'))->followingRedirects()->post(route('login.post'), ['email' => 'nobody@example.com', 'password' => 'x'])->assertSee('mark-error')->assertSee('Invalid credentials');
    }

    public function test_fields_are_called_by_names_people_know(): void
    {
        $said = validator(['id_type' => 'NIDA'], ['id_no' => ['required_with:id_type']])->errors()->first();

        $this->assertSame('The ID number is needed when the type of ID is given.', $said);
    }
}

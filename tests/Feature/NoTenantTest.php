<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Route as RouteItem;
use Illuminate\Support\Facades\Route;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class NoTenantTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    private function owner(): User
    {
        return User::create(['name' => 'Owner', 'username' => 'owner', 'email' => 'owner@test.example', 'password' => bcrypt('password'), 'account_type' => 'Super', 'is_active' => true]);
    }

    public function test_the_platform_owner_is_told_to_choose_an_institution(): void
    {
        $institution = $this->createInstitution();

        $this->actingAs($this->owner())->get(route('crm.tasks', ['show' => 'done']))->assertRedirect(route('home'));
        $this->get(route('home'))->assertOk()->assertSee('Which institution?')->assertSee($institution->name);
        $this->getJson(route('crm.index'))->assertStatus(409);
        // Once chosen, the page they wanted opens.
        $this->post(route('saas.context.set'), ['institution_id' => $institution->id])->assertRedirect(route('crm.tasks', ['show' => 'done']));
        $this->get(route('crm.index'))->assertOk();
    }

    public function test_every_page_opens_or_explains_itself_without_an_institution(): void
    {
        $this->createInstitution();
        $this->actingAs($this->owner());
        $bad = collect(Route::getRoutes()->getRoutes())
            ->filter(fn (RouteItem $route) => in_array('GET', $route->methods(), true) && $route->getName() && ! str_contains($route->uri(), '{') && in_array('auth', $route->gatherMiddleware(), true))
            ->mapWithKeys(fn (RouteItem $route) => [$route->getName() => $this->get('/'.$route->uri())->getStatusCode()])
            // A letter is written from a template, so without one there is nothing to open.
            ->except('letters.create')->filter(fn (int $status) => $status === 404 || $status >= 500);

        $this->assertSame([], $bad->all());
    }
}

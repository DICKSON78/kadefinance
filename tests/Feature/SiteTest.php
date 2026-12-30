<?php

namespace Tests\Feature;

use App\Models\Plan;
use App\Support\AppRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SiteTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_website_shows_only_plans_that_can_be_bought(): void
    {
        Plan::query()->delete();
        Plan::create(['name' => 'Village', 'monthly_price' => 30000, 'annual_discount_pct' => 10, 'is_active' => true]);
        Plan::create(['name' => 'Old plan', 'monthly_price' => 99000, 'is_active' => false]);

        $this->get(route('landing'))->assertOk()->assertSeeInOrder(['Village', '30,000', 'Start with Village'])->assertSee('27,000')->assertDontSee('Old plan');
    }

    public function test_every_kind_of_institution_points_at_apps_that_exist(): void
    {
        $response = $this->get(route('landing'))->assertOk();

        foreach ($response->viewData('kinds') as $kind) {
            $this->assertSame([], array_diff($kind['apps'], array_keys(AppRegistry::forInstitutions())), $kind['name']);
        }
    }

    public function test_every_photo_on_the_website_names_who_took_it(): void
    {
        $html = $this->get(route('landing'))->assertOk()->getContent();
        preg_match_all('~/images/site/([\w-]+)\.(?:webp|mp4)~', $html, $found);
        $ours = ['desk', 'phone', 'film', 'film-small'];
        $credits = $this->get(route('credits'))->assertOk();

        foreach (array_unique($found[1]) as $name) {
            $this->assertNotEmpty(glob(public_path("images/site/{$name}.*")), $name);
            if (! in_array($name, $ours, true) && ! str_starts_with($name, 'screen-')) {
                $credits->assertSee(config('pictures.'.str_replace(['-small', '-wide'], '', $name).'.source') ?? $this->fail("No credit for {$name}"), false);
            }
        }
    }

    public function test_pages_stay_white_on_a_device_set_to_dark(): void
    {
        foreach (['landing', 'login', 'register', 'terms', 'letters.check'] as $page) {
            $this->get(route($page))->assertOk()->assertSee('<meta name="color-scheme" content="only light">', false);
        }
        foreach (glob(public_path('build/assets/*.css')) ?: [] as $file) {
            $this->assertStringNotContainsString('prefers-color-scheme:dark', (string) file_get_contents($file), $file);
        }
    }
}

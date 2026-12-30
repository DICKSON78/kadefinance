<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesLendingData;
use Tests\TestCase;

class InstalledAppTest extends TestCase
{
    use CreatesLendingData, RefreshDatabase;

    public function test_staff_pages_can_be_installed_and_offer_it(): void
    {
        $this->get(route('login'))->assertOk()->assertSee('rel="manifest"', false)->assertSee('data-install', false);
        $this->actingAs($this->createStaff($this->createInstitution(), 'Director'))->get(route('home'))->assertOk()->assertSee('rel="manifest"', false)->assertSee('Install the app');
    }

    public function test_the_website_is_not_the_app_and_the_app_starts_at_sign_in(): void
    {
        $worker = (string) file_get_contents(public_path('sw.js'));
        $this->assertSame(1, preg_match('#const WEBSITE = /(.+)/;#', $worker, $website));
        foreach (['landing', 'register', 'terms', 'privacy', 'credits', 'letters.check'] as $page) {
            $this->get(route($page))->assertOk()->assertDontSee('rel="manifest"', false)->assertDontSee('data-install', false);
            $this->assertMatchesRegularExpression("#{$website[1]}#", route($page, absolute: false), $page);
        }
        foreach (['login', 'home', 'dashboard'] as $page) {
            $this->assertDoesNotMatchRegularExpression("#{$website[1]}#", route($page, absolute: false), $page);
        }

        $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);
        $this->assertSame(route('login', absolute: false), $manifest['start_url']);
        // Somebody who is still signed in goes on to the apps.
        $this->actingAs($this->createStaff($this->createInstitution(), 'Director'))->get($manifest['start_url'])->assertRedirect();
    }

    public function test_the_manifest_points_to_files_of_the_size_it_says(): void
    {
        $manifest = json_decode((string) file_get_contents(public_path('manifest.webmanifest')), true, flags: JSON_THROW_ON_ERROR);

        foreach ([...$manifest['icons'], ...$manifest['screenshots']] as $picture) {
            [$width, $height] = getimagesize(public_path($picture['src']));
            $this->assertSame($picture['sizes'], $width.'x'.$height, $picture['src']);
        }
        foreach (array_column($manifest['shortcuts'], 'url') as $url) {
            $this->get($url)->assertRedirect(route('login'));
        }
    }
}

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
}

<?php

namespace Tests\Feature;

use App\Models\Plan;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PlanCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_plans_already_sold_get_the_new_name_and_trial_limit(): void
    {
        $trial = $this->plan('TRIAL', 'Trial Community', 25);
        $enterprise = $this->plan('ENTERPRISE', 'Enterprise Bank', -1);

        $this->runMigration();

        $this->assertSame(50, $trial->refresh()->features['clients_limit']);
        $this->assertSame(3, $trial->features['users_limit']);
        $this->assertSame('Enterprise', $enterprise->refresh()->name);
        $this->assertSame(-1, $enterprise->features['clients_limit']);
    }

    public function test_plans_changed_by_hand_are_left_alone(): void
    {
        $trial = $this->plan('TRIAL', 'Trial Community', 10);
        $enterprise = $this->plan('ENTERPRISE', 'Large lenders', -1);

        $this->runMigration();

        $this->assertSame(10, $trial->refresh()->features['clients_limit']);
        $this->assertSame('Large lenders', $enterprise->refresh()->name);
    }

    private function plan(string $code, string $name, int $clients): Plan
    {
        return Plan::create(['code' => $code, 'name' => $name, 'monthly_price' => 0, 'features' => ['clients_limit' => $clients, 'users_limit' => 3], 'is_active' => true]);
    }

    private function runMigration(): void
    {
        (require database_path('migrations/2027_01_16_100000_rename_enterprise_plan_and_widen_trial.php'))->up();
    }
}

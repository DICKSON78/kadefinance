<?php

namespace Tests\Unit;

use App\Support\Provisioning;
use PHPUnit\Framework\TestCase;

class ProvisioningTest extends TestCase
{
    public function test_schedule_for_tier2_non_deposit_mfi_follows_bot_reg_45(): void
    {
        $schedule = Provisioning::schedule('Tier 2');

        $this->assertSame('Current', $schedule[0]['classification']);
        $this->assertSame(0, $schedule[0]['min']);
        $this->assertSame(5, $schedule[0]['max']);
        $this->assertSame(0.01, $schedule[0]['rate']);

        $this->assertSame('Especially Mentioned', $schedule[1]['classification']);
        $this->assertSame(0.05, $schedule[1]['rate']);

        $this->assertSame('Substandard', $schedule[2]['classification']);
        $this->assertSame(0.25, $schedule[2]['rate']);

        $this->assertSame('Doubtful', $schedule[3]['classification']);
        $this->assertSame(0.50, $schedule[3]['rate']);

        $this->assertSame('Loss', $schedule[4]['classification']);
        $this->assertSame(1.00, $schedule[4]['rate']);
        $this->assertNull($schedule[4]['max']);
    }

    public function test_classify_tier2_crosses_bands(): void
    {
        $this->assertSame(['Current', 0.01], Provisioning::classify(3, 'Tier 2'));
        $this->assertSame(['Especially Mentioned', 0.05], Provisioning::classify(30, 'Tier 2'));
        $this->assertSame(['Substandard', 0.25], Provisioning::classify(45, 'Tier 2'));
        $this->assertSame(['Doubtful', 0.50], Provisioning::classify(75, 'Tier 2'));
        $this->assertSame(['Loss', 1.00], Provisioning::classify(120, 'Tier 2'));
    }

    public function test_saccos_schedule_follows_bot_reg_40(): void
    {
        $schedule = Provisioning::schedule('Tier 3');

        $this->assertSame('Current', $schedule[0]['classification']);
        $this->assertSame('Especially Mentioned', $schedule[1]['classification']);
        $this->assertSame(0.10, $schedule[1]['rate']);
        $this->assertSame('Substandard', $schedule[2]['classification']);
        $this->assertSame(0.30, $schedule[2]['rate']);
        $this->assertSame('Doubtful', $schedule[3]['classification']);
        $this->assertSame(0.50, $schedule[3]['rate']);
        $this->assertSame('Loss', $schedule[4]['classification']);
        $this->assertSame(1.00, $schedule[4]['rate']);
    }

    public function test_unconfigured_tier_falls_back_to_tier2_bands(): void
    {
        $this->assertSame(['Substandard', 0.25], Provisioning::classify(40, null));
        $this->assertSame('tier2', Provisioning::scheduleKeyFor(null));
    }

    public function test_rules_for_prefers_database_rules_over_builtin(): void
    {
        $dbRules = collect([
            (object) ['name' => 'Custom1', 'min_par_days' => 0, 'max_par_days' => 10, 'provision_percentage' => 2],
        ]);

        $bands = Provisioning::rulesFor($dbRules, 'Tier 2');

        $this->assertCount(1, $bands);
        $this->assertSame('Custom1', $bands[0]['classification']);
        $this->assertSame(0.02, $bands[0]['rate']);
    }
}
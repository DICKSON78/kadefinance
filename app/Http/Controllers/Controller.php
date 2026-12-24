<?php

namespace App\Http\Controllers;

use App\Support\Tenant;

abstract class Controller
{
    /** Stop when the institution's plan does not include this feature. */
    protected function ensurePlanIncludes(string $feature, string $label): void
    {
        abort_unless(Tenant::institution()?->isFeatureEnabled($feature) ?? true, 403, "{$label} are not included in your plan. Upgrade under Plan & Billing.");
    }
}

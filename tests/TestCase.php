<?php

namespace Tests;

use App\Support\Tenant;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** The current tenant is static state; production starts every request without one. */
    protected function tearDown(): void
    {
        Tenant::clear();

        parent::tearDown();
    }
}

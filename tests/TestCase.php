<?php

namespace Tests;

use App\Support\Tenant;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /** Files that tests write never land among the real ones, and test runs side by side do not share them. */
    protected function setUp(): void
    {
        parent::setUp();
        $this->app['config']->set('filesystems.disks.local.root', $this->filesOfTests());
    }

    /** The current tenant is static state; production starts every request without one. */
    protected function tearDown(): void
    {
        Tenant::clear();
        (new Filesystem)->deleteDirectory($this->filesOfTests());

        parent::tearDown();
    }

    private function filesOfTests(): string
    {
        return storage_path('framework/testing/files-'.getmypid());
    }
}

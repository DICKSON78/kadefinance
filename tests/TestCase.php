<?php

namespace Tests;

use App\Support\Tenant;
use Illuminate\Contracts\Auth\Authenticatable;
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

    /** Each person who acts has a session of their own, as in life; a session belongs to one password. */
    public function be(Authenticatable $user, $guard = null): static
    {
        $session = $this->app['session'];
        $session->forget('password_hash_'.($guard ?? $this->app['auth']->getDefaultDriver()));
        // Kept as well, or the old one is read again when the next request starts.
        $session->save();

        return parent::be($user, $guard);
    }

    private function filesOfTests(): string
    {
        return storage_path('framework/testing/files-'.getmypid());
    }
}

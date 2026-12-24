<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    public function test_unauthenticated_guest_sees_public_landing_page(): void
    {
        $response = $this->get('/');

        $response->assertOk();
        $this->assertStringContainsString('FedhaDesk', $response->getContent());

        // /dashboard requires auth, so guests are redirected to login
        $follow = $this->get('/dashboard');
        $follow->assertRedirect(route('login'));
    }
}

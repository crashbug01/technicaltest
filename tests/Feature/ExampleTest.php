<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_root_redirects_to_login(): void
    {
        // Route '/' memang di-redirect ke halaman login (bukan 200)
        $response = $this->get('/');

        $response->assertRedirect(route('login'));
    }
}

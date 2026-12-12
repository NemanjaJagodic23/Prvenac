<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The backend is an API — we check that a public route works.
     */
    public function test_public_plans_endpoint_returns_successful_response(): void
    {
        $response = $this->getJson('/api/plans');

        $response->assertStatus(200);
    }

    /**
     * A protected route without login must return 401.
     */
    public function test_user_endpoint_requires_authentication(): void
    {
        $response = $this->getJson('/api/user');

        $response->assertStatus(401);
    }
}

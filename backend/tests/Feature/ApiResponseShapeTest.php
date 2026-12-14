<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Every API response has the same shape (see App\Http\Responses\ApiResponse):
 * success { success, message, data, meta }, error { success, message, errors }.
 */
class ApiResponseShapeTest extends TestCase
{
    use RefreshDatabase;

    private const SUCCESS = ['success', 'message', 'data', 'meta'];
    private const ERROR   = ['success', 'message', 'errors'];

    public function test_success_response_has_the_standard_shape(): void
    {
        $this->getJson('/api/plans')
            ->assertOk()
            ->assertJsonStructure(self::SUCCESS)
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', null)
            ->assertJsonPath('data.currency', 'RSD');
    }

    public function test_meta_is_always_an_object(): void
    {
        $this->assertSame('{}', json_encode($this->getJson('/api/plans')->getData()->meta));
    }

    public function test_paginated_list_puts_pagination_in_meta(): void
    {
        $this->makeAd();

        $this->getJson('/api/ads/active?per_page=1')
            ->assertOk()
            ->assertJsonStructure([...self::SUCCESS, 'meta' => ['current_page', 'last_page', 'per_page', 'total']])
            ->assertJsonPath('meta.total', 1)
            ->assertJsonCount(1, 'data');
    }

    public function test_action_returns_message_and_data(): void
    {
        $user = User::factory()->create();
        $ad   = $this->makeAd($user);

        $this->actingAs($user)->deleteJson("/api/ads/{$ad->id}")
            ->assertOk()
            ->assertJsonStructure(self::SUCCESS)
            ->assertJsonPath('message', 'The listing has been deleted.')
            ->assertJsonPath('data', null);
    }

    public function test_validation_error_has_the_error_shape(): void
    {
        $this->postJson('/api/login', [])
            ->assertStatus(422)
            ->assertJsonStructure([...self::ERROR, 'errors' => ['email', 'password']])
            ->assertJsonPath('success', false);
    }

    public function test_business_rule_error_has_the_error_shape(): void
    {
        $user = User::factory()->create();
        $ad   = $this->makeAd(null);

        $this->actingAs($user)->getJson("/api/ads/{$ad->id}")
            ->assertForbidden()
            ->assertJsonStructure(self::ERROR)
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'Access denied.')
            ->assertJsonPath('errors', null);
    }

    public function test_unauthenticated_and_not_found_have_the_error_shape(): void
    {
        $this->getJson('/api/ads')->assertUnauthorized()->assertJsonStructure(self::ERROR)->assertJsonPath('success', false);
        $this->getJson('/api/ads/999999/public')->assertNotFound()->assertJsonStructure(self::ERROR)->assertJsonPath('success', false);
    }

    public function test_hidden_ad_tracking_answers_404_before_validation(): void
    {
        $ad = $this->makeAd(null, ['status' => Ad::STATUS_PENDING]);

        $this->postJson("/api/ads/{$ad->id}/track", [])
            ->assertNotFound()
            ->assertJsonPath('message', 'The listing is not active.');
    }

    public function test_too_many_attempts_keeps_retry_after_header(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->postJson('/api/forgot-password', ['email' => "nobody{$i}@example.com"]);
        }

        $this->postJson('/api/forgot-password', ['email' => 'nobody@example.com'])
            ->assertStatus(429)
            ->assertHeader('Retry-After')
            ->assertJsonStructure(self::ERROR)
            ->assertJsonPath('success', false);
    }
}

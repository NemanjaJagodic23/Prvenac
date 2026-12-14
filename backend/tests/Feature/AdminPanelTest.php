<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_overview_counts_only_publicly_visible_ads(): void
    {
        $this->makeAd(null, ['sponsored_until' => now()->addMonth()]);                       // public, sponsored
        $this->makeAd();                                                                      // public
        $this->makeAd(null, ['status' => Ad::STATUS_PENDING, 'sponsored_until' => now()->addMonth()]); // paid, but pending
        $this->makeAd(null, ['paid_until' => now()->subDay(), 'sponsored_until' => now()->addMonth()]); // expired
        $blocked = User::factory()->create(['blocked_at' => now()]);
        $this->makeAd($blocked);                                                              // owner blocked

        $publicCount = $this->getJson('/api/ads/active')->json('meta.total');

        $this->actingAs($this->admin())->getJson('/api/admin/overview')
            ->assertOk()
            ->assertJsonPath('data.active_ads_count', $publicCount)
            ->assertJsonPath('data.active_ads_count', 2)
            ->assertJsonPath('data.sponsored_ads_count', 1);
    }

    public function test_monthly_revenue_includes_months_without_payments(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 15, 12));
        $ad = $this->makeAd();
        Payment::create(['user_id' => $ad->user_id, 'ad_id' => $ad->id, 'plan' => 'monthly', 'amount' => 1000, 'paid_at' => Carbon::create(2026, 3, 5)]);
        Payment::create(['user_id' => $ad->user_id, 'ad_id' => $ad->id, 'plan' => 'monthly', 'amount' => 500,  'paid_at' => Carbon::create(2026, 12, 1)]);

        $months = collect($this->actingAs($this->admin())->getJson('/api/admin/monthly-revenue')->assertOk()->json('data'));

        $this->assertCount(12, $months);
        $this->assertSame('2026-01', $months->first()['month']);
        $this->assertSame('2026-12', $months->last()['month']);
        $this->assertEquals(0, $months->firstWhere('month', '2026-02')['revenue']);
        $this->assertEquals(1000, $months->firstWhere('month', '2026-03')['revenue']);
        $this->assertEquals(500, $months->firstWhere('month', '2026-12')['revenue']);
    }

    public function test_user_detail_returns_ad_moderation_status(): void
    {
        $owner = User::factory()->create();
        $this->makeAd($owner, ['title' => 'Rejected', 'status' => Ad::STATUS_REJECTED, 'paid_until' => null]);
        $this->makeAd($owner, ['title' => 'Expired', 'paid_until' => now()->subDay()]);

        $ads = collect($this->actingAs($this->admin())->getJson("/api/admin/users/{$owner->id}")->assertOk()->json('data.ads'))
            ->keyBy('title');

        $this->assertSame('rejected', $ads['Rejected']['status']);
        $this->assertSame('approved', $ads['Expired']['status']);
        $this->assertFalse($ads['Expired']['is_active']);
    }

    public function test_blocked_user_cannot_log_in_loses_tokens_and_ads_are_hidden(): void
    {
        $user = User::factory()->create(['password' => 'secret-password-123']);
        $ad = $this->makeAd($user);
        $user->createToken('auth_token');

        $this->actingAs($this->admin())->postJson("/api/admin/users/{$user->id}/block")->assertOk();

        $this->assertNotNull($user->fresh()->blocked_at);
        $this->assertSame(0, $user->tokens()->count());
        $this->getJson("/api/ads/{$ad->id}/public")->assertNotFound();

        // actingAs() switches the default guard to sanctum — login goes through the web guard as in production
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');
        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'secret-password-123'])
            ->assertStatus(403)
            ->assertJsonMissingPath('data.token');
    }

    public function test_unblocked_user_can_log_in_again(): void
    {
        $user = User::factory()->create(['password' => 'secret-password-123', 'blocked_at' => now()]);

        $this->actingAs($this->admin())->postJson("/api/admin/users/{$user->id}/unblock")->assertOk();
        // actingAs() switches the default guard to sanctum — login goes through the web guard as in production
        $this->app['auth']->forgetGuards();
        $this->app['auth']->shouldUse('web');

        $this->postJson('/api/login', ['email' => $user->email, 'password' => 'secret-password-123'])->assertOk();
    }

    public function test_admin_cannot_block_self_or_other_admin(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->postJson("/api/admin/users/{$admin->id}/block")->assertStatus(422);
        $this->actingAs($admin)->postJson('/api/admin/users/' . $this->admin()->id . '/block')->assertStatus(422);
    }
}

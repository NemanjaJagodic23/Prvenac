<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

class AdPaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
    }

    public function test_payment_is_disabled_without_simulation(): void
    {
        config(['payments.simulate' => false]);
        $ad = $this->makeAd($this->user, ['paid_until' => null]);

        $this->actingAs($this->user)
            ->postJson("/api/ads/{$ad->id}/pay", ['plan' => 'monthly', 'sponsored' => true])
            ->assertStatus(503);

        $ad->refresh();
        $this->assertNull($ad->paid_until);
        $this->assertNull($ad->sponsored_until);
        $this->assertSame(0, Payment::count());
    }

    public function test_payment_activates_inactive_ad_from_today(): void
    {
        $this->travelTo(Carbon::create(2027, 3, 10, 12));
        $ad = $this->makeAd($this->user, ['paid_until' => null]);

        $this->actingAs($this->user)->postJson("/api/ads/{$ad->id}/pay", ['plan' => 'quarterly'])->assertOk();

        $this->assertSame('2027-06-10', $ad->fresh()->paid_until->toDateString());
        $this->assertDatabaseHas('payments', ['ad_id' => $ad->id, 'plan' => 'quarterly', 'amount' => 2500]);
    }

    public function test_payment_extends_active_ad_from_current_expiry(): void
    {
        $this->travelTo(Carbon::create(2027, 3, 10, 12));
        $ad = $this->makeAd($this->user, ['paid_until' => Carbon::create(2027, 4, 1, 12)]);

        $this->actingAs($this->user)->postJson("/api/ads/{$ad->id}/pay", ['plan' => 'monthly'])->assertOk();

        $this->assertSame('2027-05-01', $ad->fresh()->paid_until->toDateString());
    }

    public function test_sponsored_payment_costs_double_and_sets_sponsorship(): void
    {
        $this->travelTo(Carbon::create(2027, 3, 10, 12));
        $ad = $this->makeAd($this->user, ['paid_until' => null]);

        $this->actingAs($this->user)
            ->postJson("/api/ads/{$ad->id}/pay", ['plan' => 'monthly', 'sponsored' => true])
            ->assertOk();

        $ad->refresh();
        $this->assertSame('2027-04-10', $ad->sponsored_until->toDateString());
        $this->assertTrue($ad->isSponsored());
        $this->assertDatabaseHas('payments', ['ad_id' => $ad->id, 'amount' => 2000, 'sponsored' => true]);
    }

    public function test_promo_halves_price_until_new_year_2027_only(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 31, 23, 0));
        $this->assertTrue(Ad::isPromoActive());
        $this->assertSame(500, Ad::effectivePrice('monthly'));
        $this->assertSame(1000, Ad::effectivePrice('monthly', sponsored: true));

        $this->travelTo(Carbon::create(2027, 1, 1, 0, 1));
        $this->assertFalse(Ad::isPromoActive(), 'The offer must expire after New Year');
        $this->assertSame(1000, Ad::effectivePrice('monthly'));

        // It is not activated again next year either
        $this->travelTo(Carbon::create(2027, 12, 15));
        $this->assertFalse(Ad::isPromoActive());
    }

    public function test_failed_payment_record_does_not_activate_ad(): void
    {
        $ad = $this->makeAd($this->user, ['paid_until' => null]);

        // Simulates a failure while saving the payment (e.g. a lost DB connection)
        Payment::creating(fn () => throw new \RuntimeException('payment insert failed'));

        $this->withoutExceptionHandling();
        try {
            $this->actingAs($this->user)->postJson("/api/ads/{$ad->id}/pay", ['plan' => 'monthly', 'sponsored' => true]);
            $this->fail('The payment should have failed.');
        } catch (\RuntimeException $e) {
            $this->assertSame('payment insert failed', $e->getMessage());
        }

        // The transaction was rolled back: the ad was not activated without a payment record
        $ad->refresh();
        $this->assertNull($ad->paid_until);
        $this->assertNull($ad->sponsored_until);
        $this->assertSame(0, Payment::count());
    }

    public function test_rejected_ad_cannot_be_paid(): void
    {
        $ad = $this->makeAd($this->user, ['status' => Ad::STATUS_REJECTED, 'paid_until' => null]);

        $this->actingAs($this->user)->postJson("/api/ads/{$ad->id}/pay", ['plan' => 'monthly'])->assertStatus(422);

        $this->assertNull($ad->fresh()->paid_until);
    }

    public function test_invalid_plan_is_rejected(): void
    {
        $ad = $this->makeAd($this->user);

        $this->actingAs($this->user)->postJson("/api/ads/{$ad->id}/pay", ['plan' => 'forever'])->assertStatus(422);
    }

    public function test_free_activation_during_launch_period(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 10, 12));
        $ad = $this->makeAd($this->user, ['paid_until' => null]);

        $this->actingAs($this->user)->postJson("/api/ads/{$ad->id}/activate-free")->assertOk();

        $this->assertSame('2027-06-10', $ad->fresh()->paid_until->toDateString());
        $this->assertSame(0, Payment::count(), 'Free activation does not create a payment record');
    }

    public function test_free_activation_after_launch_period_fails(): void
    {
        $this->travelTo(Carbon::create(2027, 1, 1, 0, 1));
        $ad = $this->makeAd($this->user, ['paid_until' => null]);

        $this->actingAs($this->user)->postJson("/api/ads/{$ad->id}/activate-free")->assertStatus(422);

        $this->assertNull($ad->fresh()->paid_until);
    }

    public function test_free_activation_requires_approved_ad(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 10, 12));
        $ad = $this->makeAd($this->user, ['status' => Ad::STATUS_PENDING, 'paid_until' => null]);

        $this->actingAs($this->user)->postJson("/api/ads/{$ad->id}/activate-free")->assertStatus(422);
    }

    public function test_pending_ad_cannot_be_paid(): void
    {
        $ad = $this->makeAd($this->user, ['status' => Ad::STATUS_PENDING, 'paid_until' => null]);

        $this->actingAs($this->user)
            ->postJson("/api/ads/{$ad->id}/pay", ['plan' => 'monthly', 'sponsored' => true])
            ->assertStatus(422)
            ->assertJsonPath('message', 'The listing must be approved before payment.');

        $ad->refresh();
        $this->assertNull($ad->paid_until);
        $this->assertNull($ad->sponsored_until);
        $this->assertSame(0, Payment::count());
    }

    public function test_rejected_ad_payment_creates_no_payment_record(): void
    {
        $ad = $this->makeAd($this->user, ['status' => Ad::STATUS_REJECTED, 'paid_until' => null]);

        $this->actingAs($this->user)
            ->postJson("/api/ads/{$ad->id}/pay", ['plan' => 'monthly', 'sponsored' => true])
            ->assertStatus(422);

        $this->assertSame(0, Payment::count());
    }

    public function test_free_activation_can_be_used_only_once_per_ad(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 10, 12));
        $ad = $this->makeAd($this->user, ['paid_until' => null]);

        $this->actingAs($this->user)->postJson("/api/ads/{$ad->id}/activate-free")->assertOk();
        $this->actingAs($this->user)->postJson("/api/ads/{$ad->id}/activate-free")
            ->assertStatus(422)
            ->assertJsonPath('message', 'The free activation has already been used for this listing.');

        $ad->refresh();
        $this->assertSame('2027-06-10', $ad->paid_until->toDateString(), 'A second call must not extend the listing');
        $this->assertNotNull($ad->free_launch_used_at);
    }

    public function test_promo_and_free_launch_end_at_the_same_moment(): void
    {
        $this->travelTo(Carbon::create(2026, 12, 10, 12));

        $res = $this->getJson('/api/plans')->assertOk();

        $this->assertSame($res->json('data.promo.ends_at'), $res->json('data.free_launch.ends_at'));
        $this->assertSame($res->json('data.promo.last_day'), $res->json('data.free_launch.last_day'));
        $this->assertSame('2026-12-31', $res->json('data.free_launch.last_day'));

        $this->travelTo(Carbon::create(2026, 12, 31, 23, 59, 59));
        $this->assertTrue(Ad::isPromoActive());
        $this->assertTrue(Ad::isFreeLaunchActive());

        $this->travelTo(Carbon::create(2027, 1, 1, 0, 0, 0));
        $this->assertFalse(Ad::isPromoActive());
        $this->assertFalse(Ad::isFreeLaunchActive());
    }

    public function test_simulation_is_never_enabled_in_production(): void
    {
        $config = fn () => require config_path('payments.php');

        putenv('PAYMENT_SIMULATION=true');
        $_ENV['PAYMENT_SIMULATION'] = $_SERVER['PAYMENT_SIMULATION'] = 'true';
        $originalEnv = $_ENV['APP_ENV'] ?? null;

        try {
            putenv('APP_ENV=production');
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'production';
            $this->assertFalse($config()['simulate']);

            putenv('APP_ENV=local');
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = 'local';
            $this->assertTrue($config()['simulate']);
        } finally {
            putenv('APP_ENV=' . $originalEnv);
            $_ENV['APP_ENV'] = $_SERVER['APP_ENV'] = $originalEnv;
        }
    }
}

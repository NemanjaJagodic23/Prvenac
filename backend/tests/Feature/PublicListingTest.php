<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\AdEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PublicListingTest extends TestCase
{
    use RefreshDatabase;

    private function titles(string $query = ''): array
    {
        return collect($this->getJson('/api/ads/active' . $query)->assertOk()->json('data'))
            ->pluck('title')->sort()->values()->all();
    }

    public function test_only_approved_and_active_ads_are_listed(): void
    {
        $this->makeAd(null, ['title' => 'Visible']);
        $this->makeAd(null, ['title' => 'Pending', 'status' => Ad::STATUS_PENDING]);
        $this->makeAd(null, ['title' => 'Rejected', 'status' => Ad::STATUS_REJECTED]);
        $this->makeAd(null, ['title' => 'Expired', 'paid_until' => now()->subDay()]);
        $this->makeAd(null, ['title' => 'Unpaid', 'paid_until' => null]);

        $this->assertSame(['Visible'], $this->titles());
    }

    public function test_hidden_ads_are_not_available_publicly(): void
    {
        $pending = $this->makeAd(null, ['status' => Ad::STATUS_PENDING]);
        $expired = $this->makeAd(null, ['paid_until' => now()->subDay()]);

        $this->getJson("/api/ads/{$pending->id}/public")->assertNotFound();
        $this->getJson("/api/ads/{$expired->id}/public")->assertNotFound();
    }

    public function test_date_filter_excludes_booked_ads(): void
    {
        $this->makeAd(null, ['title' => 'Available']);
        $this->makeAd(null, ['title' => 'Booked'])->bookings()->create(['date' => '2027-06-12']);

        $this->assertSame(['Available'], $this->titles('?date=2027-06-12'));
        $this->assertSame(['Available', 'Booked'], $this->titles('?date=2027-06-13'));
    }

    public function test_guests_filter_respects_capacity_and_minimum(): void
    {
        $this->makeAd(null, ['title' => 'Small',    'capacity' => 50,  'min_guests' => null]);
        $this->makeAd(null, ['title' => 'Large',  'capacity' => 500, 'min_guests' => 200]);
        $this->makeAd(null, ['title' => 'Medium', 'capacity' => 150, 'min_guests' => 20]);

        $this->assertSame(['Medium'], $this->titles('?guests=100'));
        $this->assertSame(['Medium', 'Small'], $this->titles('?guests=30'));
        $this->assertSame(['Large'], $this->titles('?guests=300'));
    }

    public function test_max_price_and_price_type_filters(): void
    {
        $this->makeAd(null, ['title' => 'Cheap'])->pricingRules()->create(['price' => 800, 'price_type' => 'flat']);
        $this->makeAd(null, ['title' => 'Expensive'])->pricingRules()->create(['price' => 3000, 'price_type' => 'flat']);
        $this->makeAd(null, ['title' => 'Per guest'])->pricingRules()->create(['price' => 25, 'price_type' => 'per_guest']);

        // "Any" without a guest count: the per-guest price is not compared with the evening budget
        $this->assertSame(['Cheap'], $this->titles('?max_price=1000'));
        // With a guest count: 25 × 30 = 750 ≤ 1000
        $this->assertSame(['Cheap', 'Per guest'], $this->titles('?max_price=1000&guests=30'));
        $this->assertSame(['Cheap'], $this->titles('?max_price=1000&price_type=flat'));
        $this->assertSame(['Per guest'], $this->titles('?max_price=1000&price_type=per_guest'));
    }

    public function test_city_type_and_event_filters(): void
    {
        $this->makeAd(null, ['title' => 'BG venue',  'location' => 'Beograd', 'type' => 'venue', 'event_types' => ['wedding']]);
        $this->makeAd(null, ['title' => 'NS venue',  'location' => 'Novi Sad', 'type' => 'venue', 'event_types' => ['birthday_child']]);
        $this->makeAd(null, ['title' => 'BG band',  'location' => 'Beograd', 'type' => 'band', 'event_types' => ['wedding', 'prom']]);

        $this->assertSame(['BG band', 'BG venue'], $this->titles('?city=Beograd'));
        $this->assertSame(['BG band'], $this->titles('?type=band'));
        $this->assertSame(['BG band', 'BG venue'], $this->titles('?event_type=wedding'));
        $this->assertSame(['BG venue'], $this->titles('?city=Beograd&type=venue&event_type=wedding'));
    }

    public function test_sponsored_ads_come_first(): void
    {
        $this->makeAd(null, ['title' => 'Regular new', 'paid_until' => now()->addMonths(6)]);
        $this->makeAd(null, ['title' => 'Sponsored', 'paid_until' => now()->addMonth(), 'sponsored_until' => now()->addMonth()]);
        $this->makeAd(null, ['title' => 'Formerly sponsored', 'paid_until' => now()->addMonths(3), 'sponsored_until' => now()->subDay()]);

        $first = $this->getJson('/api/ads/active')->assertOk()->json('data.0');

        $this->assertSame('Sponsored', $first['title']);
        $this->assertTrue($first['is_sponsored']);
    }

    public function test_pagination(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->makeAd(null, ['title' => "Venue {$i}"]);
        }

        $response = $this->getJson('/api/ads/active?per_page=2&page=3')->assertOk();

        $this->assertCount(1, $response->json('data'));
        $response->assertJsonPath('meta.total', 5)->assertJsonPath('meta.last_page', 3);
    }

    public function test_view_is_counted_once_per_30_minutes(): void
    {
        $ad = $this->makeAd();

        $this->postJson("/api/ads/{$ad->id}/track", ['event' => 'view'])->assertOk();
        $this->postJson("/api/ads/{$ad->id}/track", ['event' => 'view'])->assertOk()->assertJsonPath('data.deduped', true);

        $this->travel(31)->minutes();
        $this->postJson("/api/ads/{$ad->id}/track", ['event' => 'view'])->assertOk();

        $this->assertSame(2, AdEvent::where('event_type', 'view')->count());
    }

    public function test_phone_clicks_are_counted_every_time(): void
    {
        $ad = $this->makeAd();

        $this->postJson("/api/ads/{$ad->id}/track", ['event' => 'phone_click']);
        $this->postJson("/api/ads/{$ad->id}/track", ['event' => 'phone_click']);

        $this->assertSame(2, AdEvent::where('event_type', 'phone_click')->count());
    }

    public function test_tracking_ignores_hidden_ads_and_invalid_events(): void
    {
        $pending = $this->makeAd(null, ['status' => Ad::STATUS_PENDING]);
        $this->postJson("/api/ads/{$pending->id}/track", ['event' => 'view'])->assertNotFound();
        $this->assertSame(0, AdEvent::count());

        $ad = $this->makeAd();
        $this->postJson("/api/ads/{$ad->id}/track", ['event' => 'hack'])->assertStatus(422);
    }

    public static function hiddenAdStates(): array
    {
        return [
            'rejected' => [['status' => Ad::STATUS_REJECTED]],
            'pending' => [['status' => Ad::STATUS_PENDING]],
            'expired' => [['paid_until' => '2020-01-01 00:00:00']],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('hiddenAdStates')]
    public function test_public_routes_return_404_for_hidden_ad(array $state): void
    {
        $ad = $this->makeAd(null, $state);

        $this->getJson("/api/ads/{$ad->id}/public")->assertNotFound();
        $this->getJson("/api/ads/{$ad->id}/calendar")->assertNotFound();
        $this->postJson("/api/ads/{$ad->id}/track", ['event' => 'view'])->assertNotFound();
        $this->assertSame(0, AdEvent::count());
    }

    public function test_public_routes_work_for_active_ad(): void
    {
        $ad = $this->makeAd();

        $this->getJson("/api/ads/{$ad->id}/public")->assertOk();
        $this->getJson("/api/ads/{$ad->id}/calendar")->assertOk();
        $this->postJson("/api/ads/{$ad->id}/track", ['event' => 'view'])->assertOk();
    }

    public function test_owner_sees_booked_dates_of_hidden_ad_but_others_do_not(): void
    {
        $owner = User::factory()->create();
        $ad = $this->makeAd($owner, ['status' => Ad::STATUS_PENDING]);
        $ad->bookings()->create(['date' => '2027-03-14']);

        $this->getJson("/api/ads/{$ad->id}/bookings?month=2027-03")->assertUnauthorized();

        $this->actingAs(User::factory()->create())
            ->getJson("/api/ads/{$ad->id}/bookings?month=2027-03")->assertForbidden();

        $this->actingAs($owner)
            ->getJson("/api/ads/{$ad->id}/bookings?month=2027-03")
            ->assertOk()->assertJsonPath('data', ['2027-03-14']);
    }

    public function test_tracking_does_not_store_raw_ip(): void
    {
        $ad = $this->makeAd();

        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->postJson("/api/ads/{$ad->id}/track", ['event' => 'view']);

        $this->assertNotSame('203.0.113.7', AdEvent::first()->ip_hash);
    }
}

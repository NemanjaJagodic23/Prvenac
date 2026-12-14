<?php

namespace Tests\Feature;

use App\Models\Ad;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/**
 * Price filter and the price on the card (`price`) — both use App\Support\AdPricing.
 * The date is fixed to Thursday 10. 12. 2026.
 */
class PublicPricingTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::create(2026, 12, 10, 12));
    }

    private function ids(string $query): array
    {
        return collect($this->getJson('/api/ads/active?per_page=50&' . $query)->assertOk()->json('data'))
            ->pluck('id')->sort()->values()->all();
    }

    private function price(Ad $ad, string $query = ''): ?array
    {
        return collect($this->getJson('/api/ads/active?per_page=50&' . $query)->assertOk()->json('data'))
            ->firstWhere('id', $ad->id)['price'] ?? null;
    }

    /** Like venue 315: 1,025 per evening, 1,325 on Saturdays, 17 per guest for 80+ */
    private function atrium(): Ad
    {
        $ad = $this->makeAd(null, ['title' => 'Atrijum', 'capacity' => 300]);
        $ad->pricingRules()->createMany([
            ['label' => 'Standard', 'price' => 1025, 'price_type' => 'flat'],
            ['label' => 'Saturday', 'price' => 1325, 'price_type' => 'flat', 'days_of_week' => [6]],
            ['label' => 'Per guest', 'price' => 17, 'price_type' => 'per_guest', 'guest_min' => 80],
        ]);
        return $ad;
    }

    public function test_any_price_without_guests_compares_only_evening_prices(): void
    {
        $atrium = $this->atrium();
        $cheap = $this->makeAd();
        $cheap->pricingRules()->create(['price' => 700, 'price_type' => 'flat']);

        // Atrijum has 17 EUR per guest, but the evening is 1,025 > 800
        $this->assertSame([$cheap->id], $this->ids('max_price=800'));
        $this->assertNotContains($atrium->id, $this->ids('max_price=800'));
    }

    public function test_any_price_with_guests_converts_per_guest_to_total(): void
    {
        $ad = $this->makeAd();
        $ad->pricingRules()->create(['price' => 20, 'price_type' => 'per_guest']);

        $this->assertSame([$ad->id], $this->ids('guests=40&max_price=800'));   // 20 × 40 = 800
        $this->assertSame([], $this->ids('guests=41&max_price=800'));          // 820 > 800
    }

    public function test_price_filter_uses_only_rules_for_given_guest_count(): void
    {
        // Like venue 284/276: the price grows with the guest count
        $ad = $this->makeAd(null, ['capacity' => 200]);
        $ad->pricingRules()->createMany([
            ['price' => 280, 'price_type' => 'flat', 'guest_max' => 30],
            ['price' => 495, 'price_type' => 'flat', 'guest_min' => 31, 'guest_max' => 60],
            ['price' => 810, 'price_type' => 'flat', 'guest_min' => 61, 'guest_max' => 90],
        ]);

        $this->assertSame([], $this->ids('guests=50&max_price=300&price_type=flat'));
        $this->assertSame([$ad->id], $this->ids('guests=20&max_price=300&price_type=flat'));
        $this->assertSame([], $this->ids('guests=70&max_price=600&price_type=flat'));
    }

    public function test_price_filter_uses_only_rules_valid_on_date(): void
    {
        $ad = $this->atrium();

        // Saturday 12. 12.: only the Saturday price of 1,325 applies
        $this->assertSame([], $this->ids('date=2026-12-12&max_price=1200&price_type=flat'));
        // Thursday 17. 12.: 1,025 applies
        $this->assertSame([$ad->id], $this->ids('date=2026-12-17&max_price=1200&price_type=flat'));
    }

    public function test_card_shows_evening_price_with_per_guest_as_extra(): void
    {
        $price = $this->price($this->atrium());

        $this->assertEquals(['min' => 1025, 'max' => 1325], $price['flat']);
        $this->assertEquals(['min' => 17, 'max' => 17, 'from_guests' => 80], $price['per_guest']);
        $this->assertEquals(['min' => 1025, 'max' => 1325], $price['total']);
    }

    public function test_card_on_saturday_shows_only_saturday_price(): void
    {
        $price = $this->price($this->atrium(), 'date=2026-12-12');

        $this->assertEquals(['min' => 1325, 'max' => 1325], $price['flat']);
    }

    public function test_card_with_guests_shows_total_for_that_count(): void
    {
        $price = $this->price($this->atrium(), 'guests=100');

        // 1,025 per evening or 17 × 100 = 1,700
        $this->assertEquals(['min' => 1025, 'max' => 1700], $price['total']);
        $this->assertSame(100, $price['guests']);
    }

    public function test_expired_seasonal_rules_are_ignored(): void
    {
        // Like venue 305: the summer season has ended, the winter one applies
        $ad = $this->makeAd();
        $ad->pricingRules()->createMany([
            ['price' => 1495, 'price_type' => 'flat', 'date_from' => '2026-06-01', 'date_to' => '2026-09-01'],
            ['price' => 1880, 'price_type' => 'flat', 'date_from' => '2026-12-01', 'date_to' => '2027-03-01'],
        ]);

        $this->assertEquals(['min' => 1880, 'max' => 1880], $this->price($ad)['flat']);
        $this->assertSame([], $this->ids('max_price=1500'), 'An expired price must not affect the filter');
    }

    public function test_promotion_flag_only_with_date(): void
    {
        $ad = $this->makeAd();
        $ad->pricingRules()->createMany([
            ['price' => 1000, 'price_type' => 'flat'],
            ['price' => 800, 'price_type' => 'flat', 'is_promotion' => true, 'date_from' => '2026-12-01', 'date_to' => '2026-12-31'],
        ]);

        $this->assertFalse($this->price($ad)['has_promo']);
        $this->assertTrue($this->price($ad, 'date=2026-12-15')['has_promo']);
        $this->assertFalse($this->price($ad, 'date=2027-01-05')['has_promo']);
    }

    public function test_ad_without_matching_rules_has_null_price(): void
    {
        $ad = $this->makeAd();
        $ad->pricingRules()->create(['price' => 500, 'price_type' => 'flat', 'guest_max' => 50]);

        $row = collect($this->getJson('/api/ads/active?guests=100')->json('data'))->firstWhere('id', $ad->id);

        $this->assertNull($row['price']);
        $this->assertTrue($row['has_pricing']);
    }

    public function test_invalid_guests_and_past_date_are_rejected(): void
    {
        $this->get('/api/ads/active?guests=-50')->assertStatus(422);
        $this->get('/api/ads/active?guests=0')->assertStatus(422);
        $this->get('/api/ads/active?date=2025-01-01')->assertStatus(422);
        $this->get('/api/ads/active?date=12.12.2026')->assertStatus(422);
        $this->get('/api/ads/active?date=2026-12-10')->assertOk(); // today is allowed
    }

    public function test_map_returns_all_matching_venues_without_pagination(): void
    {
        for ($i = 0; $i < 15; $i++) {
            $this->makeAd(null, ['latitude' => 44.8, 'longitude' => 20.4 + $i / 100]);
        }
        $this->makeAd(null, ['title' => 'Without coordinates']);
        $this->makeAd(null, ['type' => 'band', 'title' => 'Band']);

        $response = $this->getJson('/api/ads/map')->assertOk();

        $this->assertCount(15, $response->json('data'));
        $response->assertJsonPath('meta.without_coordinates', 1); // a band is not counted
        $this->assertEqualsCanonicalizing(
            ['id', 'title', 'address', 'location', 'latitude', 'longitude', 'is_sponsored', 'thumbnail'],
            array_keys($response->json('data.0'))
        );
    }

    public function test_map_respects_filters(): void
    {
        $this->makeAd(null, ['location' => 'Beograd', 'latitude' => 44.8, 'longitude' => 20.4]);
        $this->makeAd(null, ['location' => 'Novi Sad', 'latitude' => 45.2, 'longitude' => 19.8]);

        $this->assertCount(1, $this->getJson('/api/ads/map?city=Beograd')->json('data'));
    }
}

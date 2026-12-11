<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\City;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

// Ad form rules: prices, band, files, geocoding
class AdFormRulesTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::factory()->create();
        City::create(['name' => 'Beograd']);
    }

    private function venue(array $rules, array $overrides = []): array
    {
        return array_merge([
            'type'          => 'venue',
            'title'         => 'Venue',
            'location'      => 'Beograd',
            'capacity'      => 150,
            'min_guests'    => 30,
            'pricing_rules' => $rules,
        ], $overrides);
    }

    public function test_ad_without_any_price_is_rejected_on_create_and_update(): void
    {
        foreach ([[], null] as $rules) {
            $this->actingAs($this->user)->postJson('/api/ads', $this->venue($rules ?? []))
                ->assertStatus(422)->assertJsonValidationErrors('pricing_rules');
        }
        $payload = $this->venue([]);
        unset($payload['pricing_rules']);
        $this->actingAs($this->user)->postJson('/api/ads', $payload)
            ->assertStatus(422)->assertJsonValidationErrors('pricing_rules');

        $ad = $this->makeAd($this->user);
        $this->actingAs($this->user)->putJson("/api/ads/{$ad->id}", $this->venue([]))
            ->assertStatus(422)->assertJsonValidationErrors('pricing_rules');
    }

    public function test_zero_price_is_rejected(): void
    {
        $this->actingAs($this->user)->postJson('/api/ads', $this->venue([['price' => 0, 'price_type' => 'flat']]))
            ->assertStatus(422)->assertJsonValidationErrors('pricing_rules.0.price');
    }

    public function test_tier_outside_capacity_or_minimum_is_rejected(): void
    {
        $this->actingAs($this->user)->postJson('/api/ads', $this->venue([
            ['price' => 10, 'price_type' => 'per_guest', 'guest_min' => 200, 'guest_max' => 300],
        ]))->assertStatus(422)->assertJsonValidationErrors('pricing_rules.0.guest_max');

        $this->actingAs($this->user)->postJson('/api/ads', $this->venue([
            ['price' => 10, 'price_type' => 'per_guest', 'guest_min' => 10, 'guest_max' => 50],
        ]))->assertStatus(422)->assertJsonValidationErrors('pricing_rules.0.guest_min');

        $this->assertSame(0, Ad::count());
    }

    public function test_overlapping_tiers_in_same_section_are_rejected(): void
    {
        $this->actingAs($this->user)->postJson('/api/ads', $this->venue([
            ['price' => 20, 'price_type' => 'per_guest', 'guest_min' => 30, 'guest_max' => 50, 'days_of_week' => [6]],
            ['price' => 18, 'price_type' => 'per_guest', 'guest_min' => 50, 'guest_max' => 100, 'days_of_week' => [6]],
        ]))->assertStatus(422)->assertJsonValidationErrors('pricing_rules.1.guest_min');
    }

    public function test_adjacent_tiers_and_same_range_in_other_section_are_valid(): void
    {
        $this->actingAs($this->user)->postJson('/api/ads', $this->venue([
            ['price' => 20, 'price_type' => 'per_guest', 'guest_min' => 30, 'guest_max' => 80, 'days_of_week' => [1, 2]],
            ['price' => 18, 'price_type' => 'per_guest', 'guest_min' => 81, 'guest_max' => 150, 'days_of_week' => [1, 2]],
            ['price' => 25, 'price_type' => 'per_guest', 'guest_min' => 30, 'guest_max' => 150, 'days_of_week' => [6]],
        ]))->assertCreated();
    }

    public function test_band_ignores_capacity_and_rejects_guest_pricing(): void
    {
        $band = ['type' => 'band', 'title' => 'Band', 'location' => 'Beograd', 'capacity' => 100, 'min_guests' => 10];

        $id = $this->actingAs($this->user)->postJson('/api/ads', $band + [
            'pricing_rules' => [['price' => 500, 'price_type' => 'flat']],
        ])->assertCreated()->json('ad.id');
        $ad = Ad::findOrFail($id);
        $this->assertNull($ad->capacity);
        $this->assertNull($ad->min_guests);

        $this->actingAs($this->user)->postJson('/api/ads', $band + [
            'pricing_rules' => [['price' => 10, 'price_type' => 'per_guest']],
        ])->assertStatus(422)->assertJsonValidationErrors('pricing_rules.0.price_type');

        $this->actingAs($this->user)->postJson('/api/ads', $band + [
            'pricing_rules' => [['price' => 500, 'price_type' => 'flat', 'guest_min' => 1, 'guest_max' => 50]],
        ])->assertStatus(422)->assertJsonValidationErrors('pricing_rules.0.guest_min');
    }

    public function test_upload_rejects_gif_oversized_and_fake_images_with_reason(): void
    {
        Storage::fake('public');
        $ad = $this->makeAd($this->user);

        $cases = [
            [UploadedFile::fake()->create('image.gif', 100, 'image/gif'), 'Allowed formats: JPG, PNG, WEBP'],
            [UploadedFile::fake()->image('photo.png')->size(11 * 1024), 'larger than 10 MB'],
            [$this->realFile('fake.jpg', 'this is text, not an image'), 'not a valid image'],
        ];

        foreach ($cases as [$file, $reason]) {
            $msg = $this->actingAs($this->user)
                ->postJson("/api/ads/{$ad->id}/media", ['type' => 'image', 'file' => $file])
                ->assertStatus(422)
                ->json('errors.file.0');
            $this->assertStringContainsString($reason, $msg);
        }

        $this->assertSame(0, $ad->media()->count());
    }

    // A real file on disk — the type is detected from the content (UploadedFile::fake() guesses it from the extension)
    private function realFile(string $name, string $content): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($path, $content);

        return new UploadedFile($path, $name, null, null, true);
    }

    public function test_video_over_200mb_is_rejected(): void
    {
        Storage::fake('public');
        $ad = $this->makeAd($this->user);

        $msg = $this->actingAs($this->user)->postJson("/api/ads/{$ad->id}/media", [
            'type' => 'video',
            'file' => UploadedFile::fake()->create('video.mp4', 201 * 1024, 'video/mp4'),
        ])->assertStatus(422)->json('errors.file.0');

        $this->assertStringContainsString('200 MB', $msg);
    }

    public function test_geocode_proxies_nominatim_with_app_identification_and_caches(): void
    {
        Http::fake([
            'nominatim.openstreetmap.org/*' => Http::response([
                ['place_id' => 1, 'lat' => '44.81', 'lon' => '20.46', 'display_name' => 'Knez Mihailova 25, Beograd', 'address' => ['road' => 'Knez Mihailova', 'house_number' => '25']],
            ]),
        ]);

        foreach ([1, 2] as $_) {
            $this->actingAs($this->user)
                ->getJson('/api/geocode?q=Knez+Mihailova+25&city=Beograd')
                ->assertOk()
                ->assertJsonPath('results.0.lat', '44.81');
        }

        Http::assertSentCount(1); // second time from the cache
        Http::assertSent(fn ($request) => str_contains($request->header('User-Agent')[0] ?? '', 'NadjiSalu'));
    }

    public function test_geocode_requires_login(): void
    {
        $this->getJson('/api/geocode?q=Knez+Mihailova')->assertUnauthorized();
    }
}

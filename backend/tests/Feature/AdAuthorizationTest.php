<?php

namespace Tests\Feature;

use App\Models\AdMedia;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AdAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    /** Routes only the ad owner may use: [method, path, body] */
    public static function ownerOnlyRoutes(): array
    {
        return [
            'view'              => ['GET',    '/api/ads/{ad}', []],
            'update'              => ['PUT',    '/api/ads/{ad}', ['title' => 'Taken over']],
            'delete'            => ['DELETE', '/api/ads/{ad}', []],
            'payment'            => ['POST',   '/api/ads/{ad}/pay', ['plan' => 'monthly']],
            'free activation'=> ['POST',   '/api/ads/{ad}/activate-free', []],
            'upload'              => ['POST',   '/api/ads/{ad}/media', ['type' => 'image']],
            'booked date'       => ['POST',   '/api/ads/{ad}/bookings', ['date' => '2027-01-15']],
            'owner calendar'   => ['GET',    '/api/ads/{ad}/bookings', []],
        ];
    }

    #[DataProvider('ownerOnlyRoutes')]
    public function test_other_user_cannot_access_ad(string $method, string $uri, array $body): void
    {
        $ad = $this->makeAd();
        $stranger = User::factory()->create();

        $this->actingAs($stranger)
            ->json($method, str_replace('{ad}', $ad->id, $uri), $body)
            ->assertForbidden();

        // The ad was left untouched
        $this->assertDatabaseHas('ads', ['id' => $ad->id, 'title' => 'Test venue']);
    }

    #[DataProvider('ownerOnlyRoutes')]
    public function test_guest_gets_401(string $method, string $uri, array $body): void
    {
        $ad = $this->makeAd();

        $this->json($method, str_replace('{ad}', $ad->id, $uri), $body)->assertUnauthorized();
    }

    public function test_cannot_delete_other_ads_media_through_own_ad(): void
    {
        Storage::fake('public');
        $attacker = User::factory()->create();
        $ownAd = $this->makeAd($attacker);
        $victimAd = $this->makeAd();

        Storage::disk('public')->put("ads/{$victimAd->id}/image.jpg", 'x');
        $victimMedia = AdMedia::create([
            'ad_id' => $victimAd->id, 'type' => 'image', 'path' => "ads/{$victimAd->id}/image.jpg", 'order' => 0,
        ]);

        $this->actingAs($attacker)
            ->deleteJson("/api/ads/{$ownAd->id}/media/{$victimMedia->id}")
            ->assertNotFound();

        $this->assertDatabaseHas('ad_media', ['id' => $victimMedia->id]);
        Storage::disk('public')->assertExists("ads/{$victimAd->id}/image.jpg");
    }

    public function test_user_ad_list_contains_only_own_ads(): void
    {
        $user = User::factory()->create();
        $this->makeAd($user, ['title' => 'My listing']);
        $this->makeAd(null, ['title' => 'Someone else\'s listing']);

        $titles = collect($this->actingAs($user)->getJson('/api/ads')->assertOk()->json('data'))->pluck('title');

        $this->assertEquals(['My listing'], $titles->all());
    }

    public static function adminRoutes(): array
    {
        return [
            ['GET', '/api/admin/overview'],
            ['GET', '/api/admin/by-city'],
            ['GET', '/api/admin/by-event-type'],
            ['GET', '/api/admin/top-users'],
            ['GET', '/api/admin/top-ads'],
            ['GET', '/api/admin/payments'],
            ['GET', '/api/admin/monthly-revenue'],
            ['GET', '/api/admin/moderation'],
        ];
    }

    #[DataProvider('adminRoutes')]
    public function test_regular_user_cannot_access_admin(string $method, string $uri): void
    {
        $this->actingAs(User::factory()->create())->json($method, $uri)->assertForbidden();
    }

    #[DataProvider('adminRoutes')]
    public function test_admin_can_access_admin_routes(string $method, string $uri): void
    {
        $this->makeAd();

        $this->actingAs($this->admin())->json($method, $uri)->assertOk();
    }

    public function test_regular_user_cannot_moderate(): void
    {
        $ad = $this->makeAd(null, ['status' => 'pending']);
        $user = User::factory()->create();

        $this->actingAs($user)->postJson("/api/admin/ads/{$ad->id}/approve")->assertForbidden();
        $this->actingAs($user)->postJson("/api/admin/ads/{$ad->id}/reject", ['reason' => 'x'])->assertForbidden();
        $this->actingAs($user)->getJson("/api/admin/users/{$user->id}")->assertForbidden();

        $this->assertDatabaseHas('ads', ['id' => $ad->id, 'status' => 'pending']);
    }
}

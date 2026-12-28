<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\AdDailyStat;
use App\Models\User;
use App\Services\AdStatsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Views and contact clicks: one counter row per ad per day (AdStatsService), the owner's and admin's charts.
 */
class AdStatsTest extends TestCase
{
    use RefreshDatabase;

    private function track(Ad $ad, string $event, string $ip = '203.0.113.7')
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson("/api/ads/{$ad->id}/track", ['event' => $event]);
    }

    private function stat(Ad $ad, string $date, array $counters): void
    {
        AdDailyStat::create(['ad_id' => $ad->id, 'date' => $date, ...$counters]);
    }

    // ─── Counting ────────────────────────────────────────────────────────

    public function test_view_is_counted_once_per_30_minutes_per_visitor(): void
    {
        $ad = $this->makeAd();

        $this->track($ad, 'view')->assertOk()->assertJsonPath('data.deduped', false);
        $this->track($ad, 'view')->assertOk()->assertJsonPath('data.deduped', true);
        $this->track($ad, 'view', '198.51.100.1')->assertOk()->assertJsonPath('data.deduped', false);

        $this->travel(31)->minutes();
        $this->track($ad, 'view')->assertOk()->assertJsonPath('data.deduped', false);

        $this->assertSame(3, (int) AdDailyStat::sum('views'));
    }

    public function test_all_events_of_a_day_go_into_one_row(): void
    {
        $this->travelTo(Carbon::parse('2027-03-10 10:00:00'));
        $ad = $this->makeAd();

        $this->track($ad, 'view');
        $this->track($ad, 'phone_click');
        $this->track($ad, 'phone_click');
        $this->track($ad, 'email_click');

        $this->assertSame(1, AdDailyStat::count());
        $row = AdDailyStat::first();
        $this->assertSame('2027-03-10', $row->date->toDateString());
        $this->assertSame([1, 2, 1], [$row->views, $row->phone_clicks, $row->email_clicks]);
    }

    public function test_a_new_day_starts_a_new_row(): void
    {
        $this->travelTo(Carbon::parse('2027-03-10 10:00:00'));
        $ad = $this->makeAd();
        $this->track($ad, 'view');

        $this->travelTo(Carbon::parse('2027-03-11 10:00:00'));
        $this->track($ad, 'view');

        $this->assertSame(['2027-03-10', '2027-03-11'],
            AdDailyStat::orderBy('date')->get()->map(fn ($r) => $r->date->toDateString())->all());
    }

    public function test_days_are_counted_in_serbian_time(): void
    {
        // 23:30 UTC on 10 March = 00:30 on 11 March in Belgrade (UTC+1)
        $this->travelTo(Carbon::parse('2027-03-10 23:30:00', 'UTC'));
        $ad = $this->makeAd();
        $this->track($ad, 'view');

        $this->assertSame('2027-03-11', AdDailyStat::first()->date->toDateString());
    }

    public function test_map_clicks_and_unknown_events_are_rejected(): void
    {
        $ad = $this->makeAd();

        $this->track($ad, 'map_click')->assertStatus(422);
        $this->track($ad, 'hack')->assertStatus(422);

        $this->assertSame(0, AdDailyStat::count());
    }

    public function test_nothing_about_the_visitor_is_stored(): void
    {
        $ad = $this->makeAd();
        $this->track($ad, 'view');

        $this->assertSame(['ad_id', 'date', 'email_clicks', 'id', 'phone_clicks', 'views'],
            collect(array_keys((array) DB::table('ad_daily_stats')->first()))->sort()->values()->all());
    }

    // ─── Owner ───────────────────────────────────────────────────────────

    public function test_owner_gets_every_day_of_the_range_with_totals(): void
    {
        $this->travelTo(Carbon::parse('2027-03-30 12:00:00'));
        $owner = User::factory()->create();
        $ad    = $this->makeAd($owner);
        $this->stat($ad, '2027-03-30', ['views' => 5, 'phone_clicks' => 1]);
        $this->stat($ad, '2027-03-25', ['views' => 3, 'email_clicks' => 2]);
        $this->stat($ad, '2027-01-01', ['views' => 100]);  // outside the range: only in all_time

        $response = $this->actingAs($owner)->getJson("/api/ads/{$ad->id}/stats?days=7")->assertOk();

        $response->assertJsonCount(7, 'data')
            ->assertJsonPath('data.0', ['date' => '2027-03-24', 'views' => 0, 'phone_clicks' => 0, 'email_clicks' => 0])
            ->assertJsonPath('data.1.views', 3)
            ->assertJsonPath('data.6', ['date' => '2027-03-30', 'views' => 5, 'phone_clicks' => 1, 'email_clicks' => 0])
            ->assertJsonPath('meta.days', 7)
            ->assertJsonPath('meta.from', '2027-03-24')
            ->assertJsonPath('meta.to', '2027-03-30')
            ->assertJsonPath('meta.totals', ['views' => 8, 'phone_clicks' => 1, 'email_clicks' => 2])
            ->assertJsonPath('meta.all_time.views', 108);
    }

    public function test_owner_stats_default_to_30_days_and_accept_only_known_ranges(): void
    {
        $owner = User::factory()->create();
        $ad    = $this->makeAd($owner);

        $this->actingAs($owner)->getJson("/api/ads/{$ad->id}/stats")->assertOk()->assertJsonCount(30, 'data');
        $this->actingAs($owner)->getJson("/api/ads/{$ad->id}/stats?days=90")->assertOk()->assertJsonCount(90, 'data');
        $this->actingAs($owner)->getJson("/api/ads/{$ad->id}/stats?days=15")->assertStatus(422)->assertJsonValidationErrors('days');
    }

    public function test_only_the_owner_sees_the_ad_stats(): void
    {
        $ad = $this->makeAd();

        $this->getJson("/api/ads/{$ad->id}/stats")->assertUnauthorized();
        $this->actingAs(User::factory()->create())->getJson("/api/ads/{$ad->id}/stats")->assertForbidden();
    }

    public function test_owner_list_has_recent_and_total_counters(): void
    {
        $owner = User::factory()->create();
        $ad    = $this->makeAd($owner);
        $this->makeAd($owner, ['title' => 'No visits']);
        $this->stat($ad, now(AdStatsService::TIMEZONE)->toDateString(), ['views' => 4, 'phone_clicks' => 2, 'email_clicks' => 1]);
        $this->stat($ad, now()->subDays(40)->toDateString(), ['views' => 10, 'phone_clicks' => 1]);

        $ads = collect($this->actingAs($owner)->getJson('/api/ads')->assertOk()->json('data'))->keyBy('title');

        $this->assertSame([4, 2, 1, 14, 3, 1], [
            $ads['Test venue']['views_30d'], $ads['Test venue']['phone_30d'], $ads['Test venue']['email_30d'],
            $ads['Test venue']['views_total'], $ads['Test venue']['phone_total'], $ads['Test venue']['email_total'],
        ]);
        $this->assertSame(0, $ads['No visits']['views_30d']);
        $this->assertSame(0, $ads['No visits']['views_total']);
    }

    // ─── Admin ───────────────────────────────────────────────────────────

    public function test_admin_sees_site_wide_daily_views(): void
    {
        $this->travelTo(Carbon::parse('2027-03-30 12:00:00'));
        $this->stat($this->makeAd(), '2027-03-30', ['views' => 5]);
        $this->stat($this->makeAd(), '2027-03-30', ['views' => 2, 'phone_clicks' => 1]);

        $this->actingAs($this->admin())->getJson('/api/admin/daily-views?days=7')
            ->assertOk()
            ->assertJsonCount(7, 'data')
            ->assertJsonPath('data.6', ['date' => '2027-03-30', 'views' => 7, 'phone_clicks' => 1, 'email_clicks' => 0])
            ->assertJsonPath('meta.totals.views', 7);
    }

    public function test_admin_sees_stats_of_any_ad(): void
    {
        $ad = $this->makeAd();
        $this->stat($ad, now(AdStatsService::TIMEZONE)->toDateString(), ['views' => 9]);

        $this->actingAs($this->admin())->getJson("/api/admin/ads/{$ad->id}/stats")
            ->assertOk()
            ->assertJsonPath('meta.totals.views', 9);
    }

    public function test_non_admin_cannot_see_admin_stats(): void
    {
        $ad   = $this->makeAd();
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/api/admin/daily-views')->assertForbidden();
        $this->actingAs($user)->getJson("/api/admin/ads/{$ad->id}/stats")->assertForbidden();
    }

    public function test_admin_ad_list_has_views_and_can_sort_by_them(): void
    {
        $today   = now(AdStatsService::TIMEZONE)->toDateString();
        $popular = $this->makeAd(null, ['title' => 'Popular']);
        $quiet   = $this->makeAd(null, ['title' => 'Quiet']);
        $this->stat($popular, $today, ['views' => 50]);
        $this->stat($quiet, $today, ['views' => 3]);
        $this->stat($quiet, now()->subDays(60)->toDateString(), ['views' => 7]);

        $response = $this->actingAs($this->admin())->getJson('/api/admin/top-ads?sort=views')->assertOk();

        $response->assertJsonPath('data.0.title', 'Popular')
            ->assertJsonPath('data.0.views_30d', 50)
            ->assertJsonPath('data.1.views_30d', 3)
            ->assertJsonPath('data.1.views_total', 10);
    }

    public function test_admin_ad_list_rejects_an_unknown_sort_order(): void
    {
        $this->actingAs($this->admin())->getJson('/api/admin/top-ads?sort=foo')
            ->assertStatus(422)
            ->assertJsonValidationErrors('sort');

        $this->actingAs($this->admin())->getJson('/api/admin/top-ads?sort=revenue')->assertOk();
    }

    public function test_stats_validation_messages_follow_the_language(): void
    {
        $owner = User::factory()->create();
        $ad    = $this->makeAd($owner);

        $this->actingAs($owner)->withHeader('Accept-Language', 'sr')->getJson("/api/ads/{$ad->id}/stats?days=15")
            ->assertStatus(422)
            ->assertJsonPath('errors.days.0', 'Izabrana vrednost za period nije ispravna.');

        $this->actingAs($owner)->withHeader('Accept-Language', 'en')->getJson("/api/ads/{$ad->id}/stats?days=15")
            ->assertStatus(422)
            ->assertJsonPath('errors.days.0', 'The selected period is invalid.');
    }

    public function test_admin_user_detail_ads_have_views(): void
    {
        $owner = User::factory()->create();
        $ad    = $this->makeAd($owner);
        $this->stat($ad, now(AdStatsService::TIMEZONE)->toDateString(), ['views' => 6]);

        $this->actingAs($this->admin())->getJson("/api/admin/users/{$owner->id}")
            ->assertOk()
            ->assertJsonPath('data.ads.0.views_30d', 6)
            ->assertJsonPath('data.ads.0.views_total', 6);
    }

    public function test_admin_overview_counts_views_and_clicks(): void
    {
        $ad = $this->makeAd();
        $this->stat($ad, now(AdStatsService::TIMEZONE)->toDateString(), ['views' => 4, 'phone_clicks' => 2, 'email_clicks' => 1]);
        $this->stat($ad, now()->subDays(100)->toDateString(), ['views' => 10]);

        $this->actingAs($this->admin())->getJson('/api/admin/overview')
            ->assertOk()
            ->assertJsonPath('data.views_total', 14)
            ->assertJsonPath('data.views_30d', 4)
            ->assertJsonPath('data.views_today', 4)
            ->assertJsonPath('data.phone_clicks_30d', 2)
            ->assertJsonPath('data.email_clicks_30d', 1);
    }

    // ─── Migration of the old per-event table ────────────────────────────

    public function test_migration_adds_up_old_events_by_serbian_day(): void
    {
        $migration = require database_path('migrations/2026_12_26_100000_replace_ad_events_with_ad_daily_stats.php');
        $hour = fn (int $ad, string $utcHour, int $views, int $phone = 0, int $email = 0) =>
            (object) ['ad_id' => $ad, 'hour' => $utcHour, 'views' => $views, 'phone_clicks' => $phone, 'email_clicks' => $email];

        $rows = $migration->dailyRows([
            $hour(1, '2027-01-10 22:00:00', 2),        // 23:00 in Belgrade (winter, UTC+1) → 10 Jan
            $hour(1, '2027-01-10 23:00:00', 3, 1),     // 00:00 in Belgrade → 11 Jan
            $hour(1, '2027-01-11 10:00:00', 1, 0, 1),  // → 11 Jan
            $hour(1, '2027-07-10 22:00:00', 4),        // 00:00 in Belgrade (summer, UTC+2) → 11 Jul
            $hour(2, '2027-01-10 23:00:00', 5),        // another ad, same day → its own row
        ]);

        $this->assertSame([
            ['ad_id' => 1, 'date' => '2027-01-10', 'views' => 2, 'phone_clicks' => 0, 'email_clicks' => 0],
            ['ad_id' => 1, 'date' => '2027-01-11', 'views' => 4, 'phone_clicks' => 1, 'email_clicks' => 1],
            ['ad_id' => 1, 'date' => '2027-07-11', 'views' => 4, 'phone_clicks' => 0, 'email_clicks' => 0],
            ['ad_id' => 2, 'date' => '2027-01-11', 'views' => 5, 'phone_clicks' => 0, 'email_clicks' => 0],
        ], $rows);
    }

    // ─── Cleanup ─────────────────────────────────────────────────────────

    public function test_prune_command_deletes_only_expired_database_cache_entries(): void
    {
        config(['cache.default' => 'database']);
        DB::table('cache')->insert([
            ['key' => 'old', 'value' => 'b:1;', 'expiration' => time() - 10],
            ['key' => 'new', 'value' => 'b:1;', 'expiration' => time() + 600],
        ]);

        $this->artisan('cache:prune-expired')->expectsOutput('Deleted 1 expired cache entries.')->assertSuccessful();

        $this->assertSame(['new'], DB::table('cache')->pluck('key')->all());
    }
}


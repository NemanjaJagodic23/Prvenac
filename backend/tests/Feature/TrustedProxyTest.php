<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\AdDailyStat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The visitor's IP behind a load balancer / CDN (TRUSTED_PROXIES, App\Http\Middleware\TrustProxies):
 * X-Forwarded-For counts only when the request comes from a trusted proxy.
 */
class TrustedProxyTest extends TestCase
{
    use RefreshDatabase;

    private const PROXY = '10.0.0.5';

    private function viewFrom(Ad $ad, string $remoteAddr, string $forwardedFor)
    {
        return $this->withServerVariables(['REMOTE_ADDR' => $remoteAddr])
            ->withHeader('X-Forwarded-For', $forwardedFor)
            ->postJson("/api/ads/{$ad->id}/track", ['event' => 'view'])
            ->assertOk();
    }

    public function test_visitors_behind_a_trusted_proxy_are_counted_separately(): void
    {
        config(['app.trusted_proxies' => ['10.0.0.0/8']]);
        $ad = $this->makeAd();

        $this->viewFrom($ad, self::PROXY, '203.0.113.5')->assertJsonPath('data.deduped', false);
        $this->viewFrom($ad, self::PROXY, '198.51.100.9')->assertJsonPath('data.deduped', false);
        $this->viewFrom($ad, self::PROXY, '203.0.113.5')->assertJsonPath('data.deduped', true);

        $this->assertSame(2, (int) AdDailyStat::sum('views'));
    }

    public function test_production_settings_count_two_visitors_behind_the_proxy(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['app.trusted_proxies' => [self::PROXY]]);
        $ad = $this->makeAd();

        // A CDN in front of the load balancer: the chain ends with the proxy's own address
        $this->viewFrom($ad, self::PROXY, '203.0.113.5, ' . self::PROXY)->assertJsonPath('data.deduped', false);
        $this->viewFrom($ad, self::PROXY, '198.51.100.9')->assertJsonPath('data.deduped', false);

        $this->assertSame(2, (int) AdDailyStat::sum('views'));
    }

    public function test_header_from_an_untrusted_address_is_ignored(): void
    {
        config(['app.trusted_proxies' => ['10.0.0.0/8']]);
        $ad = $this->makeAd();

        // Straight from the visitor (not via the proxy): a faked header does not make a new visitor
        $this->viewFrom($ad, '192.0.2.44', '203.0.113.5')->assertJsonPath('data.deduped', false);
        $this->viewFrom($ad, '192.0.2.44', '198.51.100.9')->assertJsonPath('data.deduped', true);

        $this->assertSame(1, (int) AdDailyStat::sum('views'));
    }

    public function test_no_proxy_is_trusted_by_default(): void
    {
        config(['app.trusted_proxies' => []]);
        $ad = $this->makeAd();

        $this->viewFrom($ad, self::PROXY, '203.0.113.5')->assertJsonPath('data.deduped', false);
        $this->viewFrom($ad, self::PROXY, '198.51.100.9')->assertJsonPath('data.deduped', true);
    }

    public function test_wildcard_is_ignored_in_production(): void
    {
        $this->app->detectEnvironment(fn () => 'production');
        config(['app.trusted_proxies' => ['*']]);
        $ad = $this->makeAd();

        $this->viewFrom($ad, '192.0.2.44', '203.0.113.5')->assertJsonPath('data.deduped', false);
        $this->viewFrom($ad, '192.0.2.44', '198.51.100.9')->assertJsonPath('data.deduped', true);
    }

    public function test_attempt_limit_is_per_real_visitor_behind_the_proxy(): void
    {
        config(['app.trusted_proxies' => [self::PROXY]]);
        $ad = $this->makeAd();

        // throttle:track allows 60 per minute per IP: one visitor uses them up, another still gets through
        for ($i = 0; $i < 60; $i++) {
            $this->viewFrom($ad, self::PROXY, '203.0.113.5');
        }
        $this->withServerVariables(['REMOTE_ADDR' => self::PROXY])
            ->withHeader('X-Forwarded-For', '203.0.113.5')
            ->postJson("/api/ads/{$ad->id}/track", ['event' => 'view'])
            ->assertStatus(429);

        $this->viewFrom($ad, self::PROXY, '198.51.100.9')->assertJsonPath('data.deduped', false);
    }

    public function test_trusted_proxies_setting_is_read_from_the_comma_separated_env_value(): void
    {
        // env() reads $_SERVER and $_ENV before getenv(), and .env (e.g. copied from .env.example in CI)
        // may already have put an empty TRUSTED_PROXIES there — set all three and restore them afterwards
        $value  = ' 10.0.0.0/8 , 172.16.0.0/12,,';
        $before = [$_SERVER['TRUSTED_PROXIES'] ?? null, $_ENV['TRUSTED_PROXIES'] ?? null, getenv('TRUSTED_PROXIES')];
        $_SERVER['TRUSTED_PROXIES'] = $_ENV['TRUSTED_PROXIES'] = $value;
        putenv("TRUSTED_PROXIES={$value}");
        try {
            $config = require config_path('app.php');
        } finally {
            [$server, $env, $getenv] = $before;
            if ($server === null) unset($_SERVER['TRUSTED_PROXIES']); else $_SERVER['TRUSTED_PROXIES'] = $server;
            if ($env === null) unset($_ENV['TRUSTED_PROXIES']); else $_ENV['TRUSTED_PROXIES'] = $env;
            putenv($getenv === false ? 'TRUSTED_PROXIES' : "TRUSTED_PROXIES={$getenv}");
        }

        $this->assertSame(['10.0.0.0/8', '172.16.0.0/12'], $config['trusted_proxies']);
    }
}

<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     *
     * @return void
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services: the rate limiters used by the API routes.
     *
     * @return void
     */
    public function boot(): void
    {
        // Each limiter has its own counter, so e.g. failed logins do not block password resets
        RateLimiter::for('login', fn (Request $request) => [
            // 5 attempts per minute for the same email from the same IP address
            Limit::perMinute(5)->by(Str::lower((string) $request->input('email')) . '|' . $request->ip()),
            // and at most 20 per minute from one IP address (guessing several accounts)
            Limit::perMinute(20)->by('ip:' . $request->ip()),
        ]);

        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(3)->by($request->ip()));

        RateLimiter::for('verification', fn (Request $request) => Limit::perMinute(6)->by($request->ip()));

        RateLimiter::for('geocode', fn (Request $request) => Limit::perMinute(20)->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('track', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
    }
}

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
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Svaki limiter ima svoj brojač, pa npr. neuspele prijave ne blokiraju reset lozinke
        RateLimiter::for('login', fn (Request $request) => [
            // 5 pokušaja u minuti za isti email sa iste IP adrese
            Limit::perMinute(5)->by(Str::lower((string) $request->input('email')) . '|' . $request->ip()),
            // i najviše 20 u minuti sa jedne IP adrese (pogađanje više naloga)
            Limit::perMinute(20)->by('ip:' . $request->ip()),
        ]);

        RateLimiter::for('register', fn (Request $request) => Limit::perMinute(5)->by($request->ip()));

        RateLimiter::for('password-reset', fn (Request $request) => Limit::perMinute(3)->by($request->ip()));

        RateLimiter::for('verification', fn (Request $request) => Limit::perMinute(6)->by($request->ip()));

        RateLimiter::for('geocode', fn (Request $request) => Limit::perMinute(20)->by($request->user()?->id ?: $request->ip()));

        RateLimiter::for('track', fn (Request $request) => Limit::perMinute(60)->by($request->ip()));
    }
}

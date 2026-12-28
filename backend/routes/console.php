<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Delete expired Sanctum tokens (expired more than 24 h ago)
Schedule::command('sanctum:prune-expired --hours=24')->daily();

// Delete expired database cache entries (e.g. the 30-minute "already viewed" keys of ad view counting)
Schedule::command('cache:prune-expired')->hourly();

<?php

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One row per ad per day with counters, instead of one row per view/click.
 * Existing events are added up into daily rows in Serbian time (map clicks are no longer tracked),
 * then ad_events is dropped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ad_daily_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ad_id')->constrained('ads')->cascadeOnDelete();
            $table->date('date');
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('phone_clicks')->default(0);
            $table->unsignedInteger('email_clicks')->default(0);

            // One row per ad per day; also the index for "this ad, last N days"
            $table->unique(['ad_id', 'date']);
            // Site-wide totals by day
            $table->index('date');
        });

        if (Schema::hasTable('ad_events')) {
            $hourly = DB::table('ad_events')
                ->whereIn('event_type', ['view', 'phone_click', 'email_click'])
                ->selectRaw("ad_id, DATE_FORMAT(created_at, '%Y-%m-%d %H:00:00') AS hour,
                    SUM(event_type = 'view') AS views,
                    SUM(event_type = 'phone_click') AS phone_clicks,
                    SUM(event_type = 'email_click') AS email_clicks")
                ->groupBy('ad_id', 'hour')
                ->cursor();

            foreach (array_chunk($this->dailyRows($hourly), 500) as $chunk) {
                DB::table('ad_daily_stats')->insert($chunk);
            }

            Schema::drop('ad_events');
        }
    }

    /**
     * Adds up hourly event counts into one row per ad per day, with days in Serbian time like
     * the live counters (AdStatsService::TIMEZONE; written out here so the migration does not depend
     * on app code that may change later). created_at is stored in UTC.
     *
     * Hours are grouped in SQL and converted here, not with CONVERT_TZ(): that needs the MySQL
     * time zone tables, which many servers do not have loaded (it then returns NULL). Serbia's
     * offset is always whole hours, so every UTC hour falls into exactly one Serbian day.
     *
     * @param  iterable<object{ad_id: int, hour: string, views: int, phone_clicks: int, email_clicks: int}>  $hourly
     * @return list<array{ad_id: int, date: string, views: int, phone_clicks: int, email_clicks: int}>
     */
    public function dailyRows(iterable $hourly): array
    {
        $days = [];
        foreach ($hourly as $row) {
            $date = CarbonImmutable::parse($row->hour, 'UTC')->setTimezone('Europe/Belgrade')->toDateString();
            $key  = $row->ad_id . '|' . $date;

            $days[$key] ??= ['ad_id' => (int) $row->ad_id, 'date' => $date, 'views' => 0, 'phone_clicks' => 0, 'email_clicks' => 0];
            $days[$key]['views']        += (int) $row->views;
            $days[$key]['phone_clicks'] += (int) $row->phone_clicks;
            $days[$key]['email_clicks'] += (int) $row->email_clicks;
        }

        return array_values($days);
    }

    /**
     * Brings back an empty ad_events table; the daily counters cannot be split back into single events.
     */
    public function down(): void
    {
        Schema::create('ad_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ad_id')->constrained('ads')->cascadeOnDelete();
            $table->enum('event_type', ['view', 'phone_click', 'email_click', 'map_click']);
            $table->string('ip_hash', 64)->nullable();
            $table->string('user_agent', 500)->nullable();
            $table->string('referer', 500)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->index(['ad_id', 'event_type', 'created_at']);
            $table->index(['event_type', 'created_at']);
        });

        Schema::dropIfExists('ad_daily_stats');
    }
};

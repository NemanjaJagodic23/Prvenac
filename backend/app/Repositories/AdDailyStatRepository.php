<?php

namespace App\Repositories;

use App\Models\AdDailyStat;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Database access for the daily view and click counters of ads.
 */
class AdDailyStatRepository
{
    /**
     * Adds 1 to the ad's counter for the day; creates the day's row if there is none.
     * One atomic query (INSERT … ON DUPLICATE KEY UPDATE), so concurrent requests are all counted.
     *
     * @param  int  $adId
     * @param  string  $column  one of AdDailyStat::COLUMNS
     * @param  CarbonInterface  $date
     * @return void
     */
    public function increment(int $adId, string $column, CarbonInterface $date): void
    {
        AdDailyStat::upsert(
            [['ad_id' => $adId, 'date' => $date->toDateString(), $column => 1]],
            ['ad_id', 'date'],
            [$column => DB::raw("{$column} + 1")],
        );
    }

    /**
     * Sum of each counter, for one ad or the whole site, optionally only from the given day on.
     *
     * @param  int|null  $adId  null = all ads
     * @param  CarbonInterface|null  $from
     * @return array{views: int, phone_clicks: int, email_clicks: int}
     */
    public function totals(?int $adId = null, ?CarbonInterface $from = null): array
    {
        $row = AdDailyStat::query()
            ->when($adId, fn ($q) => $q->where('ad_id', $adId))
            ->when($from, fn ($q) => $q->where('date', '>=', $from->toDateString()))
            ->selectRaw('COALESCE(SUM(views), 0) AS views, COALESCE(SUM(phone_clicks), 0) AS phone_clicks, COALESCE(SUM(email_clicks), 0) AS email_clicks')
            ->first();

        return [
            'views'        => (int) $row->views,
            'phone_clicks' => (int) $row->phone_clicks,
            'email_clicks' => (int) $row->email_clicks,
        ];
    }

    /**
     * Counters per day from the given day on, for one ad or summed over all ads.
     * Days without any row are not in the result.
     *
     * @param  int|null  $adId  null = all ads
     * @param  CarbonInterface  $from
     * @return Collection<string, object{date: string, views: int, phone_clicks: int, email_clicks: int}>  keyed by Y-m-d
     */
    public function byDay(?int $adId, CarbonInterface $from): Collection
    {
        return AdDailyStat::query()
            ->when($adId, fn ($q) => $q->where('ad_id', $adId))
            ->where('date', '>=', $from->toDateString())
            ->groupBy('date')
            ->selectRaw('date, SUM(views) AS views, SUM(phone_clicks) AS phone_clicks, SUM(email_clicks) AS email_clicks')
            ->toBase()
            ->get()
            ->keyBy(fn ($row) => substr((string) $row->date, 0, 10));
    }
}

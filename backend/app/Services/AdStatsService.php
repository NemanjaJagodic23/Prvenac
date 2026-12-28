<?php

namespace App\Services;

use App\Models\Ad;
use App\Models\AdDailyStat;
use App\Repositories\AdDailyStatRepository;
use App\Support\ServiceResult;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;

/**
 * Ad views and contact clicks: counting them (one counter row per ad per day) and the daily figures
 * for the owner's and the admin's charts. Nothing about the visitor is stored in the database.
 */
class AdStatsService
{
    /** Days are counted in Serbian time, so a view at 00:30 belongs to the new day. */
    public const TIMEZONE = 'Europe/Belgrade';

    /** Chart ranges in days; the first is the default. */
    public const RANGES = [30, 7, 90];

    /** The same visitor counts as one view of an ad within this many minutes. */
    private const VIEW_DEDUPE_MINUTES = 30;

    public function __construct(
        private readonly AdDailyStatRepository $stats,
    ) {
    }

    /**
     * Counts a view or a contact click for today. A repeated view of the same ad from the same IP
     * within 30 minutes is not counted; the IP is kept only as a hash in a cache key that expires then.
     * Clicks are always counted. Whether the ad is public is checked by TrackAdRequest.
     *
     * @param  Ad  $ad
     * @param  string  $event  a key of AdDailyStat::EVENT_COLUMNS
     * @param  string|null  $ip
     * @return array{deduped: bool}
     */
    public function track(Ad $ad, string $event, ?string $ip): array
    {
        if ($event === AdDailyStat::EVENT_VIEW) {
            $key = 'ad-view:' . $ad->id . ':' . AdDailyStat::hashIp($ip);

            // add() writes only if the key is not there yet — atomic, so two parallel requests count once
            if (!Cache::add($key, true, now()->addMinutes(self::VIEW_DEDUPE_MINUTES))) {
                return ['deduped' => true];
            }
        }

        $this->stats->increment($ad->id, AdDailyStat::EVENT_COLUMNS[$event], self::today());

        return ['deduped' => false];
    }

    /**
     * Views and clicks for every day of the range, ending today (days without visits have zeros),
     * for one ad or summed over the whole site.
     *
     * @param  Ad|null  $ad  null = all ads
     * @param  int|null  $days  one of RANGES; null = the default (30)
     * @return ServiceResult  data: list of {date, views, phone_clicks, email_clicks};
     *                        meta: {days, from, to, totals (in the range), all_time}
     */
    public function daily(?Ad $ad, ?int $days): ServiceResult
    {
        $days ??= self::RANGES[0];
        $today = self::today();
        $from  = $today->subDays($days - 1);
        $rows  = $this->stats->byDay($ad?->id, $from);

        $series = [];
        for ($day = $from; $day->lte($today); $day = $day->addDay()) {
            $row = $rows->get($day->toDateString());
            $series[] = [
                'date'         => $day->toDateString(),
                'views'        => (int) ($row->views ?? 0),
                'phone_clicks' => (int) ($row->phone_clicks ?? 0),
                'email_clicks' => (int) ($row->email_clicks ?? 0),
            ];
        }

        return new ServiceResult($series, meta: [
            'days'     => $days,
            'from'     => $from->toDateString(),
            'to'       => $today->toDateString(),
            'totals'   => $this->stats->totals($ad?->id, $from),
            'all_time' => $this->stats->totals($ad?->id),
        ]);
    }

    /**
     * Site-wide totals for the admin overview: views in total, in the last 30 days and today,
     * and contact clicks in the last 30 days.
     *
     * @return array{views_total: int, views_30d: int, views_today: int, phone_clicks_30d: int, email_clicks_30d: int}
     */
    public function siteTotals(): array
    {
        $month = $this->stats->totals(null, self::since(30));

        return [
            'views_total'      => $this->stats->totals()['views'],
            'views_30d'        => $month['views'],
            'views_today'      => $this->stats->totals(null, self::today())['views'],
            'phone_clicks_30d' => $month['phone_clicks'],
            'email_clicks_30d' => $month['email_clicks'],
        ];
    }

    /**
     * Today in Serbian time.
     *
     * @return CarbonImmutable
     */
    public static function today(): CarbonImmutable
    {
        return CarbonImmutable::now(self::TIMEZONE)->startOfDay();
    }

    /**
     * The first day of the last N days, today included (since(30) = today and the 29 days before).
     *
     * @param  int  $days
     * @return CarbonImmutable
     */
    public static function since(int $days): CarbonImmutable
    {
        return self::today()->subDays($days - 1);
    }
}

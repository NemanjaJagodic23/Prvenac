<?php

namespace App\Services;

use App\Exceptions\ServiceException;
use App\Models\Ad;
use App\Models\AdEvent;
use App\Repositories\AdEventRepository;
use App\Repositories\AdRepository;
use App\Support\AdPricing;
use App\Support\ServiceResult;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * What visitors see without logging in: the list, the map, a single ad, its calendar,
 * and the anonymous tracking of views and contact clicks.
 */
class PublicAdService
{
    public function __construct(
        private readonly AdRepository $ads,
        private readonly AdEventRepository $events,
        private readonly AdBookingService $bookings,
    ) {
    }

    /**
     * A public ad with the relations its page needs.
     *
     * @param  Ad  $ad
     * @return Ad
     *
     * @throws ServiceException  404 if the ad is not public
     */
    public function show(Ad $ad): Ad
    {
        $this->ensurePublic($ad);

        return $this->ads->loadForPublicPage($ad);
    }

    /**
     * Booked dates of a public ad in the month.
     *
     * @param  Ad  $ad
     * @param  string|null  $month  Y-m; the current month when empty
     * @return Collection<int, string>  dates as Y-m-d
     *
     * @throws ServiceException  404 if the ad is not public, 422 for an invalid month
     */
    public function calendar(Ad $ad, ?string $month): Collection
    {
        $this->ensurePublic($ad);

        return $this->bookings->bookedDates($ad, $month);
    }

    /**
     * One page of the public list.
     *
     * @param  array<string, mixed>  $query  query parameters: the filters (validated by PublicAdsRequest), page, per_page (1–50, default 12)
     * @return LengthAwarePaginator<int, Ad>  ads with media loaded and a price_summary attribute
     */
    public function page(array $query): LengthAwarePaginator
    {
        $perPage = min(50, max(1, (int) ($query['per_page'] ?? 12)));
        $page    = max(1, (int) ($query['page'] ?? 1));

        $ads     = $this->matching(self::filters($query));
        $pageAds = $ads->slice(($page - 1) * $perPage, $perPage)->values();
        $pageAds->load('media');

        return new LengthAwarePaginator($pageAds, $ads->count(), $perPage, $page);
    }

    /**
     * All venues matching the filters for the map. Bands are not locations, so they are
     * neither returned nor counted as "without coordinates".
     *
     * @param  array<string, mixed>  $query  query parameters with the filters (validated by PublicAdsRequest)
     * @return ServiceResult  data: located venues with images loaded; meta.without_coordinates
     */
    public function mapVenues(array $query): ServiceResult
    {
        $venues = $this->matching(self::filters($query))->where('type', 'venue')->values();
        $venues->load(['media' => fn ($q) => $q->where('type', 'image')]);

        $located = $venues->filter(fn (Ad $ad) => $ad->latitude !== null && $ad->longitude !== null)->values();

        return new ServiceResult($located, null, ['without_coordinates' => $venues->count() - $located->count()]);
    }

    /**
     * Records an anonymous event. The IP address is stored only as a hash.
     * Whether the ad is public is checked by TrackAdRequest.
     *
     * Anti-spam: the same view from the same IP for the same ad is not counted within 30 minutes
     * (phone/email clicks always are, every click signals intent).
     *
     * @param  Ad  $ad
     * @param  string  $event  one of AdEvent::TYPES
     * @param  string|null  $ip
     * @param  string|null  $userAgent
     * @param  string|null  $referer
     * @return array{deduped: bool}  deduped = true if it was a repeated view and was not recorded
     */
    public function track(Ad $ad, string $event, ?string $ip, ?string $userAgent, ?string $referer): array
    {
        $ipHash = AdEvent::hashIp($ip);

        if ($event === AdEvent::TYPE_VIEW
            && $this->events->existsSince($ad->id, $event, $ipHash, now()->subMinutes(30))) {
            return ['deduped' => true];
        }

        $this->events->create([
            'ad_id'      => $ad->id,
            'event_type' => $event,
            'ip_hash'    => $ipHash,
            'user_agent' => substr((string) $userAgent, 0, 500),
            'referer'    => substr((string) $referer, 0, 500),
            'created_at' => now(),
        ]);

        return ['deduped' => false];
    }

    /**
     * Shared check for public routes: the condition lives in Ad::isPubliclyVisible()
     * (approved, paid_until > now, owner not blocked).
     *
     * @param  Ad  $ad
     * @return void
     *
     * @throws ServiceException  404 if the ad is not public
     */
    private function ensurePublic(Ad $ad): void
    {
        if (!$ad->isPubliclyVisible()) {
            throw new ServiceException(__('The listing is not active.'), 404);
        }
    }

    /**
     * The public filters from the query parameters; empty values become null.
     *
     * @param  array<string, mixed>  $query
     * @return array{date: ?string, guests: ?int, max_price: ?float, price_type: ?string, event_type: ?string, city: ?string, type: ?string}
     */
    private static function filters(array $query): array
    {
        $value  = fn (string $key) => ($query[$key] ?? null) ?: null;
        $filled = fn (string $key) => isset($query[$key]) && trim((string) $query[$key]) !== '';

        return [
            'date'       => $value('date'),
            'guests'     => $filled('guests') ? (int) $query['guests'] : null,
            'max_price'  => $filled('max_price') ? (float) $query['max_price'] : null,
            'price_type' => $value('price_type'),
            'event_type' => $value('event_type'),
            'city'       => $value('city'),
            'type'       => $value('type'),
        ];
    }

    /**
     * Active ads matching the filters, sorted (sponsored first).
     * Each ad gets a price_summary attribute (AdPricing::summary for the given date and guest count).
     * The price filter runs in PHP, using the same function as the card price — see AdPricing.
     *
     * @param  array<string, mixed>  $f  output of filters()
     * @return Collection<int, Ad>
     */
    private function matching(array $f): Collection
    {
        $ads = $this->ads->publiclyVisibleMatching($f);

        foreach ($ads as $ad) {
            $ad->setAttribute('price_summary', AdPricing::summary($ad->pricingRules, $f['date'], $f['guests']));
        }

        if ($f['max_price'] !== null) {
            $ads = $ads->filter(fn (Ad $ad) =>
                AdPricing::withinBudget($ad->getAttribute('price_summary'), $f['max_price'], $f['price_type'])
            );
        }

        return $ads->values();
    }
}

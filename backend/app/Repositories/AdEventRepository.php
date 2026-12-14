<?php

namespace App\Repositories;

use App\Models\AdEvent;
use Carbon\CarbonInterface;

/**
 * Database access for tracked ad events (views, contact clicks).
 */
class AdEventRepository
{
    /**
     * Number of events of the type, optionally only since the given moment.
     *
     * @param  string  $type  one of AdEvent::TYPES
     * @param  CarbonInterface|null  $since
     * @return int
     */
    public function countOfType(string $type, ?CarbonInterface $since = null): int
    {
        return AdEvent::where('event_type', $type)
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->count();
    }

    /**
     * Whether the same event from the same IP hash was recorded for the ad since the given moment.
     *
     * @param  int  $adId
     * @param  string  $type
     * @param  string|null  $ipHash
     * @param  CarbonInterface  $since
     * @return bool
     */
    public function existsSince(int $adId, string $type, ?string $ipHash, CarbonInterface $since): bool
    {
        return AdEvent::where('ad_id', $adId)
            ->where('event_type', $type)
            ->where('ip_hash', $ipHash)
            ->where('created_at', '>=', $since)
            ->exists();
    }

    /**
     * Records an event.
     *
     * @param  array{ad_id: int, event_type: string, ip_hash: ?string, user_agent: string, referer: string, created_at: CarbonInterface}  $data
     * @return AdEvent
     */
    public function create(array $data): AdEvent
    {
        return AdEvent::create($data);
    }
}

<?php

namespace App\Repositories;

use App\Models\Ad;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Database access for ads and their pricing rules.
 */
class AdRepository
{
    /**
     * The user's ads, newest first, with media, pricing rules and the sums of the daily counters
     * (views, phone and email clicks) since the given day and in total.
     *
     * @param  User  $user
     * @param  CarbonInterface  $since  first day of the "recent" sums (views_30d …)
     * @return Collection<int, Ad>
     */
    public function forOwnerWithStats(User $user, CarbonInterface $since): Collection
    {
        return $this->withStatSums($user->ads()->with(['media', 'pricingRules']), $since, clicks: true)
            ->latest()
            ->get();
    }

    /**
     * Adds the sums of the daily counters to an ad query: views_30d and views_total,
     * and with clicks also phone_30d, email_30d, phone_total and email_total
     * (null when the ad has no counters yet).
     *
     * @template TQuery of \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Eloquent\Relations\HasMany
     * @param  TQuery  $query
     * @param  CarbonInterface  $since  first day of the "_30d" sums
     * @param  bool  $clicks
     * @return TQuery
     */
    private function withStatSums($query, CarbonInterface $since, bool $clicks = false)
    {
        $recent = fn ($q) => $q->where('date', '>=', $since->toDateString());

        $query->withSum(['dailyStats as views_30d' => $recent], 'views')
            ->withSum('dailyStats as views_total', 'views');

        if ($clicks) {
            $query->withSum(['dailyStats as phone_30d' => $recent], 'phone_clicks')
                ->withSum(['dailyStats as email_30d' => $recent], 'email_clicks')
                ->withSum('dailyStats as phone_total', 'phone_clicks')
                ->withSum('dailyStats as email_total', 'email_clicks');
        }

        return $query;
    }

    /**
     * Creates an ad owned by the user.
     *
     * @param  User  $user
     * @param  array<string, mixed>  $data
     * @return Ad
     */
    public function createForUser(User $user, array $data): Ad
    {
        return $user->ads()->create($data);
    }

    /**
     * Saves the ad's changed attributes.
     *
     * @param  Ad  $ad
     * @return void
     */
    public function save(Ad $ad): void
    {
        $ad->save();
    }

    /**
     * Deletes the ad (AdObserver removes its files).
     *
     * @param  Ad  $ad
     * @return void
     */
    public function delete(Ad $ad): void
    {
        $ad->delete();
    }

    /**
     * Loads the relations the owner's view needs.
     *
     * @param  Ad  $ad
     * @return Ad
     */
    public function loadForOwner(Ad $ad): Ad
    {
        return $ad->load(['media', 'pricingRules']);
    }

    /**
     * Reloads the ad from the database with the relations the owner's view needs.
     *
     * @param  Ad  $ad
     * @return Ad
     */
    public function freshForOwner(Ad $ad): Ad
    {
        return $ad->fresh(['media', 'pricingRules']);
    }

    /**
     * Loads the relations the public ad page needs.
     *
     * @param  Ad  $ad
     * @return Ad
     */
    public function loadForPublicPage(Ad $ad): Ad
    {
        return $ad->load(['user:id,name', 'media', 'pricingRules']);
    }

    /**
     * Runs the callback in a transaction with the ad row locked (SELECT ... FOR UPDATE),
     * so parallel requests for the same ad run one after the other.
     *
     * @template T
     * @param  Ad  $ad
     * @param  callable(Ad): T  $callback  receives the locked, freshly read ad
     * @return T
     */
    public function withLock(Ad $ad, callable $callback): mixed
    {
        return DB::transaction(function () use ($ad, $callback) {
            $locked = Ad::whereKey($ad->id)->lockForUpdate()->first();

            return $callback($locked);
        });
    }

    /**
     * Replaces all pricing rules of the ad.
     *
     * @param  Ad  $ad
     * @param  list<array<string, mixed>>  $rows  rows in the database format
     * @return void
     */
    public function replacePricingRules(Ad $ad, array $rows): void
    {
        $ad->pricingRules()->delete();

        foreach ($rows as $row) {
            $ad->pricingRules()->create($row);
        }
    }

    /**
     * Publicly visible ads matching the filters, sponsored first, then by paid_until.
     * The price filter is not applied here (see PublicAdService).
     *
     * @param  array{date: ?string, guests: ?int, event_type: ?string, city: ?string, type: ?string}  $f
     * @return Collection<int, Ad>  with pricing rules loaded
     */
    public function publiclyVisibleMatching(array $f): Collection
    {
        $query = Ad::with('pricingRules')->publiclyVisible();

        // Date filter — exclude venues booked on that date
        if ($f['date']) {
            $query->whereDoesntHave('bookings', fn ($q) => $q->where('date', $f['date']));
        }

        // Guest count filter — capacity must be enough AND the guest count >= the venue minimum
        if ($f['guests']) {
            $query->where(fn ($q) => $q->whereNull('capacity')->orWhere('capacity', '>=', $f['guests']));
            $query->where(fn ($q) => $q->whereNull('min_guests')->orWhere('min_guests', '<=', $f['guests']));
        }

        if ($f['event_type']) {
            $query->whereJsonContains('event_types', $f['event_type']);
        }

        if ($f['city']) {
            $query->where('location', $f['city']);
        }

        if ($f['type'] && in_array($f['type'], array_keys(Ad::TYPES), true)) {
            $query->where('type', $f['type']);
        }

        return $query
            ->orderByRaw('CASE WHEN sponsored_until IS NOT NULL AND sponsored_until > ? THEN 0 ELSE 1 END', [now()])
            ->latest('paid_until')
            ->get();
    }

    /**
     * Number of all ads.
     *
     * @return int
     */
    public function count(): int
    {
        return Ad::count();
    }

    /**
     * Number of ads with the given moderation status.
     *
     * @param  string  $status
     * @return int
     */
    public function countByStatus(string $status): int
    {
        return Ad::where('status', $status)->count();
    }

    /**
     * Number of publicly visible ads (same condition as the public list).
     *
     * @return int
     */
    public function countPubliclyVisible(): int
    {
        return Ad::publiclyVisible()->count();
    }

    /**
     * Number of publicly visible ads with running sponsorship.
     *
     * @return int
     */
    public function countPubliclySponsored(): int
    {
        return Ad::publiclySponsored()->count();
    }

    /**
     * Number of ads per city, most first.
     *
     * @return Collection<int, Ad>  rows with city and count
     */
    public function countByCity(): Collection
    {
        return Ad::select('location as city', DB::raw('count(*) as count'))
            ->whereNotNull('location')
            ->groupBy('location')
            ->orderByDesc('count')
            ->get();
    }

    /**
     * Number of ads that list the given event type.
     *
     * @param  string  $eventType  key of Ad::EVENT_TYPES
     * @return int
     */
    public function countWithEventType(string $eventType): int
    {
        return Ad::whereJsonContains('event_types', $eventType)->count();
    }

    /**
     * Ads for the admin panel with owner, revenue, payment count and views (since the given day and in total),
     * sorted by revenue or by views.
     *
     * @param  array{search: string, city: ?string, type: ?string, status: ?string, sort: string, since: CarbonInterface}  $f
     *         sort: revenue | views (views since the given day)
     * @param  int  $perPage
     * @return LengthAwarePaginator
     */
    public function paginateForAdmin(array $f, int $perPage): LengthAwarePaginator
    {
        $query = $this->withStatSums(Ad::with('user:id,name,blocked_at'), $f['since'])
            ->withSum('payments as revenue', 'amount')
            ->withCount(['payments as payments_count']);

        if ($f['search'] !== '') {
            $query->where('title', 'LIKE', "%{$f['search']}%");
        }
        if ($f['city']) {
            $query->where('location', $f['city']);
        }
        if ($f['type'] && in_array($f['type'], array_keys(Ad::TYPES), true)) {
            $query->where('type', $f['type']);
        }
        // "Active" = publicly visible, same condition as the public list
        if ($f['status'] === 'active')    $query->publiclyVisible();
        if ($f['status'] === 'inactive')  $query->whereNotIn('id', Ad::publiclyVisible()->select('ads.id'));
        if ($f['status'] === 'sponsored') $query->publiclySponsored();

        return $query->orderByDesc($f['sort'] === 'views' ? 'views_30d' : 'revenue')
            ->orderByDesc('id')
            ->paginate($perPage);
    }

    /**
     * Ads for the moderation queue: pending first, then rejected, then approved; newest first.
     *
     * @param  array{status: ?string, search: string, type: ?string}  $f  status null = all
     * @param  int  $perPage
     * @return LengthAwarePaginator
     */
    public function paginateForModeration(array $f, int $perPage): LengthAwarePaginator
    {
        $query = Ad::with(['user:id,name,email', 'media', 'pricingRules']);

        if ($f['status']) {
            $query->where('status', $f['status']);
        }
        if ($f['search'] !== '') {
            $search = $f['search'];
            $query->where(fn ($q) =>
                $q->where('title', 'LIKE', "%{$search}%")
                  ->orWhere('location', 'LIKE', "%{$search}%")
                  ->orWhereHas('user', fn ($q2) =>
                      $q2->where('name', 'LIKE', "%{$search}%")->orWhere('email', 'LIKE', "%{$search}%")
                  )
            );
        }
        if ($f['type'] && in_array($f['type'], array_keys(Ad::TYPES), true)) {
            $query->where('type', $f['type']);
        }

        return $query
            ->orderByRaw("FIELD(status, 'pending', 'rejected', 'approved')")
            ->latest()
            ->paginate($perPage);
    }

    /**
     * IDs of all ads (for the storage cleanup).
     *
     * @return list<int>
     */
    public function allIds(): array
    {
        return Ad::pluck('id')->all();
    }
}

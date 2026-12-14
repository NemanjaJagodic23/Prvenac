<?php

namespace App\Services;

use App\Models\Ad;
use App\Models\AdEvent;
use App\Models\User;
use App\Repositories\AdEventRepository;
use App\Repositories\AdRepository;
use App\Repositories\PaymentRepository;
use App\Repositories\UserRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;

/**
 * Figures and lists for the admin panel.
 */
class AdminStatsService
{
    public function __construct(
        private readonly AdRepository $ads,
        private readonly UserRepository $users,
        private readonly PaymentRepository $payments,
        private readonly AdEventRepository $events,
    ) {
    }

    /**
     * Totals for the dashboard: users, ads, revenue and traffic.
     *
     * @return array<string, int|float>
     */
    public function overview(): array
    {
        $sinceMonth = now()->subDays(30);

        return [
            'users_count'         => $this->users->count(),
            'admins_count'        => $this->users->countAdmins(),
            'ads_count'           => $this->ads->count(),
            // Same condition as the public list (Ad::publiclyVisible)
            'active_ads_count'    => $this->ads->countPubliclyVisible(),
            'sponsored_ads_count' => $this->ads->countPubliclySponsored(),
            'payments_count'      => $this->payments->count(),
            'total_revenue'       => round($this->payments->sumAmount(), 2),
            'month_revenue'       => round($this->payments->sumAmount($sinceMonth), 2),
            'year_revenue'        => round($this->payments->sumAmount(now()->subYear()), 2),

            // Traffic analytics
            'views_total'      => $this->events->countOfType(AdEvent::TYPE_VIEW),
            'views_30d'        => $this->events->countOfType(AdEvent::TYPE_VIEW, $sinceMonth),
            'views_today'      => $this->events->countOfType(AdEvent::TYPE_VIEW, now()->startOfDay()),
            'phone_clicks_30d' => $this->events->countOfType(AdEvent::TYPE_PHONE_CLICK, $sinceMonth),
            'email_clicks_30d' => $this->events->countOfType(AdEvent::TYPE_EMAIL_CLICK, $sinceMonth),
        ];
    }

    /**
     * Number of ads per city, most first.
     *
     * @return Collection<int, Ad>  rows with city and count
     */
    public function adsByCity(): Collection
    {
        return $this->ads->countByCity();
    }

    /**
     * Number of ads per event type, most first.
     *
     * @return list<array{key: string, label: string, count: int}>
     */
    public function adsByEventType(): array
    {
        $result = [];
        foreach (Ad::EVENT_TYPES as $key => $label) {
            $result[] = [
                'key'   => $key,
                'label' => __($label),
                'count' => $this->ads->countWithEventType($key),
            ];
        }
        usort($result, fn ($a, $b) => $b['count'] <=> $a['count']);

        return $result;
    }

    /**
     * Users sorted by total spent.
     *
     * @param  array<string, mixed>  $query  search, role (admin|user), per_page (5–100, default 20)
     * @return LengthAwarePaginator  users with ads_count, payments_count and total_spent
     */
    public function topUsers(array $query): LengthAwarePaginator
    {
        return $this->users->paginateBySpending([
            'search' => self::search($query),
            'role'   => ($query['role'] ?? null) ?: null,
        ], self::perPage($query, 5, 100, 20));
    }

    /**
     * Ads sorted by revenue.
     *
     * @param  array<string, mixed>  $query  search, city, type, status (active|inactive|sponsored), per_page (5–100, default 20)
     * @return LengthAwarePaginator  ads with owner, revenue and payments_count
     */
    public function topAds(array $query): LengthAwarePaginator
    {
        return $this->ads->paginateByRevenue([
            'search' => self::search($query),
            'city'   => ($query['city'] ?? null) ?: null,
            'type'   => ($query['type'] ?? null) ?: null,
            'status' => ($query['status'] ?? null) ?: null,
        ], self::perPage($query, 5, 100, 20));
    }

    /**
     * Payments, newest first.
     *
     * @param  array<string, mixed>  $query  date_from, date_to (Y-m-d), plan, sponsored ("1"), search, per_page (10–100, default 25)
     * @return LengthAwarePaginator  payments with user and ad
     */
    public function payments(array $query): LengthAwarePaginator
    {
        return $this->payments->paginateLatest([
            'date_from' => ($query['date_from'] ?? null) ?: null,
            'date_to'   => ($query['date_to'] ?? null) ?: null,
            'plan'      => ($query['plan'] ?? null) ?: null,
            'sponsored' => ($query['sponsored'] ?? null) === '1',
            'search'    => self::search($query),
        ], self::perPage($query, 10, 100, 25));
    }

    /**
     * The user with all their ads and payments loaded.
     *
     * @param  User  $user
     * @return User
     */
    public function userDetail(User $user): User
    {
        return $this->users->loadAdsAndPayments($user);
    }

    /**
     * Revenue and payment count for the last 12 months, including the current one —
     * every month is in the result (0 if there was no revenue).
     *
     * @return list<array{month: string, revenue: float, count: int, revenue_venue: float, revenue_band: float, count_venue: int, count_band: int}>
     */
    public function monthlyRevenue(): array
    {
        $start = now()->startOfMonth()->subMonths(11);
        $rows  = $this->payments->monthlyTotalsSince($start);

        $months = [];
        for ($m = $start->copy(); $m->lte(now()); $m->addMonth()) {
            $key = $m->format('Y-m');
            $row = $rows->get($key);
            $months[] = [
                'month'         => $key,
                'revenue'       => round((float) ($row->revenue ?? 0), 2),
                'count'         => (int) ($row->count ?? 0),
                'revenue_venue' => round((float) ($row->revenue_venue ?? 0), 2),
                'revenue_band'  => round((float) ($row->revenue_band ?? 0), 2),
                'count_venue'   => (int) ($row->count_venue ?? 0),
                'count_band'    => (int) ($row->count_band ?? 0),
            ];
        }

        return $months;
    }

    /**
     * The trimmed search text from the query parameters.
     *
     * @param  array<string, mixed>  $query
     * @return string
     */
    private static function search(array $query): string
    {
        return trim((string) ($query['search'] ?? ''));
    }

    /**
     * The per_page query parameter, limited to [min, max].
     *
     * @param  array<string, mixed>  $query
     * @param  int  $min
     * @param  int  $max
     * @param  int  $default
     * @return int
     */
    private static function perPage(array $query, int $min, int $max, int $default): int
    {
        return min($max, max($min, (int) ($query['per_page'] ?? $default)));
    }
}

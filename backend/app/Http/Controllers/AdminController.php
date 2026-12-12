<?php

namespace App\Http\Controllers;

use App\Models\Ad;
use App\Models\AdEvent;
use App\Models\Payment;
use App\Models\User;
use App\Notifications\AdApproved;
use App\Notifications\AdRejected;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    /**
     * GET /api/admin/overview — totals for the dashboard: users, ads, revenue and traffic.
     *
     * @return JsonResponse
     */
    public function overview(): JsonResponse
    {
        $sinceMonth = now()->subDays(30);

        return response()->json([
            'users_count'         => User::count(),
            'admins_count'        => User::where('is_admin', true)->count(),
            'ads_count'           => Ad::count(),
            // Same condition as the public list (Ad::publiclyVisible)
            'active_ads_count'    => Ad::publiclyVisible()->count(),
            'sponsored_ads_count' => Ad::publiclySponsored()->count(),
            'payments_count'      => Payment::count(),
            'total_revenue'       => round((float) Payment::sum('amount'), 2),
            'month_revenue'       => round((float) Payment::where('paid_at', '>=', $sinceMonth)->sum('amount'), 2),
            'year_revenue'        => round((float) Payment::where('paid_at', '>=', now()->subYear())->sum('amount'), 2),

            // Traffic analytics
            'views_total'    => AdEvent::where('event_type', AdEvent::TYPE_VIEW)->count(),
            'views_30d'      => AdEvent::where('event_type', AdEvent::TYPE_VIEW)->where('created_at', '>=', $sinceMonth)->count(),
            'views_today'    => AdEvent::where('event_type', AdEvent::TYPE_VIEW)->where('created_at', '>=', now()->startOfDay())->count(),
            'phone_clicks_30d' => AdEvent::where('event_type', AdEvent::TYPE_PHONE_CLICK)->where('created_at', '>=', $sinceMonth)->count(),
            'email_clicks_30d' => AdEvent::where('event_type', AdEvent::TYPE_EMAIL_CLICK)->where('created_at', '>=', $sinceMonth)->count(),
        ]);
    }

    /**
     * GET /api/admin/by-city — number of ads per city, most first.
     *
     * @return JsonResponse  { cities: list<{ city, count }> }
     */
    public function byCity(): JsonResponse
    {
        return response()->json([
            'cities' => Ad::select('location as city', DB::raw('count(*) as count'))
                ->whereNotNull('location')
                ->groupBy('location')
                ->orderByDesc('count')
                ->get(),
        ]);
    }

    /**
     * GET /api/admin/by-event-type — number of ads per event type, most first.
     *
     * @return JsonResponse  { types: list<{ key, label, count }> }
     */
    public function byEventType(): JsonResponse
    {
        $types = Ad::EVENT_TYPES;
        $result = [];
        foreach ($types as $key => $label) {
            $result[] = [
                'key'   => $key,
                'label' => __($label),
                'count' => Ad::whereJsonContains('event_types', $key)->count(),
            ];
        }
        usort($result, fn($a, $b) => $b['count'] <=> $a['count']);
        return response()->json(['types' => $result]);
    }

    /**
     * GET /api/admin/top-users — users sorted by total spent, with search and role filter.
     *
     * @param  Request  $request  search, role (admin|user), per_page (5–100, default 20)
     * @return JsonResponse  { users, meta }
     */
    public function topUsers(Request $request): JsonResponse
    {
        $perPage = min(100, max(5, (int) $request->query('per_page', 20)));

        $query = User::withCount('ads')
            ->withSum('payments as total_spent', 'amount')
            ->withCount(['payments as payments_count']);

        if ($search = trim($request->query('search', ''))) {
            $query->where(fn($q) =>
                $q->where('name', 'LIKE', "%{$search}%")
                  ->orWhere('email', 'LIKE', "%{$search}%")
            );
        }
        if ($role = $request->query('role')) {
            if ($role === 'admin') $query->where('is_admin', true);
            if ($role === 'user')  $query->where('is_admin', false);
        }

        $paginated = $query->orderByDesc('total_spent')->paginate($perPage);

        return response()->json([
            'users' => collect($paginated->items())->map(fn($u) => [
                'id'             => $u->id,
                'name'           => $u->name,
                'email'          => $u->email,
                'is_admin'       => $u->is_admin,
                'is_blocked'     => $u->blocked_at !== null,
                'ads_count'      => $u->ads_count,
                'payments_count' => $u->payments_count,
                'total_spent'    => round((float) ($u->total_spent ?? 0), 2),
                'created_at'     => $u->created_at,
            ]),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
                'per_page'     => $paginated->perPage(),
                'total'        => $paginated->total(),
            ],
        ]);
    }

    /**
     * GET /api/admin/top-ads — ads sorted by revenue, with search and filters.
     *
     * @param  Request  $request  search, city, type, status (active|inactive|sponsored), per_page (5–100, default 20)
     * @return JsonResponse  { ads, meta }
     */
    public function topAds(Request $request): JsonResponse
    {
        $perPage = min(100, max(5, (int) $request->query('per_page', 20)));

        $query = Ad::with('user:id,name,blocked_at')
            ->withSum('payments as revenue', 'amount')
            ->withCount(['payments as payments_count']);

        if ($search = trim($request->query('search', ''))) {
            $query->where('title', 'LIKE', "%{$search}%");
        }
        if ($city = $request->query('city')) {
            $query->where('location', $city);
        }
        if ($type = $request->query('type')) {
            if (in_array($type, array_keys(Ad::TYPES), true)) {
                $query->where('type', $type);
            }
        }
        if ($status = $request->query('status')) {
            // "Active" = publicly visible, same condition as the public list
            if ($status === 'active')     $query->publiclyVisible();
            if ($status === 'inactive')   $query->whereNotIn('id', Ad::publiclyVisible()->select('ads.id'));
            if ($status === 'sponsored')  $query->publiclySponsored();
        }

        $paginated = $query->orderByDesc('revenue')->paginate($perPage);

        return response()->json([
            'ads' => collect($paginated->items())->map(fn($a) => [
                'id'             => $a->id,
                'type'           => $a->type,
                'title'          => $a->title,
                'location'       => $a->location,
                'owner'          => $a->user?->name,
                'is_sponsored'   => $a->isPubliclyVisible() && $a->isSponsored(),
                'is_active'      => $a->isPubliclyVisible(),
                'payments_count' => $a->payments_count,
                'revenue'        => round((float) ($a->revenue ?? 0), 2),
            ]),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
                'per_page'     => $paginated->perPage(),
                'total'        => $paginated->total(),
            ],
        ]);
    }

    /**
     * GET /api/admin/payments — payments, newest first, with filters.
     *
     * @param  Request  $request  date_from, date_to (Y-m-d), plan, sponsored (1), search, per_page (10–100, default 25)
     * @return JsonResponse  { payments, meta }
     */
    public function recentPayments(Request $request): JsonResponse
    {
        $perPage = min(100, max(10, (int) $request->query('per_page', 25)));

        $query = Payment::with(['user:id,name,email', 'ad:id,title']);

        if ($from = $request->query('date_from')) {
            $query->where('paid_at', '>=', $from . ' 00:00:00');
        }
        if ($to = $request->query('date_to')) {
            $query->where('paid_at', '<=', $to . ' 23:59:59');
        }
        if ($plan = $request->query('plan')) {
            $query->where('plan', $plan);
        }
        if ($request->query('sponsored') === '1') {
            $query->where('sponsored', true);
        }
        if ($search = trim($request->query('search', ''))) {
            $query->where(fn($q) =>
                $q->whereHas('user', fn($q2) =>
                    $q2->where('name', 'LIKE', "%{$search}%")->orWhere('email', 'LIKE', "%{$search}%")
                )->orWhereHas('ad', fn($q2) => $q2->where('title', 'LIKE', "%{$search}%"))
            );
        }

        $paginated = $query->latest('paid_at')->paginate($perPage);

        return response()->json([
            'payments' => collect($paginated->items())->map(fn($p) => [
                'id'        => $p->id,
                'user'      => $p->user ? ['id' => $p->user->id, 'name' => $p->user->name, 'email' => $p->user->email] : null,
                'ad'        => $p->ad   ? ['id' => $p->ad->id,   'title' => $p->ad->title] : null,
                'plan'      => $p->plan,
                'amount'    => round((float) $p->amount, 2),
                'sponsored' => $p->sponsored,
                'paid_at'   => $p->paid_at,
            ]),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
                'total'        => $paginated->total(),
            ],
        ]);
    }

    /**
     * GET /api/admin/users/{user} — a user's details with all their ads and payments.
     *
     * @param  User  $user
     * @return JsonResponse  { user }
     */
    public function userDetail(User $user): JsonResponse
    {
        $user->load([
            'ads' => function ($q) {
                $q->withSum('payments as revenue', 'amount')
                  ->withCount('payments')
                  ->latest();
            },
            'payments' => function ($q) {
                $q->with('ad:id,title')->latest('paid_at');
            },
        ]);

        return response()->json([
            'user' => [
                'id'             => $user->id,
                'name'           => $user->name,
                'email'          => $user->email,
                'is_admin'       => $user->is_admin,
                'blocked_at'     => $user->blocked_at,
                'created_at'     => $user->created_at,
                'total_spent'    => round((float) $user->payments->sum('amount'), 2),
                'payments_count' => $user->payments->count(),
                'ads'            => $user->ads->map(fn($a) => [
                    'id'             => $a->id,
                    'title'          => $a->title,
                    'location'       => $a->location,
                    // status: pending → "Na čekanju", rejected → "Odbijen",
                    // approved → "Aktivan" / "Istekao" depending on paid_until (is_active)
                    'status'         => $a->status,
                    'is_active'      => $a->status === Ad::STATUS_APPROVED && $a->isActive(),
                    'is_sponsored'   => $a->status === Ad::STATUS_APPROVED && $a->isActive() && $a->isSponsored(),
                    'paid_until'     => $a->paid_until,
                    'sponsored_until'=> $a->sponsored_until,
                    'created_at'     => $a->created_at,
                    'payments_count' => $a->payments_count,
                    'revenue'        => round((float) ($a->revenue ?? 0), 2),
                ]),
                'payments'       => $user->payments->map(fn($p) => [
                    'id'        => $p->id,
                    'ad'        => $p->ad ? ['id' => $p->ad->id, 'title' => $p->ad->title] : null,
                    'plan'      => $p->plan,
                    'amount'    => round((float) $p->amount, 2),
                    'sponsored' => $p->sponsored,
                    'paid_at'   => $p->paid_at,
                ]),
            ],
        ]);
    }

    /**
     * GET /api/admin/moderation — ads awaiting moderation (+ filters/pagination).
     *
     * @param  Request  $request  status (default pending), search, type, per_page (5–100, default 20)
     * @return JsonResponse  { ads, meta, counts: { pending, approved, rejected } }
     */
    public function moderationQueue(Request $request): JsonResponse
    {
        $perPage = min(100, max(5, (int) $request->query('per_page', 20)));
        $status  = $request->query('status', Ad::STATUS_PENDING);

        $query = Ad::with(['user:id,name,email', 'media', 'pricingRules']);

        if (in_array($status, array_keys(Ad::STATUSES), true)) {
            $query->where('status', $status);
        }

        if ($search = trim($request->query('search', ''))) {
            $query->where(fn($q) =>
                $q->where('title', 'LIKE', "%{$search}%")
                  ->orWhere('location', 'LIKE', "%{$search}%")
                  ->orWhereHas('user', fn($q2) =>
                      $q2->where('name', 'LIKE', "%{$search}%")->orWhere('email', 'LIKE', "%{$search}%")
                  )
            );
        }
        if ($type = $request->query('type')) {
            if (in_array($type, array_keys(Ad::TYPES), true)) {
                $query->where('type', $type);
            }
        }

        $paginated = $query
            ->orderByRaw("FIELD(status, 'pending', 'rejected', 'approved')")
            ->latest()
            ->paginate($perPage);

        return response()->json([
            'ads' => collect($paginated->items())->map(fn($a) => [
                'id'              => $a->id,
                'type'            => $a->type,
                'status'          => $a->status,
                'title'           => $a->title,
                'content'         => $a->content,
                'location'        => $a->location,
                'address'         => $a->address,
                'latitude'        => $a->latitude,
                'longitude'       => $a->longitude,
                'capacity'        => $a->capacity,
                'min_guests'      => $a->min_guests,
                'event_types'     => $a->event_types,
                'amenities'       => $a->amenities,
                'contact_name'    => $a->contact_name,
                'contact_phone'   => $a->contact_phone,
                'contact_email'   => $a->contact_email,
                'rejection_reason'=> $a->rejection_reason,
                'moderated_at'    => $a->moderated_at,
                // Payment — so the moderator can see whether the ad is already paid/sponsored
                'paid_until'      => $a->paid_until,
                'sponsored_until' => $a->sponsored_until,
                'is_paid'         => $a->isActive(),
                'is_sponsored'    => $a->isActive() && $a->isSponsored(),
                'created_at'      => $a->created_at,
                'owner'           => $a->user ? [
                    'id'    => $a->user->id,
                    'name'  => $a->user->name,
                    'email' => $a->user->email,
                ] : null,
                'media'           => $a->media->map(fn($m) => [
                    'id'   => $m->id,
                    'type' => $m->type,
                    'url'  => $m->url,
                ]),
                'pricing_rules_count' => $a->pricingRules->count(),
            ]),
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
                'per_page'     => $paginated->perPage(),
                'total'        => $paginated->total(),
            ],
            'counts' => [
                'pending'  => Ad::where('status', Ad::STATUS_PENDING)->count(),
                'approved' => Ad::where('status', Ad::STATUS_APPROVED)->count(),
                'rejected' => Ad::where('status', Ad::STATUS_REJECTED)->count(),
            ],
        ]);
    }

    /**
     * POST /api/admin/ads/{ad}/approve — approves an ad, gives back paid time lost while it
     * waited for moderation, and emails the owner if the status changed.
     *
     * @param  Request  $request
     * @param  Ad  $ad
     * @return JsonResponse  { message, ad: { id, status } }
     */
    public function approveAd(Request $request, Ad $ad): JsonResponse
    {
        $wasApproved = $ad->status === Ad::STATUS_APPROVED;

        $ad->forceFill([
            'status'           => Ad::STATUS_APPROVED,
            'rejection_reason' => null,
            'moderated_at'     => now(),
            'moderated_by'     => $request->user()->id,
        ]);
        // Give back the paid time lost while an edited active ad was waiting for approval
        $ad->resumeAfterModeration();
        $ad->save();

        // Email the owner only when the status actually changes (not on a repeated click)
        if (!$wasApproved) {
            $ad->user?->notify(new AdApproved($ad));
        }

        return response()->json(['message' => __('The listing has been approved.'), 'ad' => ['id' => $ad->id, 'status' => $ad->status]]);
    }

    /**
     * POST /api/admin/ads/{ad}/reject — rejects an ad and emails the owner the reason.
     *
     * @param  Request  $request  reason (required, max 1000 characters)
     * @param  Ad  $ad
     * @return JsonResponse  { message, ad: { id, status } }
     *
     * @throws \Illuminate\Validation\ValidationException  missing reason
     */
    public function rejectAd(Request $request, Ad $ad): JsonResponse
    {
        $request->validate([
            'reason' => 'required|string|max:1000',
        ], [
            'reason.required' => __('A rejection reason is required.'),
        ], [
            'reason' => 'razlog odbijanja',
        ]);

        $ad->update([
            'status'           => Ad::STATUS_REJECTED,
            'rejection_reason' => $request->reason,
            'moderated_at'     => now(),
            'moderated_by'     => $request->user()->id,
        ]);

        $ad->user?->notify(new AdRejected($ad, $request->reason));

        return response()->json(['message' => __('The listing has been rejected.'), 'ad' => ['id' => $ad->id, 'status' => $ad->status]]);
    }

    /**
     * POST /api/admin/users/{user}/block — a blocked user cannot log in,
     * their existing tokens are deleted (logged out immediately) and their ads are not public.
     *
     * @param  Request  $request
     * @param  User  $user
     * @return JsonResponse  { message, blocked_at }, or 422 for your own account or an administrator
     */
    public function blockUser(Request $request, User $user): JsonResponse
    {
        if ($user->id === $request->user()->id) {
            return response()->json(['message' => __('You cannot block your own account.')], 422);
        }
        if ($user->is_admin) {
            return response()->json(['message' => __('An administrator cannot be blocked.')], 422);
        }

        if (!$user->isBlocked()) {
            $user->forceFill(['blocked_at' => now()])->save();
        }
        $user->tokens()->delete();

        return response()->json(['message' => __('The user has been blocked.'), 'blocked_at' => $user->blocked_at]);
    }

    /**
     * POST /api/admin/users/{user}/unblock — lifts the block; the user can log in again.
     *
     * @param  User  $user
     * @return JsonResponse  { message, blocked_at: null }
     */
    public function unblockUser(User $user): JsonResponse
    {
        $user->forceFill(['blocked_at' => null])->save();

        return response()->json(['message' => __('The user has been unblocked.'), 'blocked_at' => null]);
    }

    /**
     * GET /api/admin/monthly-revenue — revenue and payment count for the last 12 months,
     * in total and split into venues and bands.
     *
     * @return JsonResponse  { months: list<array<string, mixed>> }
     */
    public function monthlyRevenue(): JsonResponse
    {
        // Last 12 months, including the current one — every month is in the response (0 if no revenue)
        $start = now()->startOfMonth()->subMonths(11);

        $rows = Payment::select(
                DB::raw("DATE_FORMAT(payments.paid_at, '%Y-%m') as month"),
                DB::raw("SUM(payments.amount) as revenue"),
                DB::raw("COUNT(*) as count"),
                DB::raw("SUM(CASE WHEN ads.type = 'venue' THEN payments.amount ELSE 0 END) as revenue_venue"),
                DB::raw("SUM(CASE WHEN ads.type = 'band'  THEN payments.amount ELSE 0 END) as revenue_band"),
                DB::raw("COUNT(CASE WHEN ads.type = 'venue' THEN 1 END) as count_venue"),
                DB::raw("COUNT(CASE WHEN ads.type = 'band'  THEN 1 END) as count_band")
            )
            ->join('ads', 'ads.id', '=', 'payments.ad_id')
            ->where('payments.paid_at', '>=', $start)
            ->groupBy('month')
            ->orderBy('month')
            ->get()
            ->keyBy('month');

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

        return response()->json(['months' => $months]);
    }
}

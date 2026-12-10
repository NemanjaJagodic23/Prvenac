<?php

namespace App\Http\Controllers;

use App\Models\Ad;
use App\Models\AdEvent;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class AdminController extends Controller
{
    public function overview()
    {
        $sinceMonth = now()->subDays(30);

        return response()->json([
            'users_count'         => User::count(),
            'admins_count'        => User::where('is_admin', true)->count(),
            'ads_count'           => Ad::count(),
            'active_ads_count'    => Ad::where('paid_until', '>', now())->count(),
            'sponsored_ads_count' => Ad::where('sponsored_until', '>', now())->count(),
            'payments_count'      => Payment::count(),
            'total_revenue'       => round((float) Payment::sum('amount'), 2),
            'month_revenue'       => round((float) Payment::where('paid_at', '>=', $sinceMonth)->sum('amount'), 2),
            'year_revenue'        => round((float) Payment::where('paid_at', '>=', now()->subYear())->sum('amount'), 2),

            // Analitika saobraćaja
            'views_total'    => AdEvent::where('event_type', AdEvent::TYPE_VIEW)->count(),
            'views_30d'      => AdEvent::where('event_type', AdEvent::TYPE_VIEW)->where('created_at', '>=', $sinceMonth)->count(),
            'views_today'    => AdEvent::where('event_type', AdEvent::TYPE_VIEW)->where('created_at', '>=', now()->startOfDay())->count(),
            'phone_clicks_30d' => AdEvent::where('event_type', AdEvent::TYPE_PHONE_CLICK)->where('created_at', '>=', $sinceMonth)->count(),
            'email_clicks_30d' => AdEvent::where('event_type', AdEvent::TYPE_EMAIL_CLICK)->where('created_at', '>=', $sinceMonth)->count(),
        ]);
    }

    public function byCity()
    {
        return response()->json([
            'cities' => Ad::select('location as city', DB::raw('count(*) as count'))
                ->whereNotNull('location')
                ->groupBy('location')
                ->orderByDesc('count')
                ->get(),
        ]);
    }

    public function byEventType()
    {
        $types = Ad::EVENT_TYPES;
        $result = [];
        foreach ($types as $key => $label) {
            $result[] = [
                'key'   => $key,
                'label' => $label,
                'count' => Ad::whereJsonContains('event_types', $key)->count(),
            ];
        }
        usort($result, fn($a, $b) => $b['count'] <=> $a['count']);
        return response()->json(['types' => $result]);
    }

    public function topUsers(Request $request)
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

    public function topAds(Request $request)
    {
        $perPage = min(100, max(5, (int) $request->query('per_page', 20)));

        $query = Ad::with('user:id,name')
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
            if ($status === 'active')     $query->where('paid_until', '>', now());
            if ($status === 'inactive')   $query->where(fn($q) => $q->whereNull('paid_until')->orWhere('paid_until', '<=', now()));
            if ($status === 'sponsored')  $query->where('sponsored_until', '>', now());
        }

        $paginated = $query->orderByDesc('revenue')->paginate($perPage);

        return response()->json([
            'ads' => collect($paginated->items())->map(fn($a) => [
                'id'             => $a->id,
                'type'           => $a->type,
                'title'          => $a->title,
                'location'       => $a->location,
                'owner'          => $a->user?->name,
                'is_sponsored'   => $a->sponsored_until && $a->sponsored_until->isFuture(),
                'is_active'      => $a->paid_until && $a->paid_until->isFuture(),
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

    public function recentPayments(Request $request)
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

    public function userDetail(User $user)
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
                'created_at'     => $user->created_at,
                'total_spent'    => round((float) $user->payments->sum('amount'), 2),
                'payments_count' => $user->payments->count(),
                'ads'            => $user->ads->map(fn($a) => [
                    'id'             => $a->id,
                    'title'          => $a->title,
                    'location'       => $a->location,
                    'is_active'      => $a->paid_until && $a->paid_until->isFuture(),
                    'is_sponsored'   => $a->sponsored_until && $a->sponsored_until->isFuture(),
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

    // GET /api/admin/moderation — oglasi koji čekaju moderaciju (+ filteri/paginacija)
    public function moderationQueue(Request $request)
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

    // POST /api/admin/ads/{ad}/approve
    public function approveAd(Request $request, Ad $ad)
    {
        $ad->update([
            'status'           => Ad::STATUS_APPROVED,
            'rejection_reason' => null,
            'moderated_at'     => now(),
            'moderated_by'     => $request->user()->id,
        ]);

        return response()->json(['message' => 'Oglas je odobren.', 'ad' => ['id' => $ad->id, 'status' => $ad->status]]);
    }

    // POST /api/admin/ads/{ad}/reject
    public function rejectAd(Request $request, Ad $ad)
    {
        $request->validate([
            'reason' => 'required|string|max:1000',
        ]);

        $ad->update([
            'status'           => Ad::STATUS_REJECTED,
            'rejection_reason' => $request->reason,
            'moderated_at'     => now(),
            'moderated_by'     => $request->user()->id,
        ]);

        return response()->json(['message' => 'Oglas je odbijen.', 'ad' => ['id' => $ad->id, 'status' => $ad->status]]);
    }

    public function monthlyRevenue()
    {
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
            ->where('payments.paid_at', '>=', now()->subMonths(12))
            ->groupBy('month')
            ->orderBy('month')
            ->get();

        return response()->json(['months' => $rows]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Exceptions\ServiceException;
use App\Http\Requests\Admin\RejectAdRequest;
use App\Http\Resources\Admin\AdminAdResource;
use App\Http\Resources\Admin\AdminPaymentResource;
use App\Http\Resources\Admin\AdminUserDetailResource;
use App\Http\Resources\Admin\AdminUserResource;
use App\Http\Resources\Admin\ModerationAdResource;
use App\Http\Responses\ApiResponse;
use App\Models\Ad;
use App\Models\User;
use App\Services\AdminStatsService;
use App\Services\AdminUserService;
use App\Services\AdModerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Admin panel endpoints: statistics, users, payments and moderation.
 * Every method only calls a service and returns an ApiResponse.
 */
class AdminController extends Controller
{
    public function __construct(
        private readonly AdminStatsService $stats,
        private readonly AdminUserService $users,
        private readonly AdModerationService $moderation,
    ) {
    }

    /**
     * GET /api/admin/overview — totals for the dashboard: users, ads, revenue and traffic.
     *
     * @return JsonResponse  data: object with the totals
     */
    public function overview(): JsonResponse
    {
        return ApiResponse::success($this->stats->overview());
    }

    /**
     * GET /api/admin/by-city — number of ads per city, most first.
     *
     * @return JsonResponse  data: list of { city, count }
     */
    public function byCity(): JsonResponse
    {
        return ApiResponse::success($this->stats->adsByCity());
    }

    /**
     * GET /api/admin/by-event-type — number of ads per event type, most first.
     *
     * @return JsonResponse  data: list of { key, label, count }
     */
    public function byEventType(): JsonResponse
    {
        return ApiResponse::success($this->stats->adsByEventType());
    }

    /**
     * GET /api/admin/top-users — users sorted by total spent, with search and role filter.
     *
     * @param  Request  $request  search, role (admin|user), per_page (5–100, default 20)
     * @return JsonResponse  data: list of AdminUserResource; meta: pagination
     */
    public function topUsers(Request $request): JsonResponse
    {
        return ApiResponse::success(AdminUserResource::collection($this->stats->topUsers($request->query())));
    }

    /**
     * GET /api/admin/top-ads — ads sorted by revenue, with search and filters.
     *
     * @param  Request  $request  search, city, type, status (active|inactive|sponsored), per_page (5–100, default 20)
     * @return JsonResponse  data: list of AdminAdResource; meta: pagination
     */
    public function topAds(Request $request): JsonResponse
    {
        return ApiResponse::success(AdminAdResource::collection($this->stats->topAds($request->query())));
    }

    /**
     * GET /api/admin/payments — payments, newest first, with filters.
     *
     * @param  Request  $request  date_from, date_to (Y-m-d), plan, sponsored (1), search, per_page (10–100, default 25)
     * @return JsonResponse  data: list of AdminPaymentResource; meta: pagination
     */
    public function recentPayments(Request $request): JsonResponse
    {
        return ApiResponse::success(AdminPaymentResource::collection($this->stats->payments($request->query())));
    }

    /**
     * GET /api/admin/users/{user} — a user's details with all their ads and payments.
     *
     * @param  User  $user
     * @return JsonResponse  data: AdminUserDetailResource
     */
    public function userDetail(User $user): JsonResponse
    {
        return ApiResponse::success(new AdminUserDetailResource($this->stats->userDetail($user)));
    }

    /**
     * GET /api/admin/moderation — ads awaiting moderation (+ filters/pagination).
     *
     * @param  Request  $request  status (default pending, "all"), search, type, per_page (5–100, default 20)
     * @return JsonResponse  data: list of ModerationAdResource; meta: pagination + counts { pending, approved, rejected }
     */
    public function moderationQueue(Request $request): JsonResponse
    {
        return ApiResponse::fromResult($this->moderation->queue($request->query()), ModerationAdResource::class);
    }

    /**
     * POST /api/admin/ads/{ad}/approve — approves an ad, gives back paid time lost while it
     * waited for moderation, and emails the owner if the status changed.
     *
     * @param  Request  $request
     * @param  Ad  $ad
     * @return JsonResponse  message, data: { id, status }
     */
    public function approveAd(Request $request, Ad $ad): JsonResponse
    {
        return ApiResponse::fromResult($this->moderation->approve($ad, $request->user()));
    }

    /**
     * POST /api/admin/ads/{ad}/reject — rejects an ad and emails the owner the reason.
     *
     * @param  RejectAdRequest  $request  reason (required, max 1000 characters)
     * @param  Ad  $ad
     * @return JsonResponse  message, data: { id, status }
     */
    public function rejectAd(RejectAdRequest $request, Ad $ad): JsonResponse
    {
        return ApiResponse::fromResult($this->moderation->reject($ad, $request->user(), $request->validated('reason')));
    }

    /**
     * POST /api/admin/users/{user}/block — a blocked user cannot log in,
     * their existing tokens are deleted (logged out immediately) and their ads are not public.
     *
     * @param  Request  $request
     * @param  User  $user
     * @return JsonResponse  message, data: { blocked_at }
     *
     * @throws ServiceException  422 for your own account or an administrator
     */
    public function blockUser(Request $request, User $user): JsonResponse
    {
        return ApiResponse::fromResult($this->users->block($user, $request->user()));
    }

    /**
     * POST /api/admin/users/{user}/unblock — lifts the block; the user can log in again.
     *
     * @param  User  $user
     * @return JsonResponse  message, data: { blocked_at: null }
     */
    public function unblockUser(User $user): JsonResponse
    {
        return ApiResponse::fromResult($this->users->unblock($user));
    }

    /**
     * GET /api/admin/monthly-revenue — revenue and payment count for the last 12 months,
     * in total and split into venues and bands.
     *
     * @return JsonResponse  data: list of months
     */
    public function monthlyRevenue(): JsonResponse
    {
        return ApiResponse::success($this->stats->monthlyRevenue());
    }
}

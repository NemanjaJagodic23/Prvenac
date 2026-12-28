<?php

namespace App\Http\Controllers;

use App\Exceptions\ServiceException;
use App\Http\Requests\Ads\AdStatsRequest;
use App\Http\Requests\Ads\OwnedAdRequest;
use App\Http\Requests\Ads\PayAdRequest;
use App\Http\Requests\Ads\PublicAdsRequest;
use App\Http\Requests\Ads\SaveAdRequest;
use App\Http\Requests\Ads\ToggleBookingRequest;
use App\Http\Requests\Ads\TrackAdRequest;
use App\Http\Requests\Ads\UploadMediaRequest;
use App\Http\Resources\AdMediaResource;
use App\Http\Resources\AdResource;
use App\Http\Resources\MapAdResource;
use App\Http\Resources\PublicAdCardResource;
use App\Http\Resources\PublicAdResource;
use App\Http\Responses\ApiResponse;
use App\Models\Ad;
use App\Models\AdMedia;
use App\Services\AdBookingService;
use App\Services\AdMediaService;
use App\Services\AdPaymentService;
use App\Services\AdService;
use App\Services\AdStatsService;
use App\Services\PublicAdService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Ad endpoints: the owner's ads, their media, calendar and payment, and the public views.
 *
 * Validation and the owner check are done by the form requests (owner check first, so someone
 * else's ad always gets 403); every method only calls a service and returns an ApiResponse.
 */
class AdController extends Controller
{
    public function __construct(
        private readonly AdService $ads,
        private readonly AdMediaService $media,
        private readonly AdBookingService $bookings,
        private readonly AdPaymentService $payments,
        private readonly PublicAdService $public,
        private readonly AdStatsService $stats,
    ) {
    }

    /**
     * GET /api/ads — the logged-in user's own ads, newest first, with view and
     * contact-click counts for the last 30 days and in total.
     *
     * @param  Request  $request
     * @return JsonResponse  data: list of AdResource
     */
    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success(AdResource::collection($this->ads->listForOwner($request->user())));
    }

    /**
     * GET /api/ads/{ad} — a single ad of the logged-in user, for editing.
     *
     * @param  OwnedAdRequest  $request  403 if the ad belongs to someone else
     * @param  Ad  $ad
     * @return JsonResponse  data: AdResource
     */
    public function show(OwnedAdRequest $request, Ad $ad): JsonResponse
    {
        return ApiResponse::success(new AdResource($this->ads->loadForOwner($ad)));
    }

    /**
     * POST /api/ads — creates a new ad (status pending) with its pricing rules.
     *
     * @param  SaveAdRequest  $request
     * @return JsonResponse  data: AdResource, status 201
     *
     * @throws ValidationException  overlapping / out-of-range pricing rules
     */
    public function store(SaveAdRequest $request): JsonResponse
    {
        return ApiResponse::created(new AdResource($this->ads->create($request->user(), $request->validated())));
    }

    /**
     * PUT /api/ads/{ad} — updates an ad and replaces its pricing rules.
     *
     * A rejected ad goes back to pending; an approved ad whose public content changed
     * goes back to moderation and is not public until it is approved again.
     *
     * @param  SaveAdRequest  $request  403 if the ad belongs to someone else
     * @param  Ad  $ad
     * @return JsonResponse  data: AdResource; meta.requires_moderation
     *
     * @throws ValidationException  overlapping / out-of-range pricing rules
     */
    public function update(SaveAdRequest $request, Ad $ad): JsonResponse
    {
        return ApiResponse::fromResult($this->ads->update($ad, $request->validated()), AdResource::class);
    }

    /**
     * DELETE /api/ads/{ad} — deletes an ad; AdObserver removes its files.
     *
     * @param  OwnedAdRequest  $request  403 if the ad belongs to someone else
     * @param  Ad  $ad
     * @return JsonResponse  message
     */
    public function destroy(OwnedAdRequest $request, Ad $ad): JsonResponse
    {
        return ApiResponse::fromResult($this->ads->delete($ad));
    }

    /**
     * POST /api/ads/{ad}/pay — activates (or extends) an approved ad for the chosen plan
     * and records the payment. Works only in simulation mode (config payments.simulate).
     *
     * @param  PayAdRequest  $request  plan (key of Ad::PLANS), sponsored (bool); 403 not the owner
     * @param  Ad  $ad
     * @return JsonResponse  message, data: AdResource
     *
     * @throws ServiceException  503 payments unavailable, 422 not approved
     */
    public function pay(PayAdRequest $request, Ad $ad): JsonResponse
    {
        return ApiResponse::fromResult($this->payments->pay($ad, $request->validated()), AdResource::class);
    }

    /**
     * POST /api/ads/{ad}/activate-free — free activation of an ad during the launch period.
     * Allowed once per ad.
     *
     * @param  OwnedAdRequest  $request  403 if the ad belongs to someone else
     * @param  Ad  $ad
     * @return JsonResponse  message, data: AdResource
     *
     * @throws ServiceException  422 period over / not approved / already used
     */
    public function activateFree(OwnedAdRequest $request, Ad $ad): JsonResponse
    {
        return ApiResponse::fromResult($this->payments->activateFree($ad), AdResource::class);
    }

    /**
     * GET /api/plans — listing plans with current prices, promo status and the free launch period.
     *
     * @return JsonResponse  data: { plans, promo, free_launch, currency }
     */
    public function plans(): JsonResponse
    {
        return ApiResponse::success($this->payments->plans());
    }

    /**
     * POST /api/ads/{ad}/media — uploads an image or a video.
     *
     * Limits come from AdMedia (count, size, formats). An approved ad goes back to moderation.
     *
     * @param  UploadMediaRequest  $request  file, type (image|video); 403 not the owner
     * @param  Ad  $ad
     * @return JsonResponse  data: AdMediaResource; meta.requires_moderation; status 201
     *
     * @throws ValidationException  wrong format, too large or too many files
     */
    public function uploadMedia(UploadMediaRequest $request, Ad $ad): JsonResponse
    {
        return ApiResponse::fromResult(
            $this->media->upload($ad, $request->file('file'), $request->validated('type')),
            AdMediaResource::class,
            201,
        );
    }

    /**
     * DELETE /api/ads/{ad}/media/{media} — deletes an image or video of the ad.
     *
     * @param  OwnedAdRequest  $request  403 if the ad belongs to someone else
     * @param  Ad  $ad
     * @param  AdMedia  $media  must belong to $ad
     * @return JsonResponse  message; meta.requires_moderation
     *
     * @throws ServiceException  404 file of another ad
     */
    public function deleteMedia(OwnedAdRequest $request, Ad $ad, AdMedia $media): JsonResponse
    {
        return ApiResponse::fromResult($this->media->delete($ad, $media));
    }

    /**
     * GET /api/ads/{ad}/calendar?month=2026-04 — public calendar, only for a publicly visible ad.
     *
     * @param  Request  $request  month (Y-m, default: current month)
     * @param  Ad  $ad
     * @return JsonResponse  data: list of booked dates (Y-m-d)
     *
     * @throws ServiceException  404 if the ad is not public, 422 invalid month
     */
    public function calendar(Request $request, Ad $ad): JsonResponse
    {
        return ApiResponse::success($this->public->calendar($ad, $request->query('month')));
    }

    /**
     * GET /api/ads/{ad}/bookings?month=2026-04 — calendar for the owner; works even while the ad
     * is not public (pending, rejected, expired), so the owner can edit booked dates.
     *
     * @param  OwnedAdRequest  $request  month (Y-m, default: current month); 403 not the owner
     * @param  Ad  $ad
     * @return JsonResponse  data: list of booked dates (Y-m-d)
     *
     * @throws ServiceException  422 invalid month
     */
    public function ownerCalendar(OwnedAdRequest $request, Ad $ad): JsonResponse
    {
        return ApiResponse::success($this->bookings->bookedDates($ad, $request->query('month')));
    }

    /**
     * POST /api/ads/{ad}/bookings — toggles a date between booked and available.
     *
     * @param  ToggleBookingRequest  $request  date (Y-m-d), note (optional); 403 not the owner
     * @param  Ad  $ad
     * @return JsonResponse  data: { date, status: "booked"|"available" }
     */
    public function toggleBooking(ToggleBookingRequest $request, Ad $ad): JsonResponse
    {
        return ApiResponse::success($this->bookings->toggle($ad, $request->validated()));
    }

    /**
     * GET /api/ads/{ad}/public — public view of a single ad, with contact details.
     *
     * @param  Ad  $ad
     * @return JsonResponse  data: PublicAdResource
     *
     * @throws ServiceException  404 if the ad is not public
     */
    public function publicShow(Ad $ad): JsonResponse
    {
        return ApiResponse::success(new PublicAdResource($this->public->show($ad)));
    }

    /**
     * GET /api/ads/active — public, paginated list of active ads with filters.
     *
     * @param  PublicAdsRequest  $request  filters, page, per_page (1–50, default 12)
     * @return JsonResponse  data: list of PublicAdCardResource; meta: pagination
     */
    public function active(PublicAdsRequest $request): JsonResponse
    {
        return ApiResponse::success(PublicAdCardResource::collection($this->public->page($request->query())));
    }

    /**
     * GET /api/ads/map — all venues matching the filters, no pagination, only the data the map needs.
     * Bands are not locations, so they are neither returned nor counted as "without coordinates".
     *
     * @param  PublicAdsRequest  $request  filters
     * @return JsonResponse  data: list of MapAdResource; meta.without_coordinates
     */
    public function map(PublicAdsRequest $request): JsonResponse
    {
        return ApiResponse::fromResult($this->public->mapVenues($request->query()), MapAdResource::class);
    }

    /**
     * POST /api/ads/{ad}/track — anonymous counting of a view or a contact click (view, phone_click, email_click)
     * in the ad's counter for today. Repeated views from the same IP within 30 minutes are not counted;
     * nothing about the visitor is stored in the database.
     *
     * @param  TrackAdRequest  $request  event (a key of AdDailyStat::EVENT_COLUMNS); 404 if the ad is not public
     * @param  Ad  $ad
     * @return JsonResponse  data: { deduped }
     */
    public function track(TrackAdRequest $request, Ad $ad): JsonResponse
    {
        return ApiResponse::success($this->stats->track($ad, $request->validated('event'), $request->ip()));
    }

    /**
     * GET /api/ads/{ad}/stats — the owner's chart: views and contact clicks per day.
     *
     * @param  AdStatsRequest  $request  days (7|30|90, default 30); 403 if the ad belongs to someone else
     * @param  Ad  $ad
     * @return JsonResponse  data: list of {date, views, phone_clicks, email_clicks}; meta: days, from, to, totals, all_time
     */
    public function stats(AdStatsRequest $request, Ad $ad): JsonResponse
    {
        return ApiResponse::fromResult($this->stats->daily($ad, $request->validated('days')));
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Ad;
use App\Models\AdBooking;
use App\Models\AdEvent;
use App\Models\AdMedia;
use App\Models\Payment;
use App\Support\AdPricing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdController extends Controller
{
    /**
     * GET /api/ads — the logged-in user's own ads, newest first, with view and
     * contact-click counts for the last 30 days and in total.
     *
     * @param  Request  $request
     * @return JsonResponse  { ads: array }
     */
    public function index(Request $request): JsonResponse
    {
        $ads = $request->user()->ads()
            ->with(['media', 'pricingRules'])
            ->withCount([
                'events as views_30d'      => fn($q) => $q->where('event_type', AdEvent::TYPE_VIEW)->where('created_at', '>=', now()->subDays(30)),
                'events as phone_30d'      => fn($q) => $q->where('event_type', AdEvent::TYPE_PHONE_CLICK)->where('created_at', '>=', now()->subDays(30)),
                'events as email_30d'      => fn($q) => $q->where('event_type', AdEvent::TYPE_EMAIL_CLICK)->where('created_at', '>=', now()->subDays(30)),
                'events as views_total'    => fn($q) => $q->where('event_type', AdEvent::TYPE_VIEW),
                'events as phone_total'    => fn($q) => $q->where('event_type', AdEvent::TYPE_PHONE_CLICK),
                'events as email_total'    => fn($q) => $q->where('event_type', AdEvent::TYPE_EMAIL_CLICK),
            ])
            ->latest()
            ->get()
            ->map(fn($ad) => $this->formatAd($ad));

        return response()->json(['ads' => $ads]);
    }

    /**
     * GET /api/ads/{ad} — a single ad of the logged-in user, for editing.
     *
     * @param  Request  $request
     * @param  Ad  $ad
     * @return JsonResponse  { ad: array }, or 403 if the ad belongs to someone else
     */
    public function show(Request $request, Ad $ad): JsonResponse
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => __('Access denied.')], 403);
        }

        $ad->load(['media', 'pricingRules']);

        return response()->json(['ad' => $this->formatAd($ad)]);
    }

    /**
     * POST /api/ads — creates a new ad (status pending) with its pricing rules.
     *
     * @param  Request  $request
     * @return JsonResponse  { ad: array } with status 201
     *
     * @throws ValidationException  invalid fields or overlapping / out-of-range pricing rules
     */
    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'type'          => ['nullable', 'string', Rule::in(array_keys(Ad::TYPES))],
            'title'         => 'required|string|max:255',
            'content'       => 'nullable|string|max:5000',
            'location'      => ['nullable', 'string', 'max:255', Rule::exists('cities', 'name')],
            'address'       => 'nullable|string|max:255',
            'latitude'      => 'nullable|numeric|between:-90,90',
            'longitude'     => 'nullable|numeric|between:-180,180',
            'capacity'      => 'nullable|integer|min:1|max:10000',
            'min_guests'    => 'nullable|integer|min:1|max:10000|lte:capacity',
            'event_types'   => 'nullable|array',
            'event_types.*' => ['string', Rule::in(array_keys(Ad::EVENT_TYPES))],
            'amenities'     => 'nullable|array',
            'amenities.*'   => ['string', Rule::in(array_keys(Ad::AMENITIES))],
            'contact_name'  => 'nullable|string|max:255',
            'contact_phone' => 'nullable|string|max:50',
            'contact_email' => 'nullable|email|max:255',
            ...self::pricingRuleValidation(),
        ], self::pricingRuleMessages());

        $rules = $data['pricing_rules'] ?? [];
        unset($data['pricing_rules']);
        $data = self::normalizeForType($data, $data['type'] ?? 'venue');
        self::validatePricingRuleRanges($rules, $data);

        $ad = $request->user()->ads()->create($data);

        $this->syncPricingRules($ad, $rules);

        return response()->json(['ad' => $this->formatAd($ad->load(['media', 'pricingRules']))], 201);
    }

    /**
     * PUT /api/ads/{ad} — updates an ad and replaces its pricing rules.
     *
     * A rejected ad goes back to pending; an approved ad whose public content changed
     * goes back to moderation and is not public until it is approved again.
     *
     * @param  Request  $request
     * @param  Ad  $ad
     * @return JsonResponse  { ad, requires_moderation, message }, or 403 if the ad belongs to someone else
     *
     * @throws ValidationException
     */
    public function update(Request $request, Ad $ad): JsonResponse
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => __('Access denied.')], 403);
        }

        $data = $request->validate([
            'type'          => ['nullable', 'string', Rule::in(array_keys(Ad::TYPES))],
            'title'         => 'required|string|max:255',
            'content'       => 'nullable|string|max:5000',
            'location'      => ['nullable', 'string', 'max:255', Rule::exists('cities', 'name')],
            'address'       => 'nullable|string|max:255',
            'latitude'      => 'nullable|numeric|between:-90,90',
            'longitude'     => 'nullable|numeric|between:-180,180',
            'capacity'      => 'nullable|integer|min:1|max:10000',
            'min_guests'    => 'nullable|integer|min:1|max:10000|lte:capacity',
            'event_types'   => 'nullable|array',
            'event_types.*' => ['string', Rule::in(array_keys(Ad::EVENT_TYPES))],
            'amenities'     => 'nullable|array',
            'amenities.*'   => ['string', Rule::in(array_keys(Ad::AMENITIES))],
            'contact_name'  => 'nullable|string|max:255',
            'contact_phone' => 'nullable|string|max:50',
            'contact_email' => 'nullable|email|max:255',
            ...self::pricingRuleValidation(),
        ], self::pricingRuleMessages());

        $rules = $data['pricing_rules'] ?? [];
        unset($data['pricing_rules']);
        $data = self::normalizeForType($data, $data['type'] ?? $ad->type);
        self::validatePricingRuleRanges($rules, $data);

        // Is the public content actually changing? Saving without changes does not send the ad to moderation.
        $ad->fill($data);
        $contentChanged = $ad->isDirty()
            || self::pricingRulesSignature($ad->pricingRules) !== self::pricingRulesSignature($rules);

        // A rejected ad goes back for review after it is edited
        if ($ad->status === Ad::STATUS_REJECTED) {
            $ad->forceFill([
                'status'           => Ad::STATUS_PENDING,
                'rejection_reason' => null,
                'moderated_at'     => null,
                'moderated_by'     => null,
            ]);
        }

        $ad->save();
        $this->syncPricingRules($ad, $rules);

        // An approved ad waits for approval again after its content changes and is not public until then
        $sentToModeration = $contentChanged && $ad->sendBackToModeration();

        return response()->json([
            'ad'                  => $this->formatAd($ad->load(['media', 'pricingRules'])),
            'requires_moderation' => $sentToModeration,
            'message'             => $sentToModeration
                ? __('Your changes have been saved and are awaiting administrator approval. Until then, the listing is not publicly visible.')
                : __('Your changes have been saved.'),
        ]);
    }

    /**
     * Comparable form of the pricing rules (same format syncPricingRules writes), to detect changes.
     *
     * @param  iterable<int, \App\Models\AdPricingRule|array<string, mixed>>  $rules  saved models or request data
     * @return list<array<string, mixed>>
     */
    private static function pricingRulesSignature(iterable $rules): array
    {
        $date = fn ($v) => $v ? \Carbon\Carbon::parse($v)->toDateString() : null;
        $int  = fn ($v) => ($v === null || $v === '') ? null : (int) $v;

        $out = [];
        foreach ($rules as $r) {
            $r = $r instanceof \Illuminate\Database\Eloquent\Model ? $r->toArray() : (array) $r;
            $days = $r['days_of_week'] ?? null;
            $days = is_array($days) && $days
                ? array_values(array_filter(array_map('intval', $days), fn ($d) => $d >= 0 && $d <= 6))
                : null;
            if ($days) sort($days);

            $out[] = [
                'label'        => ($r['label'] ?? null) ?: null,
                'days_of_week' => $days ?: null,
                'date_from'    => $date($r['date_from'] ?? null),
                'date_to'      => $date($r['date_to'] ?? null),
                'guest_min'    => $int($r['guest_min'] ?? null),
                'guest_max'    => $int($r['guest_max'] ?? null),
                'price_type'   => $r['price_type'] ?? 'flat',
                'price'        => (float) ($r['price'] ?? 0),
                'is_promotion' => !empty($r['is_promotion']),
            ];
        }

        return $out;
    }

    /**
     * DELETE /api/ads/{ad} — deletes an ad; AdObserver removes its files.
     *
     * @param  Request  $request
     * @param  Ad  $ad
     * @return JsonResponse  { message }, or 403 if the ad belongs to someone else
     */
    public function destroy(Request $request, Ad $ad): JsonResponse
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => __('Access denied.')], 403);
        }

        $ad->delete();

        return response()->json(['message' => __('The listing has been deleted.')]);
    }

    /**
     * POST /api/ads/{ad}/pay — activates (or extends) an approved ad for the chosen plan
     * and records the payment. Works only in simulation mode (config payments.simulate).
     *
     * @param  Request  $request  plan (key of Ad::PLANS), sponsored (bool)
     * @param  Ad  $ad
     * @return JsonResponse  { message, ad }; 403 not the owner, 422 not approved, 503 payments unavailable
     *
     * @throws ValidationException  unknown plan
     */
    public function pay(Request $request, Ad $ad): JsonResponse
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => __('Access denied.')], 403);
        }

        // A real payment system is not connected yet — without simulation the ad must not be activated for free
        if (!config('payments.simulate')) {
            return response()->json(['message' => __('Online payment is currently unavailable.')], 503);
        }

        $request->validate([
            'plan'      => ['required', Rule::in(array_keys(Ad::PLANS))],
            'sponsored' => 'nullable|boolean',
        ]);

        $months    = Ad::PLANS[$request->plan]['months'];
        $sponsored = $request->boolean('sponsored');
        $amount    = Ad::effectivePrice($request->plan, $sponsored);

        // Activation and the payment record are one unit: either both are saved or neither.
        // The ad row is locked (SELECT ... FOR UPDATE) so that two concurrent payments
        // are applied one after the other: the second one waits and extends from the
        // paid_until the first one saved, instead of both starting from the same old value.
        $paid = DB::transaction(function () use ($ad, $request, $months, $sponsored, $amount) {
            $locked = Ad::whereKey($ad->id)->lockForUpdate()->first();

            // Same check as in activateFree: only an approved ad can be paid for (neither pending nor rejected).
            // Checked on the locked row, so a status change made in the meantime is taken into account.
            if ($locked->status !== Ad::STATUS_APPROVED) {
                return false;
            }

            $startsAt = $locked->isActive() ? $locked->paid_until : now();
            $locked->paid_until = $startsAt->copy()->addMonths($months);

            // If sponsored — extend sponsored_until as well
            if ($sponsored) {
                $sponsorStart = $locked->isSponsored() ? $locked->sponsored_until : now();
                $locked->sponsored_until = $sponsorStart->copy()->addMonths($months);
            }

            $locked->save();

            Payment::create([
                'user_id'   => $locked->user_id,
                'ad_id'     => $locked->id,
                'plan'      => $request->plan,
                'amount'    => $amount,
                'sponsored' => $sponsored,
                'paid_at'   => now(),
            ]);

            return true;
        });

        if (!$paid) {
            return response()->json(['message' => __('The listing must be approved before payment.')], 422);
        }

        return response()->json([
            'message' => $sponsored
                ? __('The listing has been activated as sponsored.')
                : __('The listing has been activated.'),
            'ad'      => $this->formatAd($ad->fresh(['media', 'pricingRules'])),
        ]);
    }

    /**
     * POST /api/ads/{ad}/media — uploads an image or a video.
     *
     * Limits come from AdMedia (count, size, formats). An approved ad goes back to moderation.
     *
     * @param  Request  $request  file, type (image|video)
     * @param  Ad  $ad
     * @return JsonResponse  { media, requires_moderation } with status 201, or 403 if the ad belongs to someone else
     *
     * @throws ValidationException  missing/invalid file, wrong format, too large or too many files
     */
    public function uploadMedia(Request $request, Ad $ad): JsonResponse
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => __('Access denied.')], 403);
        }

        $request->validate([
            'file' => 'required|file',
            'type' => ['required', Rule::in(['image', 'video'])],
        ], [
            'file.required' => __('No file was sent.'),
            'file.file'     => __('The file was not uploaded correctly.'),
            'file.uploaded' => __('The file was not uploaded — it is probably too large.'),
        ]);

        $imageCount = $ad->media()->where('type', 'image')->count();
        $videoCount = $ad->media()->where('type', 'video')->count();

        if ($request->type === 'image') {
            if ($imageCount >= AdMedia::MAX_IMAGES) {
                throw ValidationException::withMessages(['file' => __('A maximum of :max images is allowed.', ['max' => AdMedia::MAX_IMAGES])]);
            }
            $request->validate([
                'file' => ['bail', 'image', 'mimes:' . implode(',', AdMedia::IMAGE_MIMES), 'max:' . AdMedia::IMAGE_MAX_KB],
            ], [
                'file.image' => __('The file is not a valid image. Allowed formats: JPG, PNG, WEBP.'),
                'file.mimes' => __('Allowed formats: JPG, PNG, WEBP.'),
                'file.max'   => __('The image is larger than :size MB.', ['size' => AdMedia::IMAGE_MAX_KB / 1024]),
            ]);
        } else {
            if ($videoCount >= AdMedia::MAX_VIDEOS) {
                throw ValidationException::withMessages(['file' => __('Only :max video is allowed.', ['max' => AdMedia::MAX_VIDEOS])]);
            }
            $request->validate([
                'file' => ['bail', 'mimetypes:' . implode(',', AdMedia::VIDEO_MIMETYPES), 'max:' . AdMedia::VIDEO_MAX_KB],
            ], [
                'file.mimetypes' => __('Allowed formats: MP4, WEBM, MOV.'),
                'file.max'       => __('The video is larger than :size MB.', ['size' => AdMedia::VIDEO_MAX_KB / 1024]),
            ]);
        }

        $path = $request->file('file')->store("ads/{$ad->id}", 'public');

        $media = $ad->media()->create([
            'type'  => $request->type,
            'path'  => $path,
            'order' => $ad->media()->count(),
        ]);

        // A new image/video on an approved ad requires approval again
        $sentToModeration = $ad->sendBackToModeration();

        return response()->json([
            'media'               => $media->append('url'),
            'requires_moderation' => $sentToModeration,
        ], 201);
    }

    /**
     * DELETE /api/ads/{ad}/media/{media} — deletes an image or video of the ad.
     *
     * @param  Request  $request
     * @param  Ad  $ad
     * @param  AdMedia  $media  must belong to $ad
     * @return JsonResponse  { message, requires_moderation }; 403 not the owner, 404 file of another ad
     */
    public function deleteMedia(Request $request, Ad $ad, AdMedia $media): JsonResponse
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => __('Access denied.')], 403);
        }

        // The file must belong to this very ad — otherwise someone could use their own ad
        // to delete another user's image (DELETE /ads/{mine}/media/{theirs})
        if ($media->ad_id !== $ad->id) {
            return response()->json(['message' => __('File not found.')], 404);
        }

        Storage::disk('public')->delete($media->path);
        $media->delete();

        // Removing an image/video changes the public content — the ad goes back for approval
        $sentToModeration = $ad->sendBackToModeration();

        return response()->json([
            'message'             => $sentToModeration
                ? __('The file has been deleted. The listing is awaiting administrator approval again.')
                : __('The file has been deleted.'),
            'requires_moderation' => $sentToModeration,
        ]);
    }

    /**
     * GET /api/ads/{ad}/calendar?month=2026-04 — public calendar, only for a publicly visible ad.
     *
     * @param  Request  $request  month (Y-m, default: current month)
     * @param  Ad  $ad
     * @return JsonResponse  { booked_dates: list<string> }; 404 if the ad is not public, 422 invalid month
     */
    public function calendar(Request $request, Ad $ad): JsonResponse
    {
        if ($notPublic = $this->notPublicResponse($ad)) {
            return $notPublic;
        }

        return $this->bookedDatesResponse($request, $ad);
    }

    /**
     * GET /api/ads/{ad}/bookings?month=2026-04 — calendar for the owner; works even while the ad
     * is not public (pending, rejected, expired), so the owner can edit booked dates.
     *
     * @param  Request  $request  month (Y-m, default: current month)
     * @param  Ad  $ad
     * @return JsonResponse  { booked_dates: list<string> }; 403 not the owner, 422 invalid month
     */
    public function ownerCalendar(Request $request, Ad $ad): JsonResponse
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => __('Access denied.')], 403);
        }

        return $this->bookedDatesResponse($request, $ad);
    }

    /**
     * Booked dates of the ad in the requested month (shared by calendar and ownerCalendar).
     *
     * @param  Request  $request  month (Y-m, default: current month)
     * @param  Ad  $ad
     * @return JsonResponse  { booked_dates: list<string> }, or 422 for an invalid month
     */
    private function bookedDatesResponse(Request $request, Ad $ad): JsonResponse
    {
        $month = $request->query('month', now()->format('Y-m'));

        try {
            $from = \Carbon\Carbon::parse($month . '-01')->startOfMonth();
            $to   = $from->copy()->endOfMonth();
        } catch (\Exception $e) {
            return response()->json(['message' => __('Invalid month format.')], 422);
        }

        $bookedDates = $ad->bookings()
            ->whereBetween('date', [$from, $to])
            ->pluck('date')
            ->map(fn($d) => $d->format('Y-m-d'));

        return response()->json(['booked_dates' => $bookedDates]);
    }

    /**
     * Shared check for public routes (/public, /calendar, /track): the condition lives in
     * Ad::isPubliclyVisible() (approved, paid_until > now, owner not blocked).
     * Returns a 404 response if the ad is not public, otherwise null.
     *
     * @param  Ad  $ad
     * @return JsonResponse|null
     */
    private function notPublicResponse(Ad $ad): ?JsonResponse
    {
        return $ad->isPubliclyVisible()
            ? null
            : response()->json(['message' => __('The listing is not active.')], 404);
    }

    /**
     * POST /api/ads/{ad}/bookings — toggles a date between booked and available.
     *
     * @param  Request  $request  date (Y-m-d), note (optional)
     * @param  Ad  $ad
     * @return JsonResponse  { status: "booked"|"available", date }, or 403 if the ad belongs to someone else
     *
     * @throws ValidationException
     */
    public function toggleBooking(Request $request, Ad $ad): JsonResponse
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => __('Access denied.')], 403);
        }

        $request->validate([
            'date' => 'required|date_format:Y-m-d',
            'note' => 'nullable|string|max:255',
        ]);

        $booking = $ad->bookings()->where('date', $request->date)->first();

        if ($booking) {
            $booking->delete();
            return response()->json(['status' => 'available', 'date' => $request->date]);
        }

        $ad->bookings()->create([
            'date' => $request->date,
            'note' => $request->note,
        ]);

        return response()->json(['status' => 'booked', 'date' => $request->date]);
    }

    /**
     * GET /api/plans — listing plans with current prices, promo status and the free launch period.
     *
     * @return JsonResponse  { plans, promo, free_launch, currency }
     */
    public function plans(): JsonResponse
    {
        $isPromo       = Ad::isPromoActive();
        $isFreeLaunch  = Ad::isFreeLaunchActive();
        $plans = [];
        foreach (Ad::PLANS as $key => $plan) {
            $plans[] = [
                'key'             => $key,
                'label'           => __($plan['label']),
                'months'          => $plan['months'],
                'base_price'      => $plan['price'],
                'price'           => Ad::effectivePrice($key),
                'sponsored_price' => Ad::effectivePrice($key, true),
            ];
        }
        return response()->json([
            'plans' => $plans,
            'promo' => [
                'active'  => $isPromo,
                'ends_at'  => $isPromo ? Ad::promoEndsAt()->toIso8601String() : null,
                'last_day' => $isPromo ? Ad::promoEndsAt()->subDay()->toDateString() : null,
            ],
            'free_launch' => [
                'active'  => $isFreeLaunch,
                'months'  => Ad::FREE_LAUNCH_MONTHS,
                'ends_at'  => $isFreeLaunch ? Ad::freeLaunchEndsAt()->toIso8601String() : null,
                'last_day' => $isFreeLaunch ? Ad::freeLaunchEndsAt()->subDay()->toDateString() : null,
            ],
            'currency' => 'RSD',
        ]);
    }

    /**
     * POST /api/ads/{ad}/activate-free — free activation of an ad during the launch period.
     * Allowed once per ad; the ad row is locked so two parallel requests cannot both use it.
     *
     * @param  Request  $request
     * @param  Ad  $ad
     * @return JsonResponse  { message, ad }; 403 not the owner, 422 period over / not approved / already used
     */
    public function activateFree(Request $request, Ad $ad): JsonResponse
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => __('Access denied.')], 403);
        }

        if (!Ad::isFreeLaunchActive()) {
            return response()->json(['message' => __('The free period has ended.')], 422);
        }

        if ($ad->status !== Ad::STATUS_APPROVED) {
            return response()->json(['message' => __('The listing has not been approved yet.')], 422);
        }

        // The free launch applies once per AD (not per user): every venue/band is
        // a separate ad that goes through moderation, and the launch offer says "all new listings".
        // Usage is stored in ads.free_launch_used_at (not in payments, so 0 RSD does not count as revenue).
        // Locking the row prevents two concurrent requests from both passing the check.
        $alreadyUsed = DB::transaction(function () use ($ad) {
            $locked = Ad::whereKey($ad->id)->lockForUpdate()->first();
            if ($locked->free_launch_used_at !== null) {
                return true;
            }

            $startsAt = $locked->isActive() ? $locked->paid_until : now();
            $locked->paid_until = $startsAt->copy()->addMonths(Ad::FREE_LAUNCH_MONTHS);
            $locked->free_launch_used_at = now();
            $locked->save();

            return false;
        });

        if ($alreadyUsed) {
            return response()->json(['message' => __('The free activation has already been used for this listing.')], 422);
        }

        return response()->json([
            'message' => __('The listing has been activated for free for :months months.', ['months' => Ad::FREE_LAUNCH_MONTHS]),
            'ad'      => $this->formatAd($ad->fresh(['media', 'pricingRules'])),
        ]);
    }

    /**
     * GET /api/ads/{ad}/public — public view of a single ad, with contact details.
     *
     * @param  Ad  $ad
     * @return JsonResponse  { ad }, or 404 if the ad is not public
     */
    public function publicShow(Ad $ad): JsonResponse
    {
        if ($notPublic = $this->notPublicResponse($ad)) {
            return $notPublic;
        }

        $ad->load(['user:id,name', 'media', 'pricingRules']);

        return response()->json(['ad' => $this->formatPublicAd($ad, withContact: true)]);
    }

    /**
     * GET /api/ads/active — public, paginated list of active ads with filters.
     *
     * @param  Request  $request  filters (see publicFilters), page, per_page (1–50, default 12)
     * @return JsonResponse  { ads, meta: { current_page, last_page, per_page, total } }
     *
     * @throws ValidationException  invalid filters
     */
    public function active(Request $request): JsonResponse
    {
        $filters = $this->publicFilters($request);
        $ads     = $this->filteredPublicAds($filters);

        $perPage  = min(50, max(1, (int) $request->query('per_page', 12)));
        $page     = max(1, (int) $request->query('page', 1));
        $total    = $ads->count();
        $pageAds  = $ads->slice(($page - 1) * $perPage, $perPage)->values();
        $pageAds->load('media');

        return response()->json([
            'ads' => $pageAds->map(fn (Ad $ad) => array_merge(
                $this->formatPublicAd($ad, withContact: false),
                [
                    'price'       => $ad->getAttribute('price_summary'),
                    'has_pricing' => $ad->pricingRules->isNotEmpty(),
                ]
            )),
            'meta' => [
                'current_page' => $page,
                'last_page'    => max(1, (int) ceil($total / $perPage)),
                'per_page'     => $perPage,
                'total'        => $total,
            ],
        ]);
    }

    /**
     * GET /api/ads/map — all venues matching the filters, no pagination, only the data the map needs.
     * Bands are not locations, so they are neither returned nor counted as "without coordinates".
     *
     * @param  Request  $request  filters (see publicFilters)
     * @return JsonResponse  { ads, without_coordinates }
     *
     * @throws ValidationException  invalid filters
     */
    public function map(Request $request): JsonResponse
    {
        $venues = $this->filteredPublicAds($this->publicFilters($request))
            ->where('type', 'venue')
            ->values();

        $venues->load(['media' => fn ($q) => $q->where('type', 'image')]);

        $located = $venues->filter(fn (Ad $ad) => $ad->latitude !== null && $ad->longitude !== null);

        return response()->json([
            'ads' => $located->values()->map(fn (Ad $ad) => [
                'id'           => $ad->id,
                'title'        => $ad->title,
                'address'      => $ad->address,
                'location'     => $ad->location,
                'latitude'     => $ad->latitude,
                'longitude'    => $ad->longitude,
                'is_sponsored' => $ad->isSponsored(),
                'thumbnail'    => $ad->media->first()?->url,
            ]),
            'without_coordinates' => $venues->count() - $located->count(),
        ]);
    }

    /**
     * Validated public filters. A past date and a guest count < 1 are rejected (422).
     *
     * @param  Request  $request
     * @return array{date: ?string, guests: ?int, max_price: ?float, price_type: ?string, event_type: ?string, city: ?string, type: ?string}
     *
     * @throws ValidationException
     */
    private function publicFilters(Request $request): array
    {
        $request->validate([
            'date'       => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'guests'     => ['nullable', 'integer', 'min:1', 'max:100000'],
            'max_price'  => ['nullable', 'numeric', 'min:0'],
            'price_type' => ['nullable', Rule::in(['flat', 'per_guest'])],
        ], [
            'date.after_or_equal' => __('The date cannot be in the past.'),
            'guests.min'          => __('The number of guests must be at least 1.'),
        ]);

        return [
            'date'       => $request->query('date') ?: null,
            'guests'     => $request->filled('guests') ? (int) $request->query('guests') : null,
            'max_price'  => $request->filled('max_price') ? (float) $request->query('max_price') : null,
            'price_type' => $request->query('price_type') ?: null,
            'event_type' => $request->query('event_type') ?: null,
            'city'       => $request->query('city') ?: null,
            'type'       => $request->query('type') ?: null,
        ];
    }

    /**
     * Active ads matching the filters, sorted (sponsored first).
     * Each ad gets a price_summary attribute (AdPricing::summary for the given date and guest count).
     * The price filter runs in PHP, using the same function as the card price — see AdPricing.
     *
     * @param  array<string, mixed>  $f  output of publicFilters()
     * @return \Illuminate\Support\Collection<int, Ad>
     */
    private function filteredPublicAds(array $f): \Illuminate\Support\Collection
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

        $ads = $query
            ->orderByRaw('CASE WHEN sponsored_until IS NOT NULL AND sponsored_until > ? THEN 0 ELSE 1 END', [now()])
            ->latest('paid_until')
            ->get();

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

    /**
     * POST /api/ads/{ad}/track — anonymous event tracking (view, phone_click, email_click, map_click).
     * The IP address is stored only as a hash; repeated views from the same IP within 30 minutes are ignored.
     *
     * @param  Request  $request  event (one of AdEvent::TYPES)
     * @param  Ad  $ad
     * @return JsonResponse  { ok, deduped? }, or 404 if the ad is not public
     *
     * @throws ValidationException  unknown event
     */
    public function track(Request $request, Ad $ad): JsonResponse
    {
        // Events are not tracked for ads that are not publicly visible — 404, same as /public
        if ($notPublic = $this->notPublicResponse($ad)) {
            return $notPublic;
        }

        $request->validate([
            'event' => ['required', Rule::in(AdEvent::TYPES)],
        ]);

        $ipHash = AdEvent::hashIp($request->ip());

        // Anti-spam: the same event from the same IP for the same ad is not counted within 30 minutes
        // (except phone/email clicks, where every click signals intent)
        if ($request->event === AdEvent::TYPE_VIEW) {
            $recent = AdEvent::where('ad_id', $ad->id)
                ->where('event_type', $request->event)
                ->where('ip_hash', $ipHash)
                ->where('created_at', '>=', now()->subMinutes(30))
                ->exists();
            if ($recent) {
                return response()->json(['ok' => true, 'deduped' => true]);
            }
        }

        AdEvent::create([
            'ad_id'      => $ad->id,
            'event_type' => $request->event,
            'ip_hash'    => $ipHash,
            'user_agent' => substr((string) $request->userAgent(), 0, 500),
            'referer'    => substr((string) $request->headers->get('referer'), 0, 500),
            'created_at' => now(),
        ]);

        return response()->json(['ok' => true]);
    }

    /**
     * Pricing rule validation (without it a missing price causes a 500 error).
     *
     * @return array<string, mixed>  validation rules for the pricing_rules field
     */
    private static function pricingRuleValidation(): array
    {
        return [
            'pricing_rules'                  => 'required|array|min:1|max:50',
            'pricing_rules.*.label'          => 'nullable|string|max:255',
            'pricing_rules.*.price'          => 'required|numeric|gt:0|max:10000000',
            'pricing_rules.*.price_type'     => ['nullable', Rule::in(['flat', 'per_guest'])],
            'pricing_rules.*.days_of_week'   => 'nullable|array|max:7',
            'pricing_rules.*.days_of_week.*' => 'integer|between:0,6',
            'pricing_rules.*.date_from'      => 'nullable|date',
            'pricing_rules.*.date_to'        => 'nullable|date',
            'pricing_rules.*.guest_min'      => 'nullable|integer|min:0|max:100000',
            'pricing_rules.*.guest_max'      => 'nullable|integer|min:0|max:100000',
            'pricing_rules.*.is_promotion'   => 'nullable|boolean',
        ];
    }

    /**
     * Custom validation messages for the pricing rules.
     *
     * @return array<string, string>
     */
    private static function pricingRuleMessages(): array
    {
        return [
            'pricing_rules.required' => __('Add at least one price.'),
            'pricing_rules.min'      => __('Add at least one price.'),
            'pricing_rules.*.price.required' => __('Enter a price.'),
            'pricing_rules.*.price.gt'       => __('The price must be greater than 0.'),
        ];
    }

    /**
     * A band has no capacity or guest minimum — those fields are ignored for bands.
     *
     * @param  array<string, mixed>  $data  validated ad fields
     * @param  string|null  $type  ad type (venue|band)
     * @return array<string, mixed>
     */
    private static function normalizeForType(array $data, ?string $type): array
    {
        if ($type === 'band') {
            $data['capacity']   = null;
            $data['min_guests'] = null;
        }
        return $data;
    }

    /**
     * Same rules as getPricingErrors() in frontend/src/components/PricingRules.jsx:
     *  - min ≤ max, date to ≥ date from
     *  - tier within the ad's [min_guests, capacity]
     *  - tiers in the same section do not overlap (whole numbers: 30–80 and 81–150 is OK, 20–50 and 50–100 is not)
     *  - band: price per performance, no guest count
     *
     * @param  list<array<string, mixed>>  $rules  validated pricing rules
     * @param  array<string, mixed>  $ad  validated ad fields (type, min_guests, capacity)
     * @return void
     *
     * @throws ValidationException  with an error per invalid rule field
     */
    private static function validatePricingRuleRanges(array $rules, array $ad): void
    {
        $errors   = [];
        $isBand   = ($ad['type'] ?? null) === 'band';
        $adMin    = isset($ad['min_guests']) ? (int) $ad['min_guests'] : null;
        $adMax    = isset($ad['capacity'])   ? (int) $ad['capacity']   : null;
        $sections = [];

        foreach ($rules as $i => $rule) {
            $min = isset($rule['guest_min']) ? (int) $rule['guest_min'] : null;
            $max = isset($rule['guest_max']) ? (int) $rule['guest_max'] : null;

            if ($isBand) {
                if (($rule['price_type'] ?? 'flat') !== 'flat') {
                    $errors["pricing_rules.{$i}.price_type"] = __('A band\'s price is set per performance, not per guest.');
                }
                if ($min !== null || $max !== null) {
                    $errors["pricing_rules.{$i}.guest_min"] = __('A band\'s price does not depend on the number of guests.');
                }
            }

            if ($min !== null && $max !== null && $max < $min) {
                $errors["pricing_rules.{$i}.guest_max"] = __('The maximum number of guests must be greater than or equal to the minimum.');
            }
            if ($adMin !== null && $min !== null && $min < $adMin) {
                $errors["pricing_rules.{$i}.guest_min"] = __('The minimum number of guests cannot be less than :min (the listing\'s minimum).', ['min' => $adMin]);
            }
            if ($adMax !== null && $max !== null && $max > $adMax) {
                $errors["pricing_rules.{$i}.guest_max"] = __('The maximum number of guests cannot be greater than :max (capacity).', ['max' => $adMax]);
            }

            $from = $rule['date_from'] ?? null;
            $to   = $rule['date_to'] ?? null;
            if ($from && $to && strtotime($to) < strtotime($from)) {
                $errors["pricing_rules.{$i}.date_to"] = __('The end date cannot be before the start date.');
            }

            // Overlap with earlier tiers of the same section (same days / dates / label / promo)
            if ($min !== null || $max !== null) {
                $days = array_map('intval', $rule['days_of_week'] ?? []);
                sort($days);
                $sig = json_encode([
                    $days,
                    $from ? substr((string) $from, 0, 10) : '',
                    $to ? substr((string) $to, 0, 10) : '',
                    (string) ($rule['label'] ?? ''),
                    !empty($rule['is_promotion']),
                ]);
                $lo = $min ?? 0;
                $hi = $max ?? PHP_INT_MAX;
                foreach ($sections[$sig] ?? [] as [$pLo, $pHi]) {
                    if ($lo <= $pHi && $pLo <= $hi) {
                        $errors["pricing_rules.{$i}.guest_min"] = __('The range :from–:to overlaps another price in the same section.', [
                            'from' => $min ?? 0,
                            'to'   => $max ?? '∞',
                        ]);
                        break;
                    }
                }
                $sections[$sig][] = [$lo, $hi];
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }
    }

    // Fields public endpoints never return (internal moderation / ownership)
    private const PRIVATE_FIELDS = [
        'user_id', 'status', 'rejection_reason', 'moderated_at', 'moderated_by',
        'price_summary', // helper attribute from filteredPublicAds — sent as `price`
    ];

    // Contact details are shown only on a single ad's page, not in the list
    private const CONTACT_FIELDS = ['contact_name', 'contact_phone', 'contact_email'];

    /**
     * Public view of an ad. $withContact = false for lists (so contacts cannot be harvested in bulk).
     *
     * @param  Ad  $ad
     * @param  bool  $withContact
     * @return array<string, mixed>
     */
    private function formatPublicAd(Ad $ad, bool $withContact): array
    {
        $hidden = $withContact
            ? self::PRIVATE_FIELDS
            : [...self::PRIVATE_FIELDS, ...self::CONTACT_FIELDS, 'user'];

        return array_merge($ad->makeHidden($hidden)->toArray(), [
            'is_active'    => $ad->isActive(),
            'is_sponsored' => $ad->isSponsored(),
        ]);
    }

    /**
     * Full view of an ad for its owner, with is_active and is_sponsored flags.
     *
     * @param  Ad  $ad
     * @return array<string, mixed>
     */
    private function formatAd(Ad $ad): array
    {
        return array_merge($ad->toArray(), [
            'is_active'    => $ad->isActive(),
            'is_sponsored' => $ad->isSponsored(),
        ]);
    }

    /**
     * Replaces all pricing rules of the ad with the given ones.
     *
     * @param  Ad  $ad
     * @param  list<array<string, mixed>>  $rules  validated pricing rules
     * @return void
     */
    private function syncPricingRules(Ad $ad, array $rules): void
    {
        $ad->pricingRules()->delete();

        foreach ($rules as $rule) {
            $days = $rule['days_of_week'] ?? null;
            if ($days !== null && !is_array($days)) {
                $days = [];
            }
            $days = $days ? array_values(array_filter(array_map('intval', $days), fn($d) => $d >= 0 && $d <= 6)) : null;

            $ad->pricingRules()->create([
                'label'        => $rule['label']        ?? null,
                'day_of_week'  => null,
                'days_of_week' => $days,
                'date_from'    => $rule['date_from']    ?? null,
                'date_to'      => $rule['date_to']      ?? null,
                'guest_min'    => $rule['guest_min']    ?? null,
                'guest_max'    => $rule['guest_max']    ?? null,
                'price_type'   => $rule['price_type']   ?? 'flat',
                'price'        => $rule['price'],
                'is_promotion' => !empty($rule['is_promotion']),
            ]);
        }
    }
}

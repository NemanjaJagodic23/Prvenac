<?php

namespace App\Http\Controllers;

use App\Models\Ad;
use App\Models\AdBooking;
use App\Models\AdEvent;
use App\Models\AdMedia;
use App\Models\Payment;
use App\Support\AdPricing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class AdController extends Controller
{
    public function index(Request $request)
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

    public function show(Request $request, Ad $ad)
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => __('Zabranjen pristup.')], 403);
        }

        $ad->load(['media', 'pricingRules']);

        return response()->json(['ad' => $this->formatAd($ad)]);
    }

    public function store(Request $request)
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

    public function update(Request $request, Ad $ad)
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => __('Zabranjen pristup.')], 403);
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

        // Da li se javni sadržaj zaista menja? Čuvanje bez izmena ne šalje oglas na moderaciju.
        $ad->fill($data);
        $contentChanged = $ad->isDirty()
            || self::pricingRulesSignature($ad->pricingRules) !== self::pricingRulesSignature($rules);

        // Odbijen oglas se posle izmene vraća na ponovno razmatranje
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

        // Odobren oglas posle izmene sadržaja ponovo čeka odobrenje i nije javan do tada
        $sentToModeration = $contentChanged && $ad->sendBackToModeration();

        return response()->json([
            'ad'                  => $this->formatAd($ad->load(['media', 'pricingRules'])),
            'requires_moderation' => $sentToModeration,
            'message'             => $sentToModeration
                ? __('Izmene su sačuvane i čekaju odobrenje administratora. Do tada oglas nije javno vidljiv.')
                : __('Izmene su sačuvane.'),
        ]);
    }

    // Uporediv oblik pravila cena (isti format kao syncPricingRules upisuje), za otkrivanje izmena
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

    public function destroy(Request $request, Ad $ad)
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => __('Zabranjen pristup.')], 403);
        }

        $ad->delete();

        return response()->json(['message' => __('Oglas je obrisan.')]);
    }

    public function pay(Request $request, Ad $ad)
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => __('Zabranjen pristup.')], 403);
        }

        // Ista provera kao u activateFree: plaća se samo odobren oglas (ni pending ni rejected)
        if ($ad->status !== Ad::STATUS_APPROVED) {
            return response()->json(['message' => __('Oglas mora biti odobren pre plaćanja.')], 422);
        }

        // Pravi platni sistem još nije povezan — bez simulacije se ne sme aktivirati besplatno
        if (!config('payments.simulate')) {
            return response()->json(['message' => __('Online plaćanje trenutno nije dostupno.')], 503);
        }

        $request->validate([
            'plan'      => ['required', Rule::in(array_keys(Ad::PLANS))],
            'sponsored' => 'nullable|boolean',
        ]);

        $plan      = Ad::PLANS[$request->plan];
        $months    = $plan['months'];
        $sponsored = $request->boolean('sponsored');
        $amount    = Ad::effectivePrice($request->plan, $sponsored);

        // Aktivacija (paid_until)
        $startsAt = $ad->isActive() ? $ad->paid_until : now();
        $ad->paid_until = $startsAt->copy()->addMonths($months);

        // Ako je sponzorisano — produži i sponsored_until
        if ($sponsored) {
            $sponsorStart = $ad->isSponsored() ? $ad->sponsored_until : now();
            $ad->sponsored_until = $sponsorStart->copy()->addMonths($months);
        }

        $ad->save();

        // Zapis o plaćanju
        Payment::create([
            'user_id'   => $ad->user_id,
            'ad_id'     => $ad->id,
            'plan'      => $request->plan,
            'amount'    => $amount,
            'sponsored' => $sponsored,
            'paid_at'   => now(),
        ]);

        return response()->json([
            'message' => $sponsored
                ? __('Oglas je uspešno aktiviran kao sponzorisan.')
                : __('Oglas je uspešno aktiviran.'),
            'ad'      => $this->formatAd($ad->fresh(['media', 'pricingRules'])),
        ]);
    }

    // POST /ads/{ad}/media — upload slika/videa
    public function uploadMedia(Request $request, Ad $ad)
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => __('Zabranjen pristup.')], 403);
        }

        $request->validate([
            'file' => 'required|file',
            'type' => ['required', Rule::in(['image', 'video'])],
        ], [
            'file.required' => __('Fajl nije poslat.'),
            'file.file'     => __('Fajl nije ispravno otpremljen.'),
            'file.uploaded' => __('Fajl nije otpremljen — verovatno je prevelik.'),
        ]);

        $imageCount = $ad->media()->where('type', 'image')->count();
        $videoCount = $ad->media()->where('type', 'video')->count();

        if ($request->type === 'image') {
            if ($imageCount >= AdMedia::MAX_IMAGES) {
                throw ValidationException::withMessages(['file' => __('Dozvoljeno je najviše :max slika.', ['max' => AdMedia::MAX_IMAGES])]);
            }
            $request->validate([
                'file' => ['bail', 'image', 'mimes:' . implode(',', AdMedia::IMAGE_MIMES), 'max:' . AdMedia::IMAGE_MAX_KB],
            ], [
                'file.image' => __('Fajl nije ispravna slika. Dozvoljeni su JPG, PNG, WEBP.'),
                'file.mimes' => __('Dozvoljeni su JPG, PNG, WEBP.'),
                'file.max'   => __('Slika je veća od :size MB.', ['size' => AdMedia::IMAGE_MAX_KB / 1024]),
            ]);
        } else {
            if ($videoCount >= AdMedia::MAX_VIDEOS) {
                throw ValidationException::withMessages(['file' => 'Dozvoljen je samo ' . AdMedia::MAX_VIDEOS . ' video.']);
            }
            $request->validate([
                'file' => ['bail', 'mimetypes:' . implode(',', AdMedia::VIDEO_MIMETYPES), 'max:' . AdMedia::VIDEO_MAX_KB],
            ], [
                'file.mimetypes' => __('Dozvoljeni su MP4, WEBM, MOV.'),
                'file.max'       => __('Video je veći od :size MB.', ['size' => AdMedia::VIDEO_MAX_KB / 1024]),
            ]);
        }

        $path = $request->file('file')->store("ads/{$ad->id}", 'public');

        $media = $ad->media()->create([
            'type'  => $request->type,
            'path'  => $path,
            'order' => $ad->media()->count(),
        ]);

        // Nova slika/video na odobrenom oglasu traži ponovno odobrenje
        $sentToModeration = $ad->sendBackToModeration();

        return response()->json([
            'media'               => $media->append('url'),
            'requires_moderation' => $sentToModeration,
        ], 201);
    }

    // DELETE /ads/{ad}/media/{media}
    public function deleteMedia(Request $request, Ad $ad, AdMedia $media)
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => __('Zabranjen pristup.')], 403);
        }

        // Fajl mora pripadati baš ovom oglasu — inače bi se preko svog oglasa
        // mogla obrisati tuđa slika (DELETE /ads/{moj}/media/{tudja})
        if ($media->ad_id !== $ad->id) {
            return response()->json(['message' => __('Fajl nije pronađen.')], 404);
        }

        Storage::disk('public')->delete($media->path);
        $media->delete();

        // Uklanjanje slike/videa menja javni sadržaj — oglas ponovo ide na odobrenje
        $sentToModeration = $ad->sendBackToModeration();

        return response()->json([
            'message'             => $sentToModeration
                ? __('Fajl je obrisan. Oglas čeka ponovno odobrenje administratora.')
                : __('Fajl je obrisan.'),
            'requires_moderation' => $sentToModeration,
        ]);
    }

    // GET /ads/{ad}/calendar?month=2026-04 — javni kalendar, samo za javno vidljiv oglas
    public function calendar(Request $request, Ad $ad)
    {
        if ($notPublic = $this->notPublicResponse($ad)) {
            return $notPublic;
        }

        return $this->bookedDatesResponse($request, $ad);
    }

    // GET /ads/{ad}/bookings?month=2026-04 — kalendar za vlasnika, radi i dok oglas
    // nije javan (čeka odobrenje, odbijen, istekao), da bi mogao da uređuje zauzete datume
    public function ownerCalendar(Request $request, Ad $ad)
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => __('Zabranjen pristup.')], 403);
        }

        return $this->bookedDatesResponse($request, $ad);
    }

    private function bookedDatesResponse(Request $request, Ad $ad)
    {
        $month = $request->query('month', now()->format('Y-m'));

        try {
            $from = \Carbon\Carbon::parse($month . '-01')->startOfMonth();
            $to   = $from->copy()->endOfMonth();
        } catch (\Exception $e) {
            return response()->json(['message' => __('Neispravan format meseca.')], 422);
        }

        $bookedDates = $ad->bookings()
            ->whereBetween('date', [$from, $to])
            ->pluck('date')
            ->map(fn($d) => $d->format('Y-m-d'));

        return response()->json(['booked_dates' => $bookedDates]);
    }

    /**
     * Zajednička provera za javne rute (/public, /calendar, /track): uslov je u
     * Ad::isPubliclyVisible() (odobren, paid_until > now, vlasnik nije blokiran).
     * Vraća 404 odgovor ako oglas nije javan, inače null.
     */
    private function notPublicResponse(Ad $ad): ?\Illuminate\Http\JsonResponse
    {
        return $ad->isPubliclyVisible()
            ? null
            : response()->json(['message' => __('Oglas nije aktivan.')], 404);
    }

    // POST /ads/{ad}/bookings — toggle datuma (zauzet/slobodan)
    public function toggleBooking(Request $request, Ad $ad)
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => __('Zabranjen pristup.')], 403);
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

    // GET /api/plans — paketi za oglase + status promo akcije + besplatni period
    public function plans()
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

    // POST /api/ads/{ad}/activate-free — besplatna aktivacija oglasa tokom početnog perioda
    public function activateFree(Request $request, Ad $ad)
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => __('Zabranjen pristup.')], 403);
        }

        if (!Ad::isFreeLaunchActive()) {
            return response()->json(['message' => __('Besplatan period je istekao.')], 422);
        }

        if ($ad->status !== Ad::STATUS_APPROVED) {
            return response()->json(['message' => __('Oglas još uvek nije odobren.')], 422);
        }

        // Besplatno lansiranje važi jednom po OGLASU (ne po korisniku): svaka sala/bend je
        // zaseban oglas koji prolazi moderaciju, a uvodna ponuda glasi "svi novi oglasi".
        // Iskorišćenost se pamti u ads.free_launch_used_at (ne u payments, da 0 RSD ne ulazi u prihode).
        // Zaključavanje reda sprečava da dva istovremena zahteva oba prođu proveru.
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
            return response()->json(['message' => __('Besplatna aktivacija je već iskorišćena za ovaj oglas.')], 422);
        }

        return response()->json([
            'message' => __('Oglas je aktiviran besplatno na :months meseci.', ['months' => Ad::FREE_LAUNCH_MONTHS]),
            'ad'      => $this->formatAd($ad->fresh(['media', 'pricingRules'])),
        ]);
    }

    // GET /api/ads/{ad}/public — javni prikaz jednog oglasa
    public function publicShow(Ad $ad)
    {
        if ($notPublic = $this->notPublicResponse($ad)) {
            return $notPublic;
        }

        $ad->load(['user:id,name', 'media', 'pricingRules']);

        return response()->json(['ad' => $this->formatPublicAd($ad, withContact: true)]);
    }

    // GET /api/ads/active — javni endpoint sa filterima
    public function active(Request $request)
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

    // GET /api/ads/map — sve sale koje odgovaraju filterima, bez paginacije, samo podaci za mapu.
    // Bendovi nisu lokacije, pa se ne vraćaju i ne broje kao "bez koordinata".
    public function map(Request $request)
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

    // Validirani javni filteri. Datum iz prošlosti i broj gostiju < 1 se odbijaju (422).
    private function publicFilters(Request $request): array
    {
        $request->validate([
            'date'       => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'guests'     => ['nullable', 'integer', 'min:1', 'max:100000'],
            'max_price'  => ['nullable', 'numeric', 'min:0'],
            'price_type' => ['nullable', Rule::in(['flat', 'per_guest'])],
        ], [
            'date.after_or_equal' => __('Datum ne može biti u prošlosti.'),
            'guests.min'          => __('Broj gostiju mora biti najmanje 1.'),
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
     * Aktivni oglasi koji odgovaraju filterima, sortirani (sponzorisani prvi).
     * Svaki oglas dobija atribut price_summary (AdPricing::summary za zadati datum i broj gostiju).
     * Filter cene se primenjuje u PHP-u, istom funkcijom kao cena na kartici — vidi AdPricing.
     */
    private function filteredPublicAds(array $f): \Illuminate\Support\Collection
    {
        $query = Ad::with('pricingRules')->publiclyVisible();

        // Filter po datumu — isključi sale koje su zauzete tog datuma
        if ($f['date']) {
            $query->whereDoesntHave('bookings', fn ($q) => $q->where('date', $f['date']));
        }

        // Filter po broju gostiju — kapacitet mora biti dovoljan I broj gostiju >= minimuma sale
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

    // POST /api/ads/{ad}/track — anonimno beleženje događaja (view, phone_click, email_click, map_click)
    public function track(Request $request, Ad $ad)
    {
        // Događaji se ne beleže za oglase koji nisu javno vidljivi — 404 kao i /public
        if ($notPublic = $this->notPublicResponse($ad)) {
            return $notPublic;
        }

        $request->validate([
            'event' => ['required', Rule::in(AdEvent::TYPES)],
        ]);

        $ipHash = AdEvent::hashIp($request->ip());

        // Anti-spam: ne brojimo isti event sa istog IP-a za isti oglas u poslednjih 30 minuta
        // (osim za phone/email klikove gde je svaki klik signal namere)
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

    // Validacija pravila cena (bez nje nedostajuća cena daje grešku 500)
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

    private static function pricingRuleMessages(): array
    {
        return [
            'pricing_rules.required' => __('Dodajte bar jednu cenu.'),
            'pricing_rules.min'      => __('Dodajte bar jednu cenu.'),
            'pricing_rules.*.price.required' => __('Unesite cenu.'),
            'pricing_rules.*.price.gt'       => __('Cena mora biti veća od 0.'),
        ];
    }

    // Bend nema kapacitet ni minimum gostiju — ta polja se za bend ignorišu
    private static function normalizeForType(array $data, ?string $type): array
    {
        if ($type === 'band') {
            $data['capacity']   = null;
            $data['min_guests'] = null;
        }
        return $data;
    }

    // Ista pravila kao getPricingErrors() u frontend/src/components/PricingRules.jsx:
    //  - min ≤ max, datum do ≥ datum od
    //  - nivo u okviru [min_guests, capacity] oglasa
    //  - nivoi u istoj sekciji se ne preklapaju (celi brojevi: 30–80 i 81–150 je OK, 20–50 i 50–100 nije)
    //  - bend: cena po nastupu, bez broja gostiju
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
                    $errors["pricing_rules.{$i}.price_type"] = __('Cena benda se zadaje po nastupu, ne po gostu.');
                }
                if ($min !== null || $max !== null) {
                    $errors["pricing_rules.{$i}.guest_min"] = __('Cena benda ne zavisi od broja gostiju.');
                }
            }

            if ($min !== null && $max !== null && $max < $min) {
                $errors["pricing_rules.{$i}.guest_max"] = __('Maksimalan broj gostiju mora biti veći ili jednak minimalnom.');
            }
            if ($adMin !== null && $min !== null && $min < $adMin) {
                $errors["pricing_rules.{$i}.guest_min"] = __('Minimum gostiju ne može biti manji od :min (minimum oglasa).', ['min' => $adMin]);
            }
            if ($adMax !== null && $max !== null && $max > $adMax) {
                $errors["pricing_rules.{$i}.guest_max"] = __('Maksimum gostiju ne može biti veći od :max (kapacitet).', ['max' => $adMax]);
            }

            $from = $rule['date_from'] ?? null;
            $to   = $rule['date_to'] ?? null;
            if ($from && $to && strtotime($to) < strtotime($from)) {
                $errors["pricing_rules.{$i}.date_to"] = __('Krajnji datum ne može biti pre početnog.');
            }

            // Preklapanje sa prethodnim nivoima iste sekcije (isti dani / datumi / naziv / promo)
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
                        $errors["pricing_rules.{$i}.guest_min"] = __('Opseg :from–:to se preklapa sa drugom cenom u istoj sekciji.', [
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

    // Polja koja javni endpointi nikad ne vraćaju (interna moderacija / vlasništvo)
    private const PRIVATE_FIELDS = [
        'user_id', 'status', 'rejection_reason', 'moderated_at', 'moderated_by',
        'price_summary', // pomoćni atribut iz filteredPublicAds — šalje se kao `price`
    ];

    // Kontakt se prikazuje samo na stranici jednog oglasa, ne u listi
    private const CONTACT_FIELDS = ['contact_name', 'contact_phone', 'contact_email'];

    // Javni prikaz oglasa. $withContact = false za liste (da se kontakti ne mogu masovno preuzeti)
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

    private function formatAd(Ad $ad): array
    {
        return array_merge($ad->toArray(), [
            'is_active'    => $ad->isActive(),
            'is_sponsored' => $ad->isSponsored(),
        ]);
    }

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

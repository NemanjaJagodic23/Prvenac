<?php

namespace App\Http\Controllers;

use App\Models\Ad;
use App\Models\AdBooking;
use App\Models\AdEvent;
use App\Models\AdMedia;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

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
            return response()->json(['message' => 'Zabranjen pristup.'], 403);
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
        ]);

        $ad = $request->user()->ads()->create($data);

        $this->syncPricingRules($ad, $request->input('pricing_rules', []));

        return response()->json(['ad' => $this->formatAd($ad->load(['media', 'pricingRules']))], 201);
    }

    public function update(Request $request, Ad $ad)
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Zabranjen pristup.'], 403);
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
        ]);

        // Ako je oglas bio odbijen, izmena ga vraća na ponovno razmatranje
        if ($ad->status === Ad::STATUS_REJECTED) {
            $data['status']           = Ad::STATUS_PENDING;
            $data['rejection_reason'] = null;
            $data['moderated_at']     = null;
            $data['moderated_by']     = null;
        }

        $ad->update($data);

        $this->syncPricingRules($ad, $request->input('pricing_rules', []));

        return response()->json(['ad' => $this->formatAd($ad->load(['media', 'pricingRules']))]);
    }

    public function destroy(Request $request, Ad $ad)
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Zabranjen pristup.'], 403);
        }

        $ad->delete();

        return response()->json(['message' => 'Oglas je obrisan.']);
    }

    public function pay(Request $request, Ad $ad)
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Zabranjen pristup.'], 403);
        }

        if ($ad->status === Ad::STATUS_REJECTED) {
            return response()->json(['message' => 'Oglas je odbijen i ne može se aktivirati.'], 422);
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
                ? 'Oglas je uspešno aktiviran kao sponzorisan.'
                : 'Oglas je uspešno aktiviran.',
            'ad'      => $this->formatAd($ad->fresh(['media', 'pricingRules'])),
        ]);
    }

    // POST /ads/{ad}/media — upload slika/videa
    public function uploadMedia(Request $request, Ad $ad)
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Zabranjen pristup.'], 403);
        }

        $request->validate([
            'file' => 'required|file',
            'type' => ['required', Rule::in(['image', 'video'])],
        ]);

        $imageCount = $ad->media()->where('type', 'image')->count();
        $videoCount = $ad->media()->where('type', 'video')->count();

        if ($request->type === 'image') {
            if ($imageCount >= 10) {
                return response()->json(['message' => 'Maksimalan broj slika je 10.'], 422);
            }
            $request->validate([
                'file' => 'image|mimes:jpeg,jpg,png,webp|max:10240',
            ]);
        } else {
            if ($videoCount >= 1) {
                return response()->json(['message' => 'Dozvoljeno je samo 1 video.'], 422);
            }
            $request->validate([
                'file' => 'mimetypes:video/mp4,video/webm,video/quicktime|max:204800',
            ]);
        }

        $path = $request->file('file')->store("ads/{$ad->id}", 'public');

        $media = $ad->media()->create([
            'type'  => $request->type,
            'path'  => $path,
            'order' => $ad->media()->count(),
        ]);

        return response()->json(['media' => $media->append('url')], 201);
    }

    // DELETE /ads/{ad}/media/{media}
    public function deleteMedia(Request $request, Ad $ad, AdMedia $media)
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Zabranjen pristup.'], 403);
        }

        Storage::disk('public')->delete($media->path);
        $media->delete();

        return response()->json(['message' => 'Fajl je obrisan.']);
    }

    // GET /ads/{ad}/calendar?month=2026-04
    public function calendar(Request $request, Ad $ad)
    {
        $month = $request->query('month', now()->format('Y-m'));

        try {
            $from = \Carbon\Carbon::parse($month . '-01')->startOfMonth();
            $to   = $from->copy()->endOfMonth();
        } catch (\Exception $e) {
            return response()->json(['message' => 'Neispravan format meseca.'], 422);
        }

        $bookedDates = $ad->bookings()
            ->whereBetween('date', [$from, $to])
            ->pluck('date')
            ->map(fn($d) => $d->format('Y-m-d'));

        return response()->json(['booked_dates' => $bookedDates]);
    }

    // POST /ads/{ad}/bookings — toggle datuma (zauzet/slobodan)
    public function toggleBooking(Request $request, Ad $ad)
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Zabranjen pristup.'], 403);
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
                'label'           => $plan['label'],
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
                'ends_at' => $isPromo ? Ad::promoEndsAt()->toIso8601String() : null,
            ],
            'free_launch' => [
                'active'  => $isFreeLaunch,
                'months'  => Ad::FREE_LAUNCH_MONTHS,
                'ends_at' => $isFreeLaunch ? Ad::freeLaunchEndsAt()->toIso8601String() : null,
            ],
            'currency' => 'RSD',
        ]);
    }

    // POST /api/ads/{ad}/activate-free — besplatna aktivacija oglasa tokom početnog perioda
    public function activateFree(Request $request, Ad $ad)
    {
        if ($ad->user_id !== $request->user()->id) {
            return response()->json(['message' => 'Zabranjen pristup.'], 403);
        }

        if (!Ad::isFreeLaunchActive()) {
            return response()->json(['message' => 'Besplatan period je istekao.'], 422);
        }

        if ($ad->status !== Ad::STATUS_APPROVED) {
            return response()->json(['message' => 'Oglas još uvek nije odobren.'], 422);
        }

        $startsAt = $ad->isActive() ? $ad->paid_until : now();
        $ad->paid_until = $startsAt->copy()->addMonths(Ad::FREE_LAUNCH_MONTHS);
        $ad->save();

        return response()->json([
            'message' => 'Oglas je aktiviran besplatno na ' . Ad::FREE_LAUNCH_MONTHS . ' meseci.',
            'ad'      => $this->formatAd($ad->fresh(['media', 'pricingRules'])),
        ]);
    }

    // GET /api/ads/{ad}/public — javni prikaz jednog oglasa
    public function publicShow(Ad $ad)
    {
        if ($ad->status !== Ad::STATUS_APPROVED || !$ad->isActive()) {
            return response()->json(['message' => 'Oglas nije aktivan.'], 404);
        }

        $ad->load(['user:id,name', 'media', 'pricingRules']);

        return response()->json(['ad' => $this->formatPublicAd($ad, withContact: true)]);
    }

    // GET /api/ads/active — javni endpoint sa filterima
    public function active(Request $request)
    {
        $query = Ad::with(['media', 'pricingRules'])
            ->where('status', Ad::STATUS_APPROVED)
            ->where('paid_until', '>', now());

        // Filter po datumu — isključi sale koje su zauzete tog datuma
        if ($date = $request->query('date')) {
            $query->whereDoesntHave('bookings', fn($q) => $q->where('date', $date));
        }

        // Filter po broju gostiju — kapacitet mora biti dovoljan I broj gostiju >= minimuma sale
        if ($guests = $request->query('guests')) {
            $guests = (int) $guests;
            $query->where(fn($q) => $q->whereNull('capacity')->orWhere('capacity', '>=', $guests));
            $query->where(fn($q) => $q->whereNull('min_guests')->orWhere('min_guests', '<=', $guests));
        }

        // Filter po maksimalnoj ceni — može da se ograniči na per_guest ili flat
        if ($maxPrice = $request->query('max_price')) {
            $maxPrice  = (float) $maxPrice;
            $priceType = $request->query('price_type');
            $query->whereHas('pricingRules', function ($q2) use ($maxPrice, $priceType) {
                $q2->where('price', '<=', $maxPrice);
                if (in_array($priceType, ['per_guest', 'flat'], true)) {
                    $q2->where('price_type', $priceType);
                }
            });
        }

        // Filter po tipu proslave
        if ($eventType = $request->query('event_type')) {
            $query->whereJsonContains('event_types', $eventType);
        }

        // Filter po gradu
        if ($city = $request->query('city')) {
            $query->where('location', $city);
        }

        // Filter po tipu oglasa (venue/band)
        if ($type = $request->query('type')) {
            if (in_array($type, array_keys(Ad::TYPES), true)) {
                $query->where('type', $type);
            }
        }

        // Sponzorisani prvi, pa po datumu plaćanja desc
        $perPage = min(50, max(1, (int) $request->query('per_page', 12)));

        $paginated = $query
            ->orderByRaw('CASE WHEN sponsored_until IS NOT NULL AND sponsored_until > ? THEN 0 ELSE 1 END', [now()])
            ->latest('paid_until')
            ->paginate($perPage);

        $ads = collect($paginated->items())->map(fn($ad) => $this->formatPublicAd($ad, withContact: false));

        return response()->json([
            'ads' => $ads,
            'meta' => [
                'current_page' => $paginated->currentPage(),
                'last_page'    => $paginated->lastPage(),
                'per_page'     => $paginated->perPage(),
                'total'        => $paginated->total(),
            ],
        ]);
    }

    // POST /api/ads/{ad}/track — anonimno beleženje događaja (view, phone_click, email_click, map_click)
    public function track(Request $request, Ad $ad)
    {
        // Ne logujemo događaje za oglase koji nisu javno vidljivi
        if ($ad->status !== Ad::STATUS_APPROVED || !$ad->isActive()) {
            return response()->json(['ok' => true]);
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

    // Polja koja javni endpointi nikad ne vraćaju (interna moderacija / vlasništvo)
    private const PRIVATE_FIELDS = [
        'user_id', 'status', 'rejection_reason', 'moderated_at', 'moderated_by',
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

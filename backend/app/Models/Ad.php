<?php

namespace App\Models;

use App\Observers\AdObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[ObservedBy([AdObserver::class])]
class Ad extends Model
{
    protected $fillable = [
        'user_id', 'type', 'status', 'rejection_reason', 'moderated_at', 'moderated_by',
        'title', 'content', 'paid_until', 'sponsored_until',
        'location', 'address', 'latitude', 'longitude',
        'capacity', 'min_guests', 'event_types', 'amenities',
        'contact_name', 'contact_phone', 'contact_email',
    ];

    public const TYPES = [
        'venue' => 'Venue',
        'band'  => 'Band',
    ];

    public const STATUS_PENDING  = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    public const STATUSES = [
        self::STATUS_PENDING  => 'Pending',
        self::STATUS_APPROVED => 'Approved',
        self::STATUS_REJECTED => 'Rejected',
    ];

    protected $casts = [
        'paid_until'      => 'datetime',
        'sponsored_until' => 'datetime',
        'free_launch_used_at' => 'datetime',
        'moderation_paused_at' => 'datetime',
        'moderated_at'    => 'datetime',
        'event_types'     => 'array',
        'amenities'       => 'array',
        'latitude'        => 'float',
        'longitude'       => 'float',
    ];

    public const VENUE_AMENITIES = [
        'food'             => ['label' => 'Food',           'icon' => '🍽️'],
        'drinks'           => ['label' => 'Drinks',            'icon' => '🥂'],
        'music'            => ['label' => 'Music / DJ',     'icon' => '🎵'],
        'decoration'       => ['label' => 'Decoration',      'icon' => '🌸'],
        'photographer'     => ['label' => 'Photographer',        'icon' => '📸'],
        'cake'             => ['label' => 'Cake',           'icon' => '🎂'],
        'parking'          => ['label' => 'Parking',         'icon' => '🅿️'],
        'valet'            => ['label' => 'Valet parking',   'icon' => '🚗'],
        'waiters'          => ['label' => 'Waiters',        'icon' => '🧑‍🍳'],
        'bar'              => ['label' => 'Open bar',    'icon' => '🍸'],
        'sound_system'     => ['label' => 'Sound system',       'icon' => '🔊'],
        'lighting'         => ['label' => 'Professional lighting', 'icon' => '💡'],
        'projector'        => ['label' => 'Projector and screen',    'icon' => '📽️'],
        'wifi'             => ['label' => 'WiFi',            'icon' => '📶'],
        'airconditioning'  => ['label' => 'Air conditioning',           'icon' => '❄️'],
        'accommodation'    => ['label' => 'Accommodation',         'icon' => '🏨'],
        'garden'           => ['label' => 'Garden',           'icon' => '🌳'],
        'kids_animator'    => ['label' => 'Children\'s entertainer','icon' => '🎈'],
        'security'         => ['label' => 'Security',     'icon' => '🛡️'],
    ];

    public const BAND_AMENITIES = [
        'live_vocal'         => ['label' => 'Live vocals',         'icon' => '🎤'],
        'dj_set'             => ['label' => 'DJ set',              'icon' => '🎧'],
        'mc'                 => ['label' => 'MC / Host',       'icon' => '🗣️'],
        'sound_system'       => ['label' => 'Sound system',           'icon' => '🔊'],
        'lighting'           => ['label' => 'Professional lighting','icon' => '💡'],
        'smoke_machine'      => ['label' => 'Smoke machine',       'icon' => '💨'],
        'custom_playlist'    => ['label' => 'Custom playlist',  'icon' => '🎵'],
        'serbian_repertoire' => ['label' => 'Serbian repertoire',    'icon' => '🇷🇸'],
        'english_repertoire' => ['label' => 'English repertoire',  'icon' => '🇬🇧'],
        'folk_traditional'   => ['label' => 'Folk / traditional', 'icon' => '🪗'],
        'wedding_specialists'=> ['label' => 'Wedding specialists','icon' => '💍'],
        'jazz_swing'         => ['label' => 'Jazz / Swing',        'icon' => '🎷'],
        'rock_pop'           => ['label' => 'Rock / Pop',          'icon' => '🎸'],
        'own_equipment'      => ['label' => 'Own equipment',    'icon' => '🎛️'],
        'transport_included' => ['label' => 'Transport included',  'icon' => '🚐'],
    ];

    // All amenities combined (for validation)
    public const AMENITIES = self::VENUE_AMENITIES + self::BAND_AMENITIES;

    public const EVENT_TYPES = [
        'wedding'        => 'Wedding',
        'birthday_child' => 'Children\'s birthday',
        'birthday_adult' => 'Private celebration',
        'corporate'      => 'Corporate event',
        'baptism'        => 'Christening',
        'prom'           => 'Prom',
        'anniversary'    => 'Anniversary',
    ];

    // Listing plan prices in dinars (RSD)
    public const PLANS = [
        'monthly'     => ['label' => '1 month',  'price' => 1000, 'months' => 1],
        'quarterly'   => ['label' => '3 months', 'price' => 2500, 'months' => 3],
        'semi_annual' => ['label' => '6 months', 'price' => 4500, 'months' => 6],
        'annual'      => ['label' => '1 year', 'price' => 8000, 'months' => 12],
    ];

    // End of the launch offers (50% discount and free launch) — the single source of truth for both.
    // The boundary is exclusive: the offers apply up to and including 31.12.2026 and expire on 1.1.2027 at 00:00.
    // Fixed date: it used to be "January 1st of next year from today", so the offer never expired.
    public const LAUNCH_OFFERS_END = '2027-01-01 00:00:00';

    public static function launchOffersEndAt(): \Carbon\Carbon
    {
        return \Carbon\Carbon::parse(self::LAUNCH_OFFERS_END);
    }

    // Promo offer — 50% off until New Year 2027.
    public static function promoEndsAt(): \Carbon\Carbon
    {
        return self::launchOffersEndAt();
    }

    public static function isPromoActive(): bool
    {
        return \Carbon\Carbon::now()->isBefore(self::promoEndsAt());
    }

    public static function effectivePrice(string $planKey, bool $sponsored = false): int
    {
        $base = self::PLANS[$planKey]['price'] ?? 0;
        if (self::isPromoActive()) {
            $base = (int) round($base * 0.5);
        }
        return $sponsored ? $base * 2 : $base;
    }

    // Launch free period — all new ads are activated for free for 6 months
    public const FREE_LAUNCH_MONTHS = 6;

    public static function freeLaunchEndsAt(): \Carbon\Carbon
    {
        // The free period lasts up to and including 31 December 2026.
        return self::launchOffersEndAt();
    }

    public static function isFreeLaunchActive(): bool
    {
        return \Carbon\Carbon::now()->isBefore(self::freeLaunchEndsAt());
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function media(): HasMany
    {
        return $this->hasMany(AdMedia::class)->orderBy('order');
    }

    public function pricingRules(): HasMany
    {
        return $this->hasMany(AdPricingRule::class);
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(AdBooking::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(AdEvent::class);
    }

    public function isActive(): bool
    {
        return $this->paid_until !== null && $this->paid_until->isFuture();
    }

    public function isSponsored(): bool
    {
        return $this->sponsored_until !== null && $this->sponsored_until->isFuture();
    }

    /**
     * The single public visibility condition — used by the public list, the map, the public ad page
     * and admin statistics: approved, paid (paid_until in the future) and owner not blocked.
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query
            ->where('ads.status', self::STATUS_APPROVED)
            ->where('ads.paid_until', '>', now())
            ->whereHas('user', fn (Builder $q) => $q->whereNull('blocked_at'));
    }

    // Counts as sponsored only if the ad is also publicly visible
    public function scopePubliclySponsored(Builder $query): Builder
    {
        return $query->publiclyVisible()->where('ads.sponsored_until', '>', now());
    }

    /**
     * Sends an approved ad back to moderation after a content change. Until an administrator
     * approves it again, the ad is not public (the old version is not shown publicly either).
     * Returns true if the status was changed.
     */
    public function sendBackToModeration(): bool
    {
        if ($this->status !== self::STATUS_APPROVED) {
            return false;
        }

        $this->forceFill([
            'status'           => self::STATUS_PENDING,
            'rejection_reason' => null,
            'moderated_at'     => null,
            'moderated_by'     => null,
            // Paid time must not run while the ad is waiting: the moment it was taken down is stored,
            // but only for an ad that was active at the time (an inactive one has nothing to lose)
            'moderation_paused_at' => $this->isActive() ? now() : null,
        ])->save();

        return true;
    }

    /**
     * On re-approval, gives back the time spent waiting: paid_until (and sponsored_until,
     * if sponsorship was active when the ad was taken down) is extended by the length of the pause.
     * The pause also runs through a possible rejection — the extension is granted only once the ad is approved.
     */
    public function resumeAfterModeration(): void
    {
        $pausedAt = $this->moderation_paused_at;
        if ($pausedAt === null) {
            return;
        }

        $seconds = (int) $pausedAt->diffInSeconds(now(), true);

        if ($this->paid_until !== null) {
            $this->paid_until = $this->paid_until->copy()->addSeconds($seconds);
        }
        if ($this->sponsored_until !== null && $this->sponsored_until->greaterThan($pausedAt)) {
            $this->sponsored_until = $this->sponsored_until->copy()->addSeconds($seconds);
        }

        $this->moderation_paused_at = null;
    }

    public function isPubliclyVisible(): bool
    {
        return $this->status === self::STATUS_APPROVED
            && $this->isActive()
            && $this->user !== null
            && !$this->user->isBlocked();
    }
}

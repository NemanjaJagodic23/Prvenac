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
        'venue' => 'Sala',
        'band'  => 'Bend',
    ];

    public const STATUS_PENDING  = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    public const STATUSES = [
        self::STATUS_PENDING  => 'Na čekanju',
        self::STATUS_APPROVED => 'Odobren',
        self::STATUS_REJECTED => 'Odbijen',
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
        'food'             => ['label' => 'Hrana',           'icon' => '🍽️'],
        'drinks'           => ['label' => 'Piće',            'icon' => '🥂'],
        'music'            => ['label' => 'Muzika / DJ',     'icon' => '🎵'],
        'decoration'       => ['label' => 'Dekoracija',      'icon' => '🌸'],
        'photographer'     => ['label' => 'Fotograf',        'icon' => '📸'],
        'cake'             => ['label' => 'Torta',           'icon' => '🎂'],
        'parking'          => ['label' => 'Parking',         'icon' => '🅿️'],
        'valet'            => ['label' => 'Valet parking',   'icon' => '🚗'],
        'waiters'          => ['label' => 'Konobari',        'icon' => '🧑‍🍳'],
        'bar'              => ['label' => 'Otvoreni bar',    'icon' => '🍸'],
        'sound_system'     => ['label' => 'Ozvučenje',       'icon' => '🔊'],
        'lighting'         => ['label' => 'Profesionalna rasveta', 'icon' => '💡'],
        'projector'        => ['label' => 'Projektor i platno',    'icon' => '📽️'],
        'wifi'             => ['label' => 'WiFi',            'icon' => '📶'],
        'airconditioning'  => ['label' => 'Klima',           'icon' => '❄️'],
        'accommodation'    => ['label' => 'Smeštaj',         'icon' => '🏨'],
        'garden'           => ['label' => 'Bašta',           'icon' => '🌳'],
        'kids_animator'    => ['label' => 'Animator za decu','icon' => '🎈'],
        'security'         => ['label' => 'Obezbeđenje',     'icon' => '🛡️'],
    ];

    public const BAND_AMENITIES = [
        'live_vocal'         => ['label' => 'Vokal uživo',         'icon' => '🎤'],
        'dj_set'             => ['label' => 'DJ set',              'icon' => '🎧'],
        'mc'                 => ['label' => 'MC / Voditelj',       'icon' => '🗣️'],
        'sound_system'       => ['label' => 'Ozvučenje',           'icon' => '🔊'],
        'lighting'           => ['label' => 'Profesionalna rasveta','icon' => '💡'],
        'smoke_machine'      => ['label' => 'Mašina za dim',       'icon' => '💨'],
        'custom_playlist'    => ['label' => 'Playlista po želji',  'icon' => '🎵'],
        'serbian_repertoire' => ['label' => 'Srpski repertoar',    'icon' => '🇷🇸'],
        'english_repertoire' => ['label' => 'Engleski repertoar',  'icon' => '🇬🇧'],
        'folk_traditional'   => ['label' => 'Narodna / tradicija', 'icon' => '🪗'],
        'wedding_specialists'=> ['label' => 'Specijalisti za svadbe','icon' => '💍'],
        'jazz_swing'         => ['label' => 'Jazz / Swing',        'icon' => '🎷'],
        'rock_pop'           => ['label' => 'Rock / Pop',          'icon' => '🎸'],
        'own_equipment'      => ['label' => 'Sopstvena oprema',    'icon' => '🎛️'],
        'transport_included' => ['label' => 'Transport uključen',  'icon' => '🚐'],
    ];

    // Sve amenities kombinovane (za validaciju)
    public const AMENITIES = self::VENUE_AMENITIES + self::BAND_AMENITIES;

    public const EVENT_TYPES = [
        'wedding'        => 'Svadba',
        'birthday_child' => 'Dečiji rođendan',
        'birthday_adult' => 'Privatna proslava',
        'corporate'      => 'Korporativna proslava',
        'baptism'        => 'Krštenje',
        'prom'           => 'Matura',
        'anniversary'    => 'Godišnjica',
    ];

    // Cene oglasnih paketa u dinarima (RSD)
    public const PLANS = [
        'monthly'     => ['label' => '1 mesec',  'price' => 1000, 'months' => 1],
        'quarterly'   => ['label' => '3 meseca', 'price' => 2500, 'months' => 3],
        'semi_annual' => ['label' => '6 meseci', 'price' => 4500, 'months' => 6],
        'annual'      => ['label' => '1 godina', 'price' => 8000, 'months' => 12],
    ];

    // Kraj uvodnih akcija (50% popusta i besplatno lansiranje) — jedini izvor istine za obe.
    // Granica je isključiva: akcije važe zaključno sa 31.12.2026, ističu 1.1.2027. u 00:00.
    // Fiksan datum: ranije je bilo "1. januar sledeće godine od danas", pa akcija nikad nije isticala.
    public const LAUNCH_OFFERS_END = '2027-01-01 00:00:00';

    public static function launchOffersEndAt(): \Carbon\Carbon
    {
        return \Carbon\Carbon::parse(self::LAUNCH_OFFERS_END);
    }

    // Promo akcija — 50% popusta do Nove 2027. godine.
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

    // Početni besplatni period — svi novi oglasi se aktiviraju besplatno na 6 meseci
    public const FREE_LAUNCH_MONTHS = 6;

    public static function freeLaunchEndsAt(): \Carbon\Carbon
    {
        // Besplatan period traje zaključno sa 31. decembrom 2026.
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
     * Jedini uslov javne vidljivosti — koriste ga javna lista, mapa, javna strana oglasa
     * i admin statistika: odobren, plaćen (paid_until u budućnosti) i vlasnik nije blokiran.
     */
    public function scopePubliclyVisible(Builder $query): Builder
    {
        return $query
            ->where('ads.status', self::STATUS_APPROVED)
            ->where('ads.paid_until', '>', now())
            ->whereHas('user', fn (Builder $q) => $q->whereNull('blocked_at'));
    }

    // Sponzorisan se računa samo ako je oglas i javno vidljiv
    public function scopePubliclySponsored(Builder $query): Builder
    {
        return $query->publiclyVisible()->where('ads.sponsored_until', '>', now());
    }

    /**
     * Vraća odobren oglas na moderaciju posle izmene sadržaja. Dok ga administrator
     * ponovo ne odobri, oglas nije javan (javno se ne prikazuje ni stara verzija).
     * Vraća true ako je status promenjen.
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
            // Plaćeno vreme ne sme da teče dok oglas čeka: pamti se trenutak skidanja,
            // ali samo za oglas koji je tada bio aktivan (neaktivan nema šta da izgubi)
            'moderation_paused_at' => $this->isActive() ? now() : null,
        ])->save();

        return true;
    }

    /**
     * Pri ponovnom odobravanju vraća vreme provedeno na čekanju: paid_until (i sponsored_until,
     * ako je sponzorstvo bilo aktivno u trenutku skidanja) produžava se za trajanje pauze.
     * Pauza traje i kroz eventualno odbijanje — produženje se dobija tek kad je oglas odobren.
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

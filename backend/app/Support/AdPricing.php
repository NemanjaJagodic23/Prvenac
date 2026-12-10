<?php

namespace App\Support;

use App\Models\AdPricingRule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Jedino mesto gde se računa koja cena oglasa važi za zadate uslove.
 *
 * Koristi se i za filter cene u /api/ads/active i za cenu na kartici oglasa:
 * backend šalje sažetak (`price`) uz svaki oglas, pa frontend ne računa cenu sam
 * i filter i kartica ne mogu da se razilaze.
 *
 * Filter cene se zato radi u PHP-u, a ne u SQL-u: pravila zavise od dana u nedelji
 * (JSON niz), perioda, opsega gostiju i od toga da posebno pravilo (npr. subotnje)
 * isključuje opšte. Ta logika u SQL-u bi bila druga kopija ove funkcije.
 */
class AdPricing
{
    /**
     * Pravila koja važe za zadate uslove.
     *
     * - pravila čiji je period istekao (date_to pre danas) se nikad ne računaju
     * - sa brojem gostiju: samo pravila čiji opseg guest_min/guest_max obuhvata taj broj
     * - sa datumom: samo pravila koja važe tog dana (dan u nedelji i period); ako tog
     *   dana važi posebno pravilo (dani/period), opšta pravila otpadaju. Promocije ostaju.
     *
     * @param  Collection<int, AdPricingRule>  $rules
     */
    public static function applicableRules(Collection $rules, ?string $date = null, ?int $guests = null): Collection
    {
        $today = Carbon::today()->toDateString();

        $applicable = $rules->filter(fn ($r) => !$r->date_to || $r->date_to->toDateString() >= $today);

        if ($guests) {
            $applicable = $applicable->filter(fn ($r) =>
                ($r->guest_min === null || $guests >= $r->guest_min) &&
                ($r->guest_max === null || $guests <= $r->guest_max)
            );
        }

        if ($date) {
            $applicable = $applicable->filter(fn ($r) => self::appliesToDate($r, $date));

            $hasSpecific = $applicable->contains(fn ($r) => !$r->is_promotion && self::isDateSpecific($r));
            if ($hasSpecific) {
                $applicable = $applicable->filter(fn ($r) => $r->is_promotion || self::isDateSpecific($r));
            }
        }

        return $applicable->values();
    }

    /**
     * Sažetak cene za karticu i filter. null ako nijedno pravilo ne važi.
     *
     * - flat:      opseg cena za veče
     * - per_guest: opseg cena po gostu (+ from_guests ako važi tek od nekog broja gostiju)
     * - total:     ukupna cena uporediva sa budžetom. Sa brojem gostiju: cena za veče
     *              ili cena po gostu × broj gostiju. Bez broja gostiju: samo cena za veče.
     */
    public static function summary(Collection $rules, ?string $date = null, ?int $guests = null): ?array
    {
        $applicable = self::applicableRules($rules, $date, $guests);
        if ($applicable->isEmpty()) {
            return null;
        }

        $flat     = $applicable->where('price_type', '!=', 'per_guest');
        $perGuest = $applicable->where('price_type', 'per_guest');

        // toBase(): obične kolekcije brojeva (Eloquent kolekcija ne može da spaja brojeve)
        $flatPrices  = $flat->toBase()->map(fn ($r) => (float) $r->price)->values();
        $guestPrices = $perGuest->toBase()->map(fn ($r) => (float) $r->price)->values();

        $totals = $guests
            ? $flatPrices->merge($guestPrices->map(fn ($p) => $p * $guests))
            : $flatPrices;

        // "za 80+ gostiju" — samo ako sva pravila po gostu imaju donju granicu
        $fromGuests = null;
        if ($perGuest->isNotEmpty() && $perGuest->every(fn ($r) => $r->guest_min > 1)) {
            $fromGuests = (int) $perGuest->min('guest_min');
        }

        return [
            'flat'      => self::range($flatPrices),
            'per_guest' => $guestPrices->isEmpty() ? null : [
                ...self::range($guestPrices),
                'from_guests' => $fromGuests,
            ],
            'total'     => self::range($totals),
            'guests'    => $guests,
            // Promocija se ističe samo kad je izabran datum
            'has_promo' => $date !== null && $applicable->contains(fn ($r) => $r->is_promotion),
        ];
    }

    /**
     * Da li oglas upada u budžet.
     *
     * - price_type=flat:      najniža cena za veče ≤ max
     * - price_type=per_guest: najniža cena po gostu ≤ max (max je tada iznos po gostu)
     * - bez tipa ("Bilo koja"): ukupna cena ≤ max. Bez broja gostiju to su samo cene
     *   za veče, jer se cena po gostu ne može porediti sa budžetom za celo veče.
     */
    public static function withinBudget(?array $summary, float $max, ?string $priceType): bool
    {
        if ($summary === null) {
            return false;
        }

        $range = match ($priceType) {
            'flat'      => $summary['flat'],
            'per_guest' => $summary['per_guest'],
            default     => $summary['total'],
        };

        return $range !== null && $range['min'] <= $max;
    }

    public static function appliesToDate(AdPricingRule $rule, string $date): bool
    {
        $dayOfWeek = Carbon::parse($date)->dayOfWeek; // 0 = nedelja, isto kao u JS-u

        $days = $rule->days_of_week;
        if (is_array($days) && count($days) > 0) {
            if (!in_array($dayOfWeek, array_map('intval', $days), true)) {
                return false;
            }
        } elseif ($rule->day_of_week !== null && $rule->day_of_week !== '') {
            // stari format: jedan dan
            if ((int) $rule->day_of_week !== $dayOfWeek) {
                return false;
            }
        }

        if ($rule->date_from && $date < $rule->date_from->toDateString()) {
            return false;
        }
        if ($rule->date_to && $date > $rule->date_to->toDateString()) {
            return false;
        }

        return true;
    }

    private static function isDateSpecific(AdPricingRule $rule): bool
    {
        $hasDays = is_array($rule->days_of_week) && count($rule->days_of_week) > 0;
        $hasLegacyDay = $rule->day_of_week !== null && $rule->day_of_week !== '';

        return $hasDays || $hasLegacyDay || $rule->date_from || $rule->date_to;
    }

    private static function range(Collection $values): ?array
    {
        return $values->isEmpty() ? null : ['min' => $values->min(), 'max' => $values->max()];
    }
}

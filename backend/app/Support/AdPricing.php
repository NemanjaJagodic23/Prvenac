<?php

namespace App\Support;

use App\Models\AdPricingRule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The only place that works out which ad price applies to the given conditions.
 *
 * Used both for the price filter in /api/ads/active and for the price on the ad card:
 * the backend sends a summary (`price`) with each ad, so the frontend does not compute the price itself
 * and the filter and the card cannot disagree.
 *
 * The price filter therefore runs in PHP, not in SQL: the rules depend on the day of the week
 * (JSON array), the period, the guest range and on a special rule (e.g. a Saturday one)
 * overriding the general ones. That logic in SQL would be a second copy of this function.
 */
class AdPricing
{
    /**
     * Rules that apply to the given conditions.
     *
     * - rules whose period has ended (date_to before today) are never counted
     * - with a guest count: only rules whose guest_min/guest_max range includes that number
     * - with a date: only rules that apply on that day (day of week and period); if a special
     *   rule (days/period) applies that day, the general rules drop out. Promotions stay.
     *
     * @param  Collection<int, AdPricingRule>  $rules
     * @param  string|null  $date  Y-m-d
     * @param  int|null  $guests
     * @return Collection<int, AdPricingRule>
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
     * Price summary for the card and the filter. null if no rule applies.
     *
     * - flat:      price range for the evening
     * - per_guest: price range per guest (+ from_guests if it applies only from some guest count)
     * - total:     total price comparable with the budget. With a guest count: the evening price
     *              or the per-guest price × guest count. Without a guest count: evening prices only.
     *
     * @param  Collection<int, AdPricingRule>  $rules
     * @param  string|null  $date  Y-m-d
     * @param  int|null  $guests
     * @return array{flat: ?array{min: float, max: float}, per_guest: ?array{min: float, max: float, from_guests: ?int}, total: ?array{min: float, max: float}, guests: ?int, has_promo: bool}|null
     */
    public static function summary(Collection $rules, ?string $date = null, ?int $guests = null): ?array
    {
        $applicable = self::applicableRules($rules, $date, $guests);
        if ($applicable->isEmpty()) {
            return null;
        }

        $flat     = $applicable->where('price_type', '!=', 'per_guest');
        $perGuest = $applicable->where('price_type', 'per_guest');

        // toBase(): plain collections of numbers (an Eloquent collection cannot merge numbers)
        $flatPrices  = $flat->toBase()->map(fn ($r) => (float) $r->price)->values();
        $guestPrices = $perGuest->toBase()->map(fn ($r) => (float) $r->price)->values();

        $totals = $guests
            ? $flatPrices->merge($guestPrices->map(fn ($p) => $p * $guests))
            : $flatPrices;

        // "for 80+ guests" — only if all per-guest rules have a lower bound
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
            // A promotion is highlighted only when a date is selected
            'has_promo' => $date !== null && $applicable->contains(fn ($r) => $r->is_promotion),
        ];
    }

    /**
     * Whether the ad fits the budget.
     *
     * - price_type=flat:      lowest evening price ≤ max
     * - price_type=per_guest: lowest per-guest price ≤ max (max is then an amount per guest)
     * - no type ("Any"):      total price ≤ max. Without a guest count these are evening
     *   prices only, because a per-guest price cannot be compared with a budget for the whole evening.
     *
     * @param  array<string, mixed>|null  $summary  output of summary()
     * @param  float  $max  budget in RSD
     * @param  string|null  $priceType  flat|per_guest|null
     * @return bool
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

    /**
     * Whether the rule applies on the date: day of the week (or the old single-day field) and period.
     *
     * @param  AdPricingRule  $rule
     * @param  string  $date  Y-m-d
     * @return bool
     */
    public static function appliesToDate(AdPricingRule $rule, string $date): bool
    {
        $dayOfWeek = Carbon::parse($date)->dayOfWeek; // 0 = Sunday, same as in JS

        $days = $rule->days_of_week;
        if (is_array($days) && count($days) > 0) {
            if (!in_array($dayOfWeek, array_map('intval', $days), true)) {
                return false;
            }
        } elseif ($rule->day_of_week !== null && $rule->day_of_week !== '') {
            // old format: a single day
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

    /**
     * Whether the rule is limited to certain days or a period (a "special" rule).
     *
     * @param  AdPricingRule  $rule
     * @return bool
     */
    private static function isDateSpecific(AdPricingRule $rule): bool
    {
        $hasDays = is_array($rule->days_of_week) && count($rule->days_of_week) > 0;
        $hasLegacyDay = $rule->day_of_week !== null && $rule->day_of_week !== '';

        return $hasDays || $hasLegacyDay || $rule->date_from || $rule->date_to;
    }

    /**
     * Lowest and highest value.
     *
     * @param  Collection<int, float>  $values
     * @return array{min: float, max: float}|null  null for an empty collection
     */
    private static function range(Collection $values): ?array
    {
        return $values->isEmpty() ? null : ['min' => $values->min(), 'max' => $values->max()];
    }
}

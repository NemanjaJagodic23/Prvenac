<?php

namespace App\Services;

use App\Models\Ad;
use App\Models\User;
use App\Repositories\AdRepository;
use App\Support\ServiceResult;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * The owner's work with their ads: list, create, update, delete, plus the rules
 * shared by those actions (pricing rules, band fields). Ownership is checked by the
 * form requests (OwnedAdRequest) before a service is called.
 */
class AdService
{
    public function __construct(
        private readonly AdRepository $ads,
        private readonly AdModerationService $moderation,
    ) {
    }

    /**
     * The user's ads with statistics (last 30 days and in total), newest first.
     *
     * @param  User  $user
     * @return Collection<int, Ad>
     */
    public function listForOwner(User $user): Collection
    {
        return $this->ads->forOwnerWithStats($user, AdStatsService::since(30));
    }

    /**
     * The ad with the relations the owner's view needs.
     *
     * @param  Ad  $ad
     * @return Ad
     */
    public function loadForOwner(Ad $ad): Ad
    {
        return $this->ads->loadForOwner($ad);
    }

    /**
     * Creates an ad (status pending) with its pricing rules.
     *
     * @param  User  $user
     * @param  array<string, mixed>  $data  validated fields, including pricing_rules
     * @return Ad  with media and pricing rules loaded
     *
     * @throws ValidationException  invalid pricing rule ranges
     */
    public function create(User $user, array $data): Ad
    {
        [$data, $rules] = $this->splitPricingRules($data, $data['type'] ?? 'venue');

        $ad = $this->ads->createForUser($user, $data);
        $this->ads->replacePricingRules($ad, $this->pricingRuleRows($rules));

        return $this->ads->loadForOwner($ad);
    }

    /**
     * Updates an ad and replaces its pricing rules.
     *
     * A rejected ad goes back to pending; an approved ad whose public content changed
     * goes back to moderation and is not public until it is approved again.
     *
     * @param  Ad  $ad
     * @param  array<string, mixed>  $data  validated fields, including pricing_rules
     * @return ServiceResult  data: the ad; meta.requires_moderation: whether it was sent back to moderation
     *
     * @throws ValidationException  invalid pricing rule ranges
     */
    public function update(Ad $ad, array $data): ServiceResult
    {
        [$data, $rules] = $this->splitPricingRules($data, $data['type'] ?? $ad->type);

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

        $this->ads->save($ad);
        $this->ads->replacePricingRules($ad, $this->pricingRuleRows($rules));

        // An approved ad waits for approval again after its content changes and is not public until then
        $sentToModeration = $contentChanged && $this->moderation->sendBackToModeration($ad);

        return new ServiceResult(
            $this->ads->loadForOwner($ad),
            $sentToModeration
                ? __('Your changes have been saved and are awaiting administrator approval. Until then, the listing is not publicly visible.')
                : __('Your changes have been saved.'),
            ['requires_moderation' => $sentToModeration],
        );
    }

    /**
     * Deletes the ad; AdObserver removes its files.
     *
     * @param  Ad  $ad
     * @return ServiceResult  message only
     */
    public function delete(Ad $ad): ServiceResult
    {
        $this->ads->delete($ad);

        return new ServiceResult(message: __('The listing has been deleted.'));
    }

    /**
     * Separates the pricing rules from the ad fields, clears the fields a band does not have
     * and checks the rule ranges.
     *
     * @param  array<string, mixed>  $data
     * @param  string|null  $type
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}  [ad fields, pricing rules]
     *
     * @throws ValidationException
     */
    private function splitPricingRules(array $data, ?string $type): array
    {
        $rules = $data['pricing_rules'] ?? [];
        unset($data['pricing_rules']);

        $data = self::normalizeForType($data, $type);
        self::validatePricingRuleRanges($rules, $data);

        return [$data, $rules];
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
     * Comparable form of the pricing rules (same format pricingRuleRows produces), to detect changes.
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
            $r = $r instanceof Model ? $r->toArray() : (array) $r;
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
     * Pricing rules from the request in the format they are stored in.
     *
     * @param  list<array<string, mixed>>  $rules  validated pricing rules
     * @return list<array<string, mixed>>
     */
    private function pricingRuleRows(array $rules): array
    {
        $rows = [];

        foreach ($rules as $rule) {
            $days = $rule['days_of_week'] ?? null;
            if ($days !== null && !is_array($days)) {
                $days = [];
            }
            $days = $days ? array_values(array_filter(array_map('intval', $days), fn ($d) => $d >= 0 && $d <= 6)) : null;

            $rows[] = [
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
            ];
        }

        return $rows;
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
}

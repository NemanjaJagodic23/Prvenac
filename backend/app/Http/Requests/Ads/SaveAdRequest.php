<?php

namespace App\Http\Requests\Ads;

use App\Models\Ad;
use Illuminate\Validation\Rule;

/**
 * Creating (POST /api/ads) and updating (PUT /api/ads/{ad}) an ad with its pricing rules.
 * The pricing rule ranges are checked afterwards in AdService.
 */
class SaveAdRequest extends OwnedAdRequest
{
    /**
     * Validation rules, including the pricing rules (without them a missing price causes a 500 error).
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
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
    public function messages(): array
    {
        return [
            'pricing_rules.required'         => __('Add at least one price.'),
            'pricing_rules.min'              => __('Add at least one price.'),
            'pricing_rules.*.price.required' => __('Enter a price.'),
            'pricing_rules.*.price.gt'       => __('The price must be greater than 0.'),
        ];
    }
}

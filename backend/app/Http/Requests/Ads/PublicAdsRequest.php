<?php

namespace App\Http\Requests\Ads;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Public filters of /api/ads/active and /api/ads/map. A past date and a guest count < 1 are rejected (422).
 * The remaining query parameters (city, type, event_type, page, per_page) are read in PublicAdService.
 */
class PublicAdsRequest extends FormRequest
{
    /**
     * Public endpoint.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'date'       => ['nullable', 'date_format:Y-m-d', 'after_or_equal:today'],
            'guests'     => ['nullable', 'integer', 'min:1', 'max:100000'],
            'max_price'  => ['nullable', 'numeric', 'min:0'],
            'price_type' => ['nullable', Rule::in(['flat', 'per_guest'])],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'date.after_or_equal' => __('The date cannot be in the past.'),
            'guests.min'          => __('The number of guests must be at least 1.'),
        ];
    }
}

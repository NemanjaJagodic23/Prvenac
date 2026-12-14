<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * GET /api/geocode — the address to search for and an optional city.
 */
class GeocodeRequest extends FormRequest
{
    /**
     * Any logged-in user (the route is behind auth:sanctum).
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
            'q'    => 'required|string|min:3|max:200',
            'city' => 'nullable|string|max:100',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'q.required' => __('Enter an address.'),
            'q.min'      => __('Enter at least 3 characters.'),
        ];
    }
}

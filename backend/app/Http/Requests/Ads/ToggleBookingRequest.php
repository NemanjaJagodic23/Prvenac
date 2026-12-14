<?php

namespace App\Http\Requests\Ads;

/**
 * POST /api/ads/{ad}/bookings — the date to toggle and an optional note.
 */
class ToggleBookingRequest extends OwnedAdRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'date' => 'required|date_format:Y-m-d',
            'note' => 'nullable|string|max:255',
        ];
    }
}

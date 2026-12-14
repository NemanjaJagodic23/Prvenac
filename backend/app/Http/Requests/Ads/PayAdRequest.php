<?php

namespace App\Http\Requests\Ads;

use App\Models\Ad;
use Illuminate\Validation\Rule;

/**
 * POST /api/ads/{ad}/pay — the chosen plan and whether the ad is sponsored.
 */
class PayAdRequest extends OwnedAdRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'plan'      => ['required', Rule::in(array_keys(Ad::PLANS))],
            'sponsored' => 'nullable|boolean',
        ];
    }
}

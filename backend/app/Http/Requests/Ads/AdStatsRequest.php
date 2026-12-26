<?php

namespace App\Http\Requests\Ads;

use App\Services\AdStatsService;
use Illuminate\Validation\Rule;

/**
 * GET /api/ads/{ad}/stats — only the ad's owner; days = chart range.
 */
class AdStatsRequest extends OwnedAdRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'days' => ['nullable', 'integer', Rule::in(AdStatsService::RANGES)],
        ];
    }
}

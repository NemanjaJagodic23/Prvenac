<?php

namespace App\Http\Requests\Admin;

use App\Services\AdStatsService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Admin daily views charts (site-wide and per ad); days = chart range.
 */
class StatsRangeRequest extends FormRequest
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

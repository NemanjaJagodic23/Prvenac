<?php

namespace App\Http\Requests\Admin;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * GET /api/admin/top-ads — the sort order must be a known one; the other filters
 * (search, city, type, status, per_page) are normalized in AdminStatsService.
 */
class TopAdsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'sort' => ['nullable', Rule::in(['revenue', 'views'])],
        ];
    }
}

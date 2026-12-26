<?php

namespace App\Http\Requests\Ads;

use App\Exceptions\ServiceException;
use App\Models\AdDailyStat;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * POST /api/ads/{ad}/track — the event to record.
 */
class TrackAdRequest extends FormRequest
{
    /**
     * Events are recorded only for publicly visible ads. Checked before validation,
     * so a hidden ad answers 404 like /public, whatever the body is.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        return $this->route('ad')->isPubliclyVisible();
    }

    /**
     * @return void
     *
     * @throws ServiceException  404
     */
    protected function failedAuthorization(): void
    {
        throw new ServiceException(__('The listing is not active.'), 404);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'event' => ['required', Rule::in(array_keys(AdDailyStat::EVENT_COLUMNS))],
        ];
    }
}

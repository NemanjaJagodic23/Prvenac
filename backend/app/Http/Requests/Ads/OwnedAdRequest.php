<?php

namespace App\Http\Requests\Ads;

use App\Exceptions\ServiceException;
use App\Models\Ad;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A request on an ad from the {ad} route parameter that only its owner may make.
 * The owner check runs before validation, so someone else's ad always gets 403, never 422.
 */
class OwnedAdRequest extends FormRequest
{
    /**
     * Only the owner of the ad. Without an {ad} route parameter (creating an ad) anyone logged in.
     *
     * @return bool
     */
    public function authorize(): bool
    {
        $ad = $this->route('ad');

        return !$ad instanceof Ad || $ad->user_id === $this->user()?->id;
    }

    /**
     * Same response as for the other business-rule errors.
     *
     * @return void
     *
     * @throws ServiceException  403
     */
    protected function failedAuthorization(): void
    {
        throw new ServiceException(__('Access denied.'), 403);
    }

    /**
     * No fields to validate by default.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}

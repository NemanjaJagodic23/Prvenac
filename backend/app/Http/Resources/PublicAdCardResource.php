<?php

namespace App\Http\Resources;

use App\Models\Ad;
use Illuminate\Http\Request;

/**
 * An ad in the public list: like PublicAdResource, but without contact details and owner
 * (so contacts cannot be harvested in bulk), with the price summary for the filters used.
 *
 * @mixin Ad
 */
class PublicAdCardResource extends PublicAdResource
{
    // Contact details are shown only on a single ad's page, not in the list
    private const CONTACT_FIELDS = ['contact_name', 'contact_phone', 'contact_email'];

    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return array_merge(parent::toArray($request), [
            'price'       => $this->getAttribute('price_summary'),
            'has_pricing' => $this->pricingRules->isNotEmpty(),
        ]);
    }

    /**
     * Fields left out of the response.
     *
     * @return list<string>
     */
    protected function hiddenFields(): array
    {
        return [...self::PRIVATE_FIELDS, ...self::CONTACT_FIELDS, 'user'];
    }
}

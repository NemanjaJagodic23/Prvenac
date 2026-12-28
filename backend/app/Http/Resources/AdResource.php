<?php

namespace App\Http\Resources;

use App\Models\Ad;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Full view of an ad for its owner: all fields, the loaded relations (media, pricing rules)
 * and statistics, plus is_active and is_sponsored.
 *
 * @mixin Ad
 */
class AdResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = array_merge($this->resource->toArray(), [
            'is_active'    => $this->isActive(),
            'is_sponsored' => $this->isSponsored(),
        ]);

        // Counter sums from the owner's list (AdRepository::forOwnerWithStats): SUM gives a string or null
        foreach (['views_30d', 'phone_30d', 'email_30d', 'views_total', 'phone_total', 'email_total'] as $key) {
            if (array_key_exists($key, $data)) {
                $data[$key] = (int) $data[$key];
            }
        }

        return $data;
    }
}

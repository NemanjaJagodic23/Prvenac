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
        return array_merge($this->resource->toArray(), [
            'is_active'    => $this->isActive(),
            'is_sponsored' => $this->isSponsored(),
        ]);
    }
}

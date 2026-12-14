<?php

namespace App\Http\Resources;

use App\Models\Ad;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A venue on the map: only what the map pin and its popup need.
 *
 * @mixin Ad
 */
class MapAdResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'           => $this->id,
            'title'        => $this->title,
            'address'      => $this->address,
            'location'     => $this->location,
            'latitude'     => $this->latitude,
            'longitude'    => $this->longitude,
            'is_sponsored' => $this->isSponsored(),
            'thumbnail'    => $this->media->first()?->url,
        ];
    }
}

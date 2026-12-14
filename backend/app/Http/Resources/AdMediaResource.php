<?php

namespace App\Http\Resources;

use App\Models\AdMedia;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An image or video of an ad, with its public URL.
 *
 * @mixin AdMedia
 */
class AdMediaResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'         => $this->id,
            'ad_id'      => $this->ad_id,
            'type'       => $this->type,
            'path'       => $this->path,
            'order'      => $this->order,
            'url'        => $this->url,
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

<?php

namespace App\Http\Resources\Admin;

use App\Models\Ad;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A row in the admin ads list (loaded with owner, revenue and payments_count).
 * "Active" and "sponsored" use the public visibility condition.
 *
 * @mixin Ad
 */
class AdminAdResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $visible = $this->isPubliclyVisible();

        return [
            'id'             => $this->id,
            'type'           => $this->type,
            'title'          => $this->title,
            'location'       => $this->location,
            'owner'          => $this->user?->name,
            'is_sponsored'   => $visible && $this->isSponsored(),
            'is_active'      => $visible,
            'payments_count' => $this->payments_count,
            'revenue'        => round((float) ($this->revenue ?? 0), 2),
            'views_30d'      => (int) ($this->views_30d ?? 0),
            'views_total'    => (int) ($this->views_total ?? 0),
        ];
    }
}

<?php

namespace App\Http\Resources\Admin;

use App\Models\Ad;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An ad on the admin user detail page (loaded with revenue and payments_count).
 *
 * @mixin Ad
 */
class AdminUserAdResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $active = $this->status === Ad::STATUS_APPROVED && $this->isActive();

        return [
            'id'              => $this->id,
            'title'           => $this->title,
            'location'        => $this->location,
            // status: pending → "Pending", rejected → "Rejected",
            // approved → "Active" / "Expired" depending on paid_until (is_active)
            'status'          => $this->status,
            'is_active'       => $active,
            'is_sponsored'    => $active && $this->isSponsored(),
            'paid_until'      => $this->paid_until,
            'sponsored_until' => $this->sponsored_until,
            'created_at'      => $this->created_at,
            'payments_count'  => $this->payments_count,
            'revenue'         => round((float) ($this->revenue ?? 0), 2),
            'views_30d'       => (int) ($this->views_30d ?? 0),
            'views_total'     => (int) ($this->views_total ?? 0),
        ];
    }
}

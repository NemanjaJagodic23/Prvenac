<?php

namespace App\Http\Resources\Admin;

use App\Models\Ad;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An ad in the moderation queue: its content, owner, media and payment status.
 *
 * @mixin Ad
 */
class ModerationAdResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'               => $this->id,
            'type'             => $this->type,
            'status'           => $this->status,
            'title'            => $this->title,
            'content'          => $this->content,
            'location'         => $this->location,
            'address'          => $this->address,
            'latitude'         => $this->latitude,
            'longitude'        => $this->longitude,
            'capacity'         => $this->capacity,
            'min_guests'       => $this->min_guests,
            'event_types'      => $this->event_types,
            'amenities'        => $this->amenities,
            'contact_name'     => $this->contact_name,
            'contact_phone'    => $this->contact_phone,
            'contact_email'    => $this->contact_email,
            'rejection_reason' => $this->rejection_reason,
            'moderated_at'     => $this->moderated_at,
            // Payment — so the moderator can see whether the ad is already paid/sponsored
            'paid_until'       => $this->paid_until,
            'sponsored_until'  => $this->sponsored_until,
            'is_paid'          => $this->isActive(),
            'is_sponsored'     => $this->isActive() && $this->isSponsored(),
            'created_at'       => $this->created_at,
            'owner'            => $this->user ? [
                'id'    => $this->user->id,
                'name'  => $this->user->name,
                'email' => $this->user->email,
            ] : null,
            'media'            => $this->media->map(fn ($m) => [
                'id'   => $m->id,
                'type' => $m->type,
                'url'  => $m->url,
            ]),
            'pricing_rules_count' => $this->pricingRules->count(),
        ];
    }
}

<?php

namespace App\Http\Resources;

use App\Models\Ad;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Public view of a single ad, with contact details. Internal moderation and
 * ownership fields are never returned.
 *
 * @mixin Ad
 */
class PublicAdResource extends JsonResource
{
    // Fields public endpoints never return (internal moderation / ownership)
    protected const PRIVATE_FIELDS = [
        'user_id', 'status', 'rejection_reason', 'moderated_at', 'moderated_by',
        'price_summary', // helper attribute from PublicAdService — sent as `price`
    ];

    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return array_merge($this->resource->makeHidden($this->hiddenFields())->toArray(), [
            'is_active'    => $this->isActive(),
            'is_sponsored' => $this->isSponsored(),
        ]);
    }

    /**
     * Fields left out of the response.
     *
     * @return list<string>
     */
    protected function hiddenFields(): array
    {
        return self::PRIVATE_FIELDS;
    }
}

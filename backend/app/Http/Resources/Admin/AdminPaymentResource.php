<?php

namespace App\Http\Resources\Admin;

use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A payment in the admin lists, with the paying user (if loaded) and the ad.
 *
 * @mixin Payment
 */
class AdminPaymentResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'        => $this->id,
            'user'      => $this->whenLoaded('user', fn () => $this->user
                ? ['id' => $this->user->id, 'name' => $this->user->name, 'email' => $this->user->email]
                : null),
            'ad'        => $this->ad ? ['id' => $this->ad->id, 'title' => $this->ad->title] : null,
            'plan'      => $this->plan,
            'amount'    => round((float) $this->amount, 2),
            'sponsored' => $this->sponsored,
            'paid_at'   => $this->paid_at,
        ];
    }
}

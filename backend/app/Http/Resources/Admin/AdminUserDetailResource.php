<?php

namespace App\Http\Resources\Admin;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A user's details for the admin panel, with all their ads and payments.
 *
 * @mixin User
 */
class AdminUserDetailResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'name'           => $this->name,
            'email'          => $this->email,
            'is_admin'       => $this->is_admin,
            'blocked_at'     => $this->blocked_at,
            'created_at'     => $this->created_at,
            'total_spent'    => round((float) $this->payments->sum('amount'), 2),
            'payments_count' => $this->payments->count(),
            'ads'            => AdminUserAdResource::collection($this->ads),
            'payments'       => AdminPaymentResource::collection($this->payments),
        ];
    }
}

<?php

namespace App\Http\Resources\Admin;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A row in the admin users list (loaded with ads_count, payments_count and total_spent).
 *
 * @mixin User
 */
class AdminUserResource extends JsonResource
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
            'is_blocked'     => $this->blocked_at !== null,
            'ads_count'      => $this->ads_count,
            'payments_count' => $this->payments_count,
            'total_spent'    => round((float) ($this->total_spent ?? 0), 2),
            'created_at'     => $this->created_at,
        ];
    }
}

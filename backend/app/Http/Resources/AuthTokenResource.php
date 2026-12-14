<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Result of a login: the API token and the user.
 *
 * @property array{token: string, user: \App\Models\User} $resource
 */
class AuthTokenResource extends JsonResource
{
    /**
     * @param  Request  $request
     * @return array{token: string, user: UserResource}
     */
    public function toArray(Request $request): array
    {
        return [
            'token' => $this->resource['token'],
            'user'  => new UserResource($this->resource['user']),
        ];
    }
}

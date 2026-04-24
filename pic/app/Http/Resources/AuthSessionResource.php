<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AuthSessionResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'access_token' => $this['access_token'] ?? null,
            'token_type' => $this['token_type'] ?? 'Bearer',
            'expires_at' => $this['expires_at'] ?? null,
            'user' => isset($this['user']) ? new AuthUserResource($this['user']) : null,
        ];
    }
}

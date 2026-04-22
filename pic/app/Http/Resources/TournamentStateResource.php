<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TournamentStateResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'tournament' => $this['tournament'] ?? null,
            'groups' => $this['groups'] ?? [],
            'schedule' => $this['schedule'] ?? [],
            'scores' => $this['scores'] ?? [],
            'standings' => $this['standings'] ?? [],
            'ko' => $this['ko'] ?? [],
        ];
    }
}

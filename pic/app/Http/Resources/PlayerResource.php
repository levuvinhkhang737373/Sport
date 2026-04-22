<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PlayerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tournament_id' => $this->tournament_id,
            'team_id' => $this->team_id,
            'name' => $this->name,
            'shirt_number' => $this->shirt_number,
            'position' => $this->position,
            'team' => $this->whenLoaded('team', function () {
                return [
                    'id' => $this->team?->id,
                    'code' => $this->team?->code,
                    'name' => $this->team?->name,
                    'group_name' => $this->team?->group_name,
                ];
            }),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

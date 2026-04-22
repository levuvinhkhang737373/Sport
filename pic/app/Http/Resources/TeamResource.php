<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TeamResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tournament_id' => $this->tournament_id,
            'group_name' => $this->group_name,
            'code' => $this->code,
            'name' => $this->name,
            'rating' => $this->rating,
            'players_count' => $this->whenCounted('players'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

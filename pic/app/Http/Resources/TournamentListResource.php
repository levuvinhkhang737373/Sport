<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TournamentListResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'slug' => $this->slug,
            'sport_type' => $this->sport_type,
            'status' => $this->status,
            'knockout_locked_at' => $this->knockout_locked_at,
            'knockout_teams_per_group' => (int) ($this->knockout_teams_per_group ?? 2),
            'teams_count' => $this->whenCounted('teams'),
            'matches_count' => $this->whenCounted('matches'),
            'players_count' => $this->whenCounted('players'),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class MatchResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'tournament_id' => $this->tournament_id,
            'phase' => $this->phase,
            'group_name' => $this->group_name,
            'match_no' => $this->match_no,
            'stage' => $this->stage,
            'match_key' => $this->match_key,
            'slot_no' => $this->slot_no,
            'team_a_id' => $this->team_a_id,
            'team_b_id' => $this->team_b_id,
            'status' => $this->status,
            'score_a' => $this->score_a,
            'score_b' => $this->score_b,
            'score_details' => $this->score_details,
            'winner_team_id' => $this->winner_team_id,
            'lock_version' => $this->lock_version,
            'team_a' => $this->whenLoaded('teamA', function () {
                return [
                    'id' => $this->teamA?->id,
                    'code' => $this->teamA?->code,
                    'name' => $this->teamA?->name,
                    'group_name' => $this->teamA?->group_name,
                ];
            }),
            'team_b' => $this->whenLoaded('teamB', function () {
                return [
                    'id' => $this->teamB?->id,
                    'code' => $this->teamB?->code,
                    'name' => $this->teamB?->name,
                    'group_name' => $this->teamB?->group_name,
                ];
            }),
            'winner_team' => $this->whenLoaded('winner', function () {
                return [
                    'id' => $this->winner?->id,
                    'code' => $this->winner?->code,
                    'name' => $this->winner?->name,
                    'group_name' => $this->winner?->group_name,
                ];
            }),
            'created_at' => $this->created_at,
            'updated_at' => $this->updated_at,
        ];
    }
}

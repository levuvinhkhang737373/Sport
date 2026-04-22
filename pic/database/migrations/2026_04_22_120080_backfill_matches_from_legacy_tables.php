<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::table('tournaments')->whereNull('status')->update([
            'status' => 'draft',
        ]);

        $groupMatches = DB::table('group_matches')->get();
        foreach ($groupMatches as $groupMatch) {
            DB::table('matches')->updateOrInsert(
                [
                    'tournament_id' => $groupMatch->tournament_id,
                    'phase' => 'group',
                    'group_name' => $groupMatch->group_name,
                    'match_no' => $groupMatch->match_no,
                ],
                [
                    'team_a_id' => $groupMatch->team1_id,
                    'team_b_id' => $groupMatch->team2_id,
                    'stage' => null,
                    'match_key' => null,
                    'slot_no' => null,
                    'status' => ($groupMatch->score1 !== null || $groupMatch->score2 !== null) ? 'playing' : 'pending',
                    'score_a' => $groupMatch->score1 ?? 0,
                    'score_b' => $groupMatch->score2 ?? 0,
                    'score_details' => null,
                    'winner_team_id' => null,
                    'lock_version' => $groupMatch->lock_version ?? 0,
                    'created_at' => $groupMatch->created_at,
                    'updated_at' => $groupMatch->updated_at,
                ]
            );
        }

        $knockoutMatches = DB::table('knockout_matches')->get();
        foreach ($knockoutMatches as $knockoutMatch) {
            DB::table('matches')->updateOrInsert(
                [
                    'tournament_id' => $knockoutMatch->tournament_id,
                    'phase' => 'knockout',
                    'match_key' => $knockoutMatch->match_key,
                ],
                [
                    'team_a_id' => $knockoutMatch->team1_id,
                    'team_b_id' => $knockoutMatch->team2_id,
                    'group_name' => null,
                    'match_no' => null,
                    'stage' => $knockoutMatch->stage,
                    'slot_no' => $knockoutMatch->slot_no,
                    'status' => ($knockoutMatch->score1 !== null || $knockoutMatch->score2 !== null) ? 'playing' : 'pending',
                    'score_a' => $knockoutMatch->score1 ?? 0,
                    'score_b' => $knockoutMatch->score2 ?? 0,
                    'score_details' => null,
                    'winner_team_id' => $knockoutMatch->winner_team_id,
                    'lock_version' => $knockoutMatch->lock_version ?? 0,
                    'created_at' => $knockoutMatch->created_at,
                    'updated_at' => $knockoutMatch->updated_at,
                ]
            );
        }
    }

    public function down(): void
    {
        DB::table('matches')->delete();
    }
};

<?php

namespace Tests\Feature\Api;

use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\User;
use Database\Seeders\TournamentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TournamentIntegrityApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TournamentSeeder::class);
    }

    public function test_rejects_player_creation_when_team_not_in_tournament(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $tournamentA = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();
        $tournamentB = Tournament::query()->create([
            'name' => 'Tournament B',
            'slug' => 'tournament-b',
            'sport_type' => 'football',
            'status' => 'draft',
        ]);

        $teamInB = Team::query()->create([
            'tournament_id' => $tournamentB->id,
            'group_name' => 'A',
            'code' => 'B01',
            'name' => 'Team B01',
            'rating' => 5.5,
        ]);

        $response = $this->actingAs($admin)->postJson("/api/v1/tournaments/{$tournamentA->id}/teams/{$teamInB->id}/players", [
            'name' => 'Wrong Team Player',
        ]);

        $response->assertStatus(404);
    }

    public function test_rejects_group_match_with_cross_tournament_team(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $tournamentA = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();
        $teamA = $tournamentA->teams()->where('group_name', 'A')->orderBy('id')->firstOrFail();

        $tournamentB = Tournament::query()->create([
            'name' => 'Tournament B',
            'slug' => 'tournament-b-2',
            'sport_type' => 'football',
            'status' => 'draft',
        ]);

        $foreignTeam = Team::query()->create([
            'tournament_id' => $tournamentB->id,
            'group_name' => 'A',
            'code' => 'FB01',
            'name' => 'Foreign Team',
            'rating' => 6.2,
        ]);

        $response = $this->actingAs($admin)->postJson("/api/v1/tournaments/{$tournamentA->id}/matches", [
            'phase' => 'group',
            'group_name' => 'A',
            'match_no' => 50,
            'team_a_id' => $teamA->id,
            'team_b_id' => $foreignTeam->id,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('status', false)
            ->assertJsonPath('errorCode', 422);
    }

    public function test_rejects_match_with_same_team_both_sides(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();
        $teamA = $tournament->teams()->where('group_name', 'A')->orderBy('id')->firstOrFail();

        $response = $this->actingAs($admin)->postJson("/api/v1/tournaments/{$tournament->id}/matches", [
            'phase' => 'group',
            'group_name' => 'A',
            'match_no' => 60,
            'team_a_id' => $teamA->id,
            'team_b_id' => $teamA->id,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('status', false)
            ->assertJsonPath('errorCode', 422);
    }

    public function test_rejects_duplicate_group_match_number_within_tournament(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();

        $existingMatch = TournamentMatch::query()
            ->where('tournament_id', $tournament->id)
            ->where('phase', 'group')
            ->whereNotNull('group_name')
            ->whereNotNull('match_no')
            ->firstOrFail();

        $teamA = $tournament->teams()->where('group_name', $existingMatch->group_name)->orderBy('id')->firstOrFail();
        $teamB = $tournament->teams()->where('group_name', $existingMatch->group_name)->where('id', '!=', $teamA->id)->orderBy('id')->firstOrFail();

        $response = $this->actingAs($admin)->postJson("/api/v1/tournaments/{$tournament->id}/matches", [
            'phase' => 'group',
            'group_name' => $existingMatch->group_name,
            'match_no' => $existingMatch->match_no,
            'team_a_id' => $teamA->id,
            'team_b_id' => $teamB->id,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('status', false)
            ->assertJsonPath('errorCode', 422);
    }

    public function test_rejects_assignment_change_when_match_has_score_or_history(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();

        $match = TournamentMatch::query()
            ->where('tournament_id', $tournament->id)
            ->where('phase', 'group')
            ->firstOrFail();

        $this->actingAs($admin)->postJson(
            "/api/v1/tournaments/{$tournament->id}/matches/{$match->id}/score",
            ['team' => 'a', 'operation' => 'increment', 'reason' => 'for integrity test']
        )->assertStatus(200);

        $replacementTeam = $tournament->teams()
            ->where('group_name', $match->group_name)
            ->whereNotIn('id', [$match->team_a_id, $match->team_b_id])
            ->first();

        if (! $replacementTeam) {
            $replacementTeam = Team::query()->create([
                'tournament_id' => $tournament->id,
                'group_name' => $match->group_name,
                'code' => 'AX9',
                'name' => 'Replacement Team',
                'rating' => 5.0,
            ]);
        }

        $response = $this->actingAs($admin)->patchJson("/api/v1/tournaments/{$tournament->id}/matches/{$match->id}", [
            'phase' => 'group',
            'group_name' => $match->group_name,
            'match_no' => $match->match_no,
            'team_a_id' => $replacementTeam->id,
            'team_b_id' => $match->team_b_id,
            'status' => 'pending',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('status', false)
            ->assertJsonPath('errorCode', 422);
    }
}

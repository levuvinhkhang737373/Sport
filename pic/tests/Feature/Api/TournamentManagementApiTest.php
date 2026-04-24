<?php

namespace Tests\Feature\Api;

use App\Models\MatchEvent;
use App\Models\MatchProjection;
use App\Models\Tournament;
use App\Models\TournamentGroup;
use App\Models\User;
use Database\Seeders\TournamentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TournamentManagementApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TournamentSeeder::class);
    }

    public function test_authenticated_user_can_list_tournaments(): void
    {
        $member = User::factory()->create(['role' => 'member']);

        $response = $this->actingAs($member)->getJson('/api/v1/tournaments');

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 200)
            ->assertJsonStructure([
                'status',
                'message',
                'errorCode',
                'result' => [
                    '*' => ['id', 'name', 'slug', 'sport_type', 'status'],
                ],
            ]);
    }

    public function test_admin_can_create_tournament(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);

        $response = $this->actingAs($admin)->postJson('/api/v1/tournaments', [
            'name' => 'New Tournament 2026',
            'sport_type' => 'pickleball',
            'status' => 'ongoing',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 201)
            ->assertJsonPath('result.name', 'New Tournament 2026')
            ->assertJsonPath('result.sport_type', 'pickleball')
            ->assertJsonPath('result.status', 'ongoing');

        $this->assertDatabaseHas('tournaments', [
            'name' => 'New Tournament 2026',
            'sport_type' => 'pickleball',
            'status' => 'ongoing',
        ]);
    }

    public function test_member_cannot_create_tournament(): void
    {
        $member = User::factory()->create(['role' => 'member']);

        $response = $this->actingAs($member)->postJson('/api/v1/tournaments', [
            'name' => 'Member Attempt',
            'sport_type' => 'football',
        ]);

        $response->assertStatus(403);
    }

    public function test_admin_can_create_group_under_tournament(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();

        $response = $this->actingAs($admin)->postJson("/api/v1/tournaments/{$tournament->id}/groups", [
            'code' => 'Z',
            'name' => 'Bảng Z test',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 201)
            ->assertJsonPath('result.code', 'Z')
            ->assertJsonPath('result.name', 'Bảng Z test');

        $this->assertDatabaseHas('tournament_groups', [
            'tournament_id' => $tournament->id,
            'code' => 'Z',
            'name' => 'Bảng Z test',
        ]);
    }

    public function test_admin_can_update_group_under_tournament(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();
        $group = $tournament->groups()->where('code', 'A')->firstOrFail();

        $response = $this->actingAs($admin)->patchJson("/api/v1/tournaments/{$tournament->id}/groups/{$group->id}", [
            'name' => 'Bảng A cập nhật',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 200)
            ->assertJsonPath('result.id', $group->id)
            ->assertJsonPath('result.code', 'A')
            ->assertJsonPath('result.name', 'Bảng A cập nhật');

        $this->assertDatabaseHas('tournament_groups', [
            'id' => $group->id,
            'tournament_id' => $tournament->id,
            'code' => 'A',
            'name' => 'Bảng A cập nhật',
        ]);
    }

    public function test_admin_can_delete_empty_group_under_tournament(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();

        $group = TournamentGroup::query()->create([
            'tournament_id' => $tournament->id,
            'code' => 'Z',
            'name' => 'Bảng Z để xóa',
        ]);

        $response = $this->actingAs($admin)->deleteJson("/api/v1/tournaments/{$tournament->id}/groups/{$group->id}");

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 200)
            ->assertJsonPath('result', null);

        $this->assertDatabaseMissing('tournament_groups', [
            'id' => $group->id,
        ]);
    }

    public function test_admin_cannot_delete_group_when_still_has_teams(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();
        $group = $tournament->groups()->where('code', 'A')->firstOrFail();

        $response = $this->actingAs($admin)->deleteJson("/api/v1/tournaments/{$tournament->id}/groups/{$group->id}");

        $response->assertStatus(422)
            ->assertJsonPath('status', false)
            ->assertJsonPath('errorCode', 422);

        $this->assertDatabaseHas('tournament_groups', [
            'id' => $group->id,
        ]);
    }

    public function test_admin_cannot_create_team_under_missing_group(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();

        $response = $this->actingAs($admin)->postJson("/api/v1/tournaments/{$tournament->id}/teams", [
            'group_name' => 'Z',
            'code' => 'Z01',
            'name' => 'Team Z01',
            'rating' => 6.5,
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('status', false)
            ->assertJsonPath('errorCode', 422);
    }

    public function test_admin_cannot_create_group_match_under_missing_group(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();
        $teamA = $tournament->teams()->where('group_name', 'A')->orderBy('id')->firstOrFail();
        $teamB = $tournament->teams()->where('group_name', 'A')->where('id', '!=', $teamA->id)->orderBy('id')->firstOrFail();

        $response = $this->actingAs($admin)->postJson("/api/v1/tournaments/{$tournament->id}/matches", [
            'phase' => 'group',
            'group_name' => 'Z',
            'match_no' => 99,
            'team_a_id' => $teamA->id,
            'team_b_id' => $teamB->id,
            'status' => 'pending',
        ]);

        $response->assertStatus(422)
            ->assertJsonPath('status', false)
            ->assertJsonPath('errorCode', 422);
    }

    public function test_admin_can_create_team_under_tournament(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();

        $tournament->groups()->firstOrCreate(
            ['code' => 'Z'],
            ['name' => 'Bảng Z']
        );

        $response = $this->actingAs($admin)->postJson("/api/v1/tournaments/{$tournament->id}/teams", [
            'group_name' => 'Z',
            'code' => 'Z01',
            'name' => 'Team Z01',
            'rating' => 6.5,
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 201)
            ->assertJsonPath('result.group_name', 'Z')
            ->assertJsonPath('result.code', 'Z01');

        $this->assertDatabaseHas('teams', [
            'tournament_id' => $tournament->id,
            'group_name' => 'Z',
            'code' => 'Z01',
            'name' => 'Team Z01',
        ]);
    }

    public function test_admin_can_update_team_under_tournament(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();
        $team = $tournament->teams()->where('group_name', 'A')->orderBy('id')->firstOrFail();

        $tournament->groups()->firstOrCreate(
            ['code' => 'Z'],
            ['name' => 'Bảng Z']
        );

        $response = $this->actingAs($admin)->patchJson("/api/v1/tournaments/{$tournament->id}/teams/{$team->id}", [
            'group_name' => 'Z',
            'code' => 'Z99',
            'name' => 'Team Z99 Updated',
            'rating' => 9.1,
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 200)
            ->assertJsonPath('result.id', $team->id)
            ->assertJsonPath('result.group_name', 'Z')
            ->assertJsonPath('result.code', 'Z99')
            ->assertJsonPath('result.name', 'Team Z99 Updated');

        $this->assertDatabaseHas('teams', [
            'id' => $team->id,
            'tournament_id' => $tournament->id,
            'group_name' => 'Z',
            'code' => 'Z99',
            'name' => 'Team Z99 Updated',
            'rating' => 9.1,
        ]);
    }

    public function test_admin_can_delete_team_under_tournament(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();

        $team = $tournament->teams()->create([
            'group_name' => 'Z',
            'code' => 'Z98',
            'name' => 'Team Z98 Delete',
            'rating' => 6.2,
        ]);

        $response = $this->actingAs($admin)->deleteJson("/api/v1/tournaments/{$tournament->id}/teams/{$team->id}");

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 200)
            ->assertJsonPath('result', null);

        $this->assertDatabaseMissing('teams', [
            'id' => $team->id,
        ]);
    }

    public function test_admin_can_create_player_under_team(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();
        $team = $tournament->teams()->firstOrFail();

        $response = $this->actingAs($admin)->postJson("/api/v1/tournaments/{$tournament->id}/teams/{$team->id}/players", [
            'name' => 'Player 01',
            'shirt_number' => '10',
            'position' => 'striker',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 201)
            ->assertJsonPath('result.name', 'Player 01')
            ->assertJsonPath('result.team_id', $team->id);

        $this->assertDatabaseHas('players', [
            'tournament_id' => $tournament->id,
            'team_id' => $team->id,
            'name' => 'Player 01',
        ]);
    }

    public function test_admin_can_show_player_under_team(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();
        $team = $tournament->teams()->firstOrFail();

        $player = $team->players()->create([
            'tournament_id' => $tournament->id,
            'name' => 'Player Show',
            'shirt_number' => '11',
            'position' => 'setter',
        ]);

        $response = $this->actingAs($admin)->getJson("/api/v1/tournaments/{$tournament->id}/teams/{$team->id}/players/{$player->id}");

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 200)
            ->assertJsonPath('result.id', $player->id)
            ->assertJsonPath('result.name', 'Player Show')
            ->assertJsonPath('result.team_id', $team->id);
    }

    public function test_admin_can_update_player_under_team(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();
        $team = $tournament->teams()->firstOrFail();

        $player = $team->players()->create([
            'tournament_id' => $tournament->id,
            'name' => 'Player Before Update',
            'shirt_number' => '12',
            'position' => 'wing',
        ]);

        $response = $this->actingAs($admin)->patchJson("/api/v1/tournaments/{$tournament->id}/teams/{$team->id}/players/{$player->id}", [
            'name' => 'Player Updated',
            'shirt_number' => '99',
            'position' => 'captain',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 200)
            ->assertJsonPath('result.id', $player->id)
            ->assertJsonPath('result.name', 'Player Updated')
            ->assertJsonPath('result.shirt_number', '99')
            ->assertJsonPath('result.position', 'captain');

        $this->assertDatabaseHas('players', [
            'id' => $player->id,
            'tournament_id' => $tournament->id,
            'team_id' => $team->id,
            'name' => 'Player Updated',
            'shirt_number' => '99',
            'position' => 'captain',
        ]);
    }

    public function test_admin_can_delete_player_under_team(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();
        $team = $tournament->teams()->firstOrFail();

        $player = $team->players()->create([
            'tournament_id' => $tournament->id,
            'name' => 'Player Delete',
            'shirt_number' => '13',
            'position' => 'defender',
        ]);

        $response = $this->actingAs($admin)->deleteJson("/api/v1/tournaments/{$tournament->id}/teams/{$team->id}/players/{$player->id}");

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 200)
            ->assertJsonPath('result', null);

        $this->assertDatabaseMissing('players', [
            'id' => $player->id,
        ]);
    }

    public function test_admin_can_create_group_match(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();
        $teamA = $tournament->teams()->where('group_name', 'A')->orderBy('id')->firstOrFail();
        $teamB = $tournament->teams()->where('group_name', 'A')->where('id', '!=', $teamA->id)->orderBy('id')->firstOrFail();

        $response = $this->actingAs($admin)->postJson("/api/v1/tournaments/{$tournament->id}/matches", [
            'phase' => 'group',
            'group_name' => 'A',
            'match_no' => 99,
            'team_a_id' => $teamA->id,
            'team_b_id' => $teamB->id,
            'status' => 'pending',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 201)
            ->assertJsonPath('result.phase', 'group')
            ->assertJsonPath('result.match_no', 99);

        $this->assertDatabaseHas('matches', [
            'tournament_id' => $tournament->id,
            'phase' => 'group',
            'group_name' => 'A',
            'match_no' => 99,
            'team_a_id' => $teamA->id,
            'team_b_id' => $teamB->id,
        ]);
    }

    public function test_admin_can_create_knockout_match(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();

        $response = $this->actingAs($admin)->postJson("/api/v1/tournaments/{$tournament->id}/matches", [
            'phase' => 'knockout',
            'stage' => 'qf',
            'match_key' => 'custom_qf_1',
            'slot_no' => 9,
            'status' => 'pending',
        ]);

        $response->assertStatus(201)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 201)
            ->assertJsonPath('result.phase', 'knockout')
            ->assertJsonPath('result.match_key', 'custom_qf_1');

        $this->assertDatabaseHas('matches', [
            'tournament_id' => $tournament->id,
            'phase' => 'knockout',
            'match_key' => 'custom_qf_1',
            'slot_no' => 9,
        ]);
    }

    public function test_admin_can_delete_match_under_tournament(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();
        $teamA = $tournament->teams()->where('group_name', 'A')->orderBy('id')->firstOrFail();
        $teamB = $tournament->teams()->where('group_name', 'A')->where('id', '!=', $teamA->id)->orderBy('id')->firstOrFail();

        $match = $tournament->matches()->create([
            'phase' => 'group',
            'group_name' => 'A',
            'match_no' => 120,
            'team_a_id' => $teamA->id,
            'team_b_id' => $teamB->id,
            'status' => 'finished',
            'score_a' => 11,
            'score_b' => 9,
            'winner_team_id' => $teamA->id,
            'lock_version' => 3,
        ]);

        $match->scoreHistories()->create([
            'action' => 'score_update',
            'detail_data' => ['team' => 'a', 'operation' => 'increment'],
            'reason' => 'seed history',
            'actor_user_id' => $admin->id,
        ]);

        MatchEvent::query()->create([
            'tournament_id' => $tournament->id,
            'matchable_type' => $match->getMorphClass(),
            'matchable_id' => $match->id,
            'sequence_no' => 1,
            'event_type' => 'score_update',
            'team_id' => $teamA->id,
            'actor_user_id' => $admin->id,
            'metadata' => ['team' => 'a', 'operation' => 'increment'],
        ]);

        MatchProjection::query()->create([
            'tournament_id' => $tournament->id,
            'matchable_type' => $match->getMorphClass(),
            'matchable_id' => $match->id,
            'status' => 'finished',
            'score1' => 11,
            'score2' => 9,
            'winner_team_id' => $teamA->id,
            'result_type' => 'regular_time',
            'version' => 1,
            'cards_summary' => [],
            'state_snapshot' => ['timeline' => []],
        ]);

        $response = $this->actingAs($admin)->deleteJson("/api/v1/tournaments/{$tournament->id}/matches/{$match->id}");

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 200)
            ->assertJsonPath('result', null);

        $this->assertDatabaseMissing('matches', [
            'id' => $match->id,
        ]);

        $this->assertDatabaseMissing('score_histories', [
            'match_id' => $match->id,
        ]);

        $this->assertDatabaseMissing('match_events', [
            'matchable_type' => $match->getMorphClass(),
            'matchable_id' => $match->id,
        ]);

        $this->assertDatabaseMissing('match_projections', [
            'matchable_type' => $match->getMorphClass(),
            'matchable_id' => $match->id,
        ]);
    }
}

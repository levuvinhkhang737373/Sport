<?php

namespace Tests\Feature\Api;

use App\Models\ScoreHistory;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\User;
use Database\Seeders\TournamentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TournamentApiTest extends TestCase
{
    use RefreshDatabase;

    private function createPickleballTournament(string $slug = 'pickleball-state-test'): Tournament
    {
        Tournament::query()->where('slug', $slug)->delete();

        return Tournament::query()->create([
            'name' => 'Pickleball State Test',
            'slug' => $slug,
            'sport_type' => 'pickleball',
            'status' => 'ongoing',
        ]);
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TournamentSeeder::class);
    }

    public function test_current_tournament_state_returns_standard_json_response(): void
    {
        $member = User::factory()->create(['role' => 'member']);

        $response = $this->actingAs($member)->getJson('/api/v1/tournaments/current');

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 200)
            ->assertJsonStructure([
                'status',
                'message',
                'errorCode',
                'result' => [
                    'state' => ['tournament', 'groups', 'schedule', 'scores', 'standings', 'ko'],
                    'user' => ['id', 'username', 'name', 'role'],
                    'can_manage_tournament',
                ],
            ]);
    }

    public function test_admin_can_update_match_score_and_get_state(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();
        $match = TournamentMatch::query()->where('tournament_id', $tournament->id)->where('phase', 'group')->firstOrFail();

        $response = $this->actingAs($admin)->postJson(
            "/api/v1/tournaments/{$tournament->id}/matches/{$match->id}/score",
            ['team' => 'a', 'operation' => 'increment', 'reason' => 'manual score update']
        );

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 200)
            ->assertJsonStructure([
                'status',
                'message',
                'errorCode',
                'result' => ['tournament', 'groups', 'schedule', 'scores', 'standings', 'ko'],
            ]);

        $match->refresh();
        $this->assertSame(1, $match->score_a);

        $history = ScoreHistory::query()->where('match_id', $match->id)->latest('id')->first();
        $this->assertNotNull($history);
        $this->assertSame('update', $history->action);
    }

    public function test_admin_can_set_manual_scoreline_for_pickleball_match(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = $this->createPickleballTournament('pickleball-manual-scoreline');

        $teamA = $tournament->teams()->create([
            'group_name' => 'A',
            'code' => 'PMS1',
            'name' => 'Pickle Manual A',
            'rating' => 6.0,
        ]);

        $teamB = $tournament->teams()->create([
            'group_name' => 'A',
            'code' => 'PMS2',
            'name' => 'Pickle Manual B',
            'rating' => 6.0,
        ]);

        $match = $tournament->matches()->create([
            'phase' => 'group',
            'group_name' => 'A',
            'match_no' => 1,
            'team_a_id' => $teamA->id,
            'team_b_id' => $teamB->id,
            'status' => 'pending',
            'score_a' => 0,
            'score_b' => 0,
            'score_details' => null,
        ]);

        $response = $this->actingAs($admin)->postJson(
            "/api/v1/tournaments/{$tournament->id}/matches/{$match->id}/score",
            [
                'score_a' => 21,
                'score_b' => 18,
                'reason' => 'manual scoreline input',
            ]
        );

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 200);

        $match->refresh();
        $this->assertSame(21, (int) $match->score_a);
        $this->assertSame(18, (int) $match->score_b);
        $this->assertSame('finished', $match->status);
        $this->assertSame($teamA->id, $match->winner_team_id);
        $this->assertSame('manual', $match->score_details['mode'] ?? null);
        $this->assertSame(['a' => 21, 'b' => 18], $match->score_details['manual_score'] ?? []);

        $history = ScoreHistory::query()->where('match_id', $match->id)->latest('id')->first();
        $this->assertNotNull($history);
        $this->assertSame('set_score', $history->action);
    }

    public function test_admin_can_reset_and_undo_match(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();
        $match = TournamentMatch::query()->where('tournament_id', $tournament->id)->where('phase', 'group')->firstOrFail();

        $this->actingAs($admin)->postJson(
            "/api/v1/tournaments/{$tournament->id}/matches/{$match->id}/score",
            ['team' => 'a', 'operation' => 'increment', 'reason' => 'before reset']
        )->assertStatus(200);

        $this->actingAs($admin)->postJson(
            "/api/v1/tournaments/{$tournament->id}/matches/{$match->id}/reset",
            ['reason' => 'operator reset']
        )->assertStatus(200);

        $match->refresh();
        $this->assertSame(0, $match->score_a);
        $this->assertSame(0, $match->score_b);

        $this->actingAs($admin)->postJson(
            "/api/v1/tournaments/{$tournament->id}/matches/{$match->id}/undo",
            ['reason' => 'undo reset']
        )->assertStatus(200);

        $match->refresh();
        $this->assertSame(1, $match->score_a);
    }

    public function test_reset_match_requires_reason(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();
        $match = TournamentMatch::query()->where('tournament_id', $tournament->id)->where('phase', 'group')->firstOrFail();

        $response = $this->actingAs($admin)->postJson(
            "/api/v1/tournaments/{$tournament->id}/matches/{$match->id}/reset",
            []
        );

        $response->assertStatus(422)
            ->assertJsonPath('status', false)
            ->assertJsonPath('errorCode', 422);
    }

    public function test_reset_blocks_when_already_zero(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();
        $match = TournamentMatch::query()->where('tournament_id', $tournament->id)->where('phase', 'group')->firstOrFail();

        $response = $this->actingAs($admin)->postJson(
            "/api/v1/tournaments/{$tournament->id}/matches/{$match->id}/reset",
            ['reason' => 'spam reset']
        );

        $response->assertStatus(422)
            ->assertJsonPath('status', false)
            ->assertJsonPath('errorCode', 422);
    }

    public function test_pickleball_match_auto_finishes_when_team_reaches_two_set_wins(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = $this->createPickleballTournament('pickleball-auto-finish');

        $teamA = $tournament->teams()->create([
            'group_name' => 'A',
            'code' => 'PA1',
            'name' => 'Pickle Team A',
            'rating' => 6.0,
        ]);

        $teamB = $tournament->teams()->create([
            'group_name' => 'A',
            'code' => 'PB1',
            'name' => 'Pickle Team B',
            'rating' => 6.0,
        ]);

        $match = $tournament->matches()->create([
            'phase' => 'group',
            'group_name' => 'A',
            'match_no' => 1,
            'team_a_id' => $teamA->id,
            'team_b_id' => $teamB->id,
            'status' => 'pending',
            'score_a' => 0,
            'score_b' => 0,
            'score_details' => null,
        ]);

        for ($i = 0; $i < 22; $i++) {
            $this->actingAs($admin)->postJson(
                "/api/v1/tournaments/{$tournament->id}/matches/{$match->id}/score",
                ['team' => 'a', 'operation' => 'increment']
            )->assertStatus(200);
        }

        $match->refresh();
        $this->assertSame(2, (int) $match->score_a);
        $this->assertSame(0, (int) $match->score_b);
        $this->assertSame('finished', $match->status);
        $this->assertSame($teamA->id, $match->winner_team_id);
        $this->assertSame(['a' => 0, 'b' => 0], $match->score_details['current_set'] ?? []);
        $this->assertCount(2, $match->score_details['sets'] ?? []);
    }

    public function test_pickleball_scoring_is_blocked_after_match_finished(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = $this->createPickleballTournament('pickleball-block-after-finish');

        $teamA = $tournament->teams()->create([
            'group_name' => 'A',
            'code' => 'PA2',
            'name' => 'Pickle Team A2',
            'rating' => 6.2,
        ]);

        $teamB = $tournament->teams()->create([
            'group_name' => 'A',
            'code' => 'PB2',
            'name' => 'Pickle Team B2',
            'rating' => 6.1,
        ]);

        $match = $tournament->matches()->create([
            'phase' => 'group',
            'group_name' => 'A',
            'match_no' => 1,
            'team_a_id' => $teamA->id,
            'team_b_id' => $teamB->id,
            'status' => 'finished',
            'score_a' => 2,
            'score_b' => 0,
            'winner_team_id' => $teamA->id,
            'score_details' => [
                'sets' => [
                    ['a' => 11, 'b' => 0],
                    ['a' => 11, 'b' => 3],
                ],
                'current_set' => ['a' => 0, 'b' => 0],
            ],
        ]);

        $response = $this->actingAs($admin)->postJson(
            "/api/v1/tournaments/{$tournament->id}/matches/{$match->id}/score",
            ['team' => 'a', 'operation' => 'increment']
        );

        $response->assertStatus(422)
            ->assertJsonPath('status', false)
            ->assertJsonPath('errorCode', 422);
    }

    public function test_standings_ignore_unfinished_pickleball_matches(): void
    {
        $member = User::factory()->create(['role' => 'member']);
        $tournament = $this->createPickleballTournament('pickleball-standings-gating');

        $teamA = $tournament->teams()->create([
            'group_name' => 'A',
            'code' => 'PA3',
            'name' => 'Pickle Team A3',
            'rating' => 6.1,
        ]);

        $teamB = $tournament->teams()->create([
            'group_name' => 'A',
            'code' => 'PB3',
            'name' => 'Pickle Team B3',
            'rating' => 6.1,
        ]);

        $tournament->matches()->create([
            'phase' => 'group',
            'group_name' => 'A',
            'match_no' => 1,
            'team_a_id' => $teamA->id,
            'team_b_id' => $teamB->id,
            'status' => 'playing',
            'score_a' => 0,
            'score_b' => 0,
            'score_details' => [
                'sets' => [],
                'current_set' => ['a' => 8, 'b' => 7],
            ],
        ]);

        $response = $this->actingAs($member)->getJson("/api/v1/tournaments/{$tournament->id}/state");

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 200);

        $standings = $response->json('result.state.standings.A');
        $this->assertIsArray($standings);
        $this->assertCount(2, $standings);

        foreach ($standings as $row) {
            $this->assertSame(0, (int) ($row['played'] ?? -1));
            $this->assertSame(0, (int) ($row['wins'] ?? -1));
            $this->assertSame(0, (int) ($row['losses'] ?? -1));
            $this->assertSame(0, (int) ($row['points'] ?? -1));
        }
    }

    public function test_locked_knockout_propagates_winner_after_group_state_changes(): void
    {
        $member = User::factory()->create(['role' => 'member']);
        $tournament = $this->createPickleballTournament('pickleball-knockout-propagation');

        $groupAFirst = $tournament->teams()->create([
            'group_name' => 'A',
            'code' => 'A1',
            'name' => 'A1',
            'rating' => 5.0,
        ]);
        $groupASecond = $tournament->teams()->create([
            'group_name' => 'A',
            'code' => 'A2',
            'name' => 'A2',
            'rating' => 5.0,
        ]);

        $groupBFirst = $tournament->teams()->create([
            'group_name' => 'B',
            'code' => 'B1',
            'name' => 'B1',
            'rating' => 5.0,
        ]);
        $groupBSecond = $tournament->teams()->create([
            'group_name' => 'B',
            'code' => 'B2',
            'name' => 'B2',
            'rating' => 5.0,
        ]);

        $groupCFirst = $tournament->teams()->create([
            'group_name' => 'C',
            'code' => 'C1',
            'name' => 'C1',
            'rating' => 5.0,
        ]);
        $groupCSecond = $tournament->teams()->create([
            'group_name' => 'C',
            'code' => 'C2',
            'name' => 'C2',
            'rating' => 5.0,
        ]);

        $groupDFirst = $tournament->teams()->create([
            'group_name' => 'D',
            'code' => 'D1',
            'name' => 'D1',
            'rating' => 5.0,
        ]);
        $groupDSecond = $tournament->teams()->create([
            'group_name' => 'D',
            'code' => 'D2',
            'name' => 'D2',
            'rating' => 5.0,
        ]);

        $makeFinishedGroupMatch = function (string $groupName, Team $teamA, Team $teamB, int $matchNo) use ($tournament): void {
            $tournament->matches()->create([
                'phase' => 'group',
                'group_name' => $groupName,
                'match_no' => $matchNo,
                'team_a_id' => $teamA->id,
                'team_b_id' => $teamB->id,
                'status' => 'finished',
                'score_a' => 2,
                'score_b' => 0,
                'winner_team_id' => $teamA->id,
                'score_details' => [
                    'sets' => [
                        ['a' => 11, 'b' => 4],
                        ['a' => 11, 'b' => 8],
                    ],
                    'current_set' => ['a' => 0, 'b' => 0],
                ],
            ]);
        };

        $makeFinishedGroupMatch('A', $groupAFirst, $groupASecond, 1);
        $makeFinishedGroupMatch('B', $groupBFirst, $groupBSecond, 1);
        $makeFinishedGroupMatch('C', $groupCFirst, $groupCSecond, 1);
        $makeFinishedGroupMatch('D', $groupDFirst, $groupDSecond, 1);

        $qf1 = $tournament->matches()->create([
            'phase' => 'knockout',
            'stage' => 'qf',
            'match_key' => 'qf1',
            'slot_no' => 1,
            'team_a_id' => $groupAFirst->id,
            'team_b_id' => $groupBSecond->id,
            'status' => 'finished',
            'score_a' => 2,
            'score_b' => 0,
            'winner_team_id' => $groupAFirst->id,
            'score_details' => [
                'sets' => [
                    ['a' => 11, 'b' => 2],
                    ['a' => 11, 'b' => 6],
                ],
                'current_set' => ['a' => 0, 'b' => 0],
            ],
        ]);

        $qf2 = $tournament->matches()->create([
            'phase' => 'knockout',
            'stage' => 'qf',
            'match_key' => 'qf2',
            'slot_no' => 2,
            'team_a_id' => $groupBFirst->id,
            'team_b_id' => $groupASecond->id,
            'status' => 'finished',
            'score_a' => 0,
            'score_b' => 2,
            'winner_team_id' => $groupASecond->id,
            'score_details' => [
                'sets' => [
                    ['a' => 5, 'b' => 11],
                    ['a' => 8, 'b' => 11],
                ],
                'current_set' => ['a' => 0, 'b' => 0],
            ],
        ]);

        $tournament->matches()->create([
            'phase' => 'knockout',
            'stage' => 'qf',
            'match_key' => 'qf3',
            'slot_no' => 3,
            'team_a_id' => $groupCFirst->id,
            'team_b_id' => $groupDSecond->id,
            'status' => 'pending',
            'score_a' => 0,
            'score_b' => 0,
            'score_details' => null,
        ]);

        $tournament->matches()->create([
            'phase' => 'knockout',
            'stage' => 'qf',
            'match_key' => 'qf4',
            'slot_no' => 4,
            'team_a_id' => $groupDFirst->id,
            'team_b_id' => $groupCSecond->id,
            'status' => 'pending',
            'score_a' => 0,
            'score_b' => 0,
            'score_details' => null,
        ]);

        $sf1 = $tournament->matches()->create([
            'phase' => 'knockout',
            'stage' => 'sf',
            'match_key' => 'sf1',
            'slot_no' => 1,
            'status' => 'pending',
            'score_a' => 0,
            'score_b' => 0,
            'score_details' => null,
        ]);

        $tournament->matches()->create([
            'phase' => 'knockout',
            'stage' => 'sf',
            'match_key' => 'sf2',
            'slot_no' => 2,
            'status' => 'pending',
            'score_a' => 0,
            'score_b' => 0,
            'score_details' => null,
        ]);

        $tournament->matches()->create([
            'phase' => 'knockout',
            'stage' => 'f',
            'match_key' => 'f1',
            'slot_no' => 1,
            'status' => 'pending',
            'score_a' => 0,
            'score_b' => 0,
            'score_details' => null,
        ]);

        $tournament->update([
            'knockout_locked_at' => now(),
        ]);

        $response = $this->actingAs($member)->getJson("/api/v1/tournaments/{$tournament->id}/state");

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 200)
            ->assertJsonPath('result.state.ko.sf.sf1.t1', $groupAFirst->name)
            ->assertJsonPath('result.state.ko.sf.sf1.t2', $groupASecond->name);

        $sf1->refresh();
        $this->assertSame($groupAFirst->id, $sf1->team_a_id);
        $this->assertSame($groupASecond->id, $sf1->team_b_id);
        $this->assertSame('pending', $sf1->status);

        $qf1->refresh();
        $qf2->refresh();
        $this->assertSame('finished', $qf1->status);
        $this->assertSame('finished', $qf2->status);
    }

    public function test_dynamic_knockout_bracket_generation_supports_more_teams_per_group(): void
    {
        $member = User::factory()->create(['role' => 'member']);

        $slug = 'pickleball-dynamic-ko-structure';
        Tournament::query()->where('slug', $slug)->delete();

        $tournament = Tournament::query()->create([
            'name' => 'Dynamic KO Structure',
            'slug' => $slug,
            'sport_type' => 'pickleball',
            'status' => 'ongoing',
            'knockout_teams_per_group' => 3,
        ]);

        foreach (['A', 'B', 'C', 'D'] as $groupCode) {
            $tournament->groups()->create([
                'code' => $groupCode,
                'name' => 'Bảng '.$groupCode,
            ]);

            for ($teamNo = 1; $teamNo <= 3; $teamNo++) {
                $tournament->teams()->create([
                    'group_name' => $groupCode,
                    'code' => strtolower($groupCode).$teamNo,
                    'name' => $groupCode.' Team '.$teamNo,
                    'rating' => 5.0 + ($teamNo / 10),
                ]);
            }
        }

        $response = $this->actingAs($member)->getJson("/api/v1/tournaments/{$tournament->id}/state");

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 200)
            ->assertJsonPath('result.state.ko.teams_per_group', 3)
            ->assertJsonPath('result.state.ko.bracket_size', 16);

        $rounds = $response->json('result.state.ko.rounds');

        $this->assertIsArray($rounds);
        $this->assertCount(4, $rounds);
        $this->assertSame('r16', $rounds[0]['stage'] ?? null);
        $this->assertCount(8, $rounds[0]['matches'] ?? []);
        $this->assertSame('qf', $rounds[1]['stage'] ?? null);
        $this->assertCount(4, $rounds[1]['matches'] ?? []);
        $this->assertSame('sf', $rounds[2]['stage'] ?? null);
        $this->assertCount(2, $rounds[2]['matches'] ?? []);
        $this->assertSame('f', $rounds[3]['stage'] ?? null);
        $this->assertCount(1, $rounds[3]['matches'] ?? []);
    }

    public function test_pickleball_status_cannot_be_set_finished_without_winner(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = $this->createPickleballTournament('pickleball-status-finished-rule');

        $teamA = $tournament->teams()->create([
            'group_name' => 'A',
            'code' => 'PA4',
            'name' => 'Pickle Team A4',
            'rating' => 5.8,
        ]);

        $teamB = $tournament->teams()->create([
            'group_name' => 'A',
            'code' => 'PB4',
            'name' => 'Pickle Team B4',
            'rating' => 5.9,
        ]);

        $match = $tournament->matches()->create([
            'phase' => 'group',
            'group_name' => 'A',
            'match_no' => 1,
            'team_a_id' => $teamA->id,
            'team_b_id' => $teamB->id,
            'status' => 'playing',
            'score_a' => 1,
            'score_b' => 0,
            'score_details' => [
                'sets' => [
                    ['a' => 11, 'b' => 8],
                ],
                'current_set' => ['a' => 6, 'b' => 4],
            ],
        ]);

        $response = $this->actingAs($admin)->patchJson(
            "/api/v1/tournaments/{$tournament->id}/matches/{$match->id}/status",
            ['status' => 'finished']
        );

        $response->assertStatus(422)
            ->assertJsonPath('status', false)
            ->assertJsonPath('errorCode', 422);
    }

    public function test_football_standings_only_count_finished_matches(): void
    {
        $member = User::factory()->create(['role' => 'member']);

        $slug = 'football-standings-gating';
        Tournament::query()->where('slug', $slug)->delete();

        $tournament = Tournament::query()->create([
            'name' => 'Football Standings Gating',
            'slug' => $slug,
            'sport_type' => 'football',
            'status' => 'ongoing',
        ]);

        $teamA = $tournament->teams()->create([
            'group_name' => 'A',
            'code' => 'FA1',
            'name' => 'Football A1',
            'rating' => 6.0,
        ]);

        $teamB = $tournament->teams()->create([
            'group_name' => 'A',
            'code' => 'FB1',
            'name' => 'Football B1',
            'rating' => 6.0,
        ]);

        $tournament->matches()->create([
            'phase' => 'group',
            'group_name' => 'A',
            'match_no' => 1,
            'team_a_id' => $teamA->id,
            'team_b_id' => $teamB->id,
            'status' => 'finished',
            'score_a' => 2,
            'score_b' => 1,
            'winner_team_id' => $teamA->id,
            'score_details' => null,
        ]);

        $tournament->matches()->create([
            'phase' => 'group',
            'group_name' => 'A',
            'match_no' => 2,
            'team_a_id' => $teamB->id,
            'team_b_id' => $teamA->id,
            'status' => 'playing',
            'score_a' => 5,
            'score_b' => 0,
            'winner_team_id' => null,
            'score_details' => null,
        ]);

        $response = $this->actingAs($member)->getJson("/api/v1/tournaments/{$tournament->id}/state");

        $response->assertStatus(200)
            ->assertJsonPath('status', true)
            ->assertJsonPath('errorCode', 200);

        $standings = collect($response->json('result.state.standings.A'));
        $teamAStanding = $standings->firstWhere('db_id', $teamA->id);
        $teamBStanding = $standings->firstWhere('db_id', $teamB->id);

        $this->assertNotNull($teamAStanding);
        $this->assertNotNull($teamBStanding);

        $this->assertSame(1, (int) ($teamAStanding['played'] ?? 0));
        $this->assertSame(3, (int) ($teamAStanding['points'] ?? 0));
        $this->assertSame(2, (int) ($teamAStanding['gf'] ?? 0));
        $this->assertSame(1, (int) ($teamAStanding['ga'] ?? 0));

        $this->assertSame(1, (int) ($teamBStanding['played'] ?? 0));
        $this->assertSame(0, (int) ($teamBStanding['points'] ?? 0));
        $this->assertSame(1, (int) ($teamBStanding['gf'] ?? 0));
        $this->assertSame(2, (int) ($teamBStanding['ga'] ?? 0));
    }
}

<?php

namespace Tests\Feature\Api;

use App\Models\ScoreHistory;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\User;
use Database\Seeders\TournamentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TournamentApiTest extends TestCase
{
    use RefreshDatabase;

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
}

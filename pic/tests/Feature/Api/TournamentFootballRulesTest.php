<?php

namespace Tests\Feature\Api;

use App\Models\ScoreHistory;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\User;
use Database\Seeders\TournamentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TournamentFootballRulesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TournamentSeeder::class);
    }

    public function test_football_increment_and_decrement_updates_total_score(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();
        $match = TournamentMatch::query()->where('tournament_id', $tournament->id)->where('phase', 'group')->firstOrFail();

        $this->actingAs($admin)->postJson(
            "/api/v1/tournaments/{$tournament->id}/matches/{$match->id}/score",
            ['team' => 'a', 'operation' => 'increment']
        )->assertStatus(200);

        $this->actingAs($admin)->postJson(
            "/api/v1/tournaments/{$tournament->id}/matches/{$match->id}/score",
            ['team' => 'a', 'operation' => 'decrement']
        )->assertStatus(200);

        $match->refresh();
        $this->assertSame(0, $match->score_a);
    }

    public function test_member_cannot_score_match(): void
    {
        $member = User::factory()->create(['role' => 'member']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();
        $match = TournamentMatch::query()->where('tournament_id', $tournament->id)->where('phase', 'group')->firstOrFail();

        $response = $this->actingAs($member)->postJson(
            "/api/v1/tournaments/{$tournament->id}/matches/{$match->id}/score",
            ['team' => 'a', 'operation' => 'increment']
        );

        $response->assertStatus(403);
    }

    public function test_undo_creates_undo_history_record(): void
    {
        $admin = User::factory()->create(['role' => 'admin']);
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();
        $match = TournamentMatch::query()->where('tournament_id', $tournament->id)->where('phase', 'group')->firstOrFail();

        $this->actingAs($admin)->postJson(
            "/api/v1/tournaments/{$tournament->id}/matches/{$match->id}/score",
            ['team' => 'a', 'operation' => 'increment', 'reason' => 'event 1']
        )->assertStatus(200);

        $this->actingAs($admin)->postJson(
            "/api/v1/tournaments/{$tournament->id}/matches/{$match->id}/undo",
            ['reason' => 'undo event 1']
        )->assertStatus(200);

        $latest = ScoreHistory::query()->where('match_id', $match->id)->latest('id')->firstOrFail();
        $this->assertSame('undo', $latest->action);
    }
}

<?php

namespace Tests\Feature\Api;

use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\User;
use Database\Seeders\TournamentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TournamentAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(TournamentSeeder::class);
    }

    public function test_member_cannot_update_match_score(): void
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

    public function test_guest_cannot_access_current_tournament_state(): void
    {
        $response = $this->getJson('/api/v1/tournaments/current');

        $response->assertStatus(401);
    }
}

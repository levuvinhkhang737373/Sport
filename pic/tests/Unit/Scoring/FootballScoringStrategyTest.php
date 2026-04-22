<?php

namespace Tests\Unit\Scoring;

use App\Models\MatchEvent;
use App\Models\MatchProjection;
use App\Services\Scoring\FootballScoringStrategy;
use PHPUnit\Framework\TestCase;

class FootballScoringStrategyTest extends TestCase
{
    private function makeProjection(): MatchProjection
    {
        $projection = new MatchProjection();
        $projection->status = 'in_progress';
        $projection->score1 = 0;
        $projection->score2 = 0;
        $projection->cards_summary = [];

        $projection->setRelation('matchable', (object) [
            'team1_id' => 1,
            'team2_id' => 2,
        ]);

        return $projection;
    }

    private function makeEvent(array $attributes): MatchEvent
    {
        $event = new MatchEvent();
        $event->event_type = $attributes['event_type'];
        $event->team_id = $attributes['team_id'] ?? null;
        $event->player_id = $attributes['player_id'] ?? null;
        $event->decision_status = $attributes['decision_status'] ?? null;
        $event->metadata = $attributes['metadata'] ?? [];
        $event->voided_by_event_id = $attributes['voided_by_event_id'] ?? null;

        return $event;
    }

    public function test_confirmed_goal_increases_regular_score(): void
    {
        $strategy = new FootballScoringStrategy();
        $projection = $this->makeProjection();

        $strategy->applyEvent($projection, $this->makeEvent([
            'event_type' => 'goal',
            'team_id' => 1,
            'decision_status' => 'confirmed',
        ]));

        $this->assertSame(1, $projection->score1);
        $this->assertSame(0, $projection->score2);
    }

    public function test_disallowed_goal_does_not_change_score(): void
    {
        $strategy = new FootballScoringStrategy();
        $projection = $this->makeProjection();

        $strategy->applyEvent($projection, $this->makeEvent([
            'event_type' => 'goal',
            'team_id' => 1,
            'decision_status' => 'disallowed',
        ]));

        $this->assertSame(0, $projection->score1);
        $this->assertSame(0, $projection->score2);
    }

    public function test_two_yellow_cards_auto_promote_red_card(): void
    {
        $strategy = new FootballScoringStrategy();
        $projection = $this->makeProjection();

        $strategy->applyEvent($projection, $this->makeEvent([
            'event_type' => 'card',
            'player_id' => 10,
            'metadata' => ['card_type' => 'yellow'],
        ]));

        $strategy->applyEvent($projection, $this->makeEvent([
            'event_type' => 'card',
            'player_id' => 10,
            'metadata' => ['card_type' => 'yellow'],
        ]));

        $cards = $projection->cards_summary;
        $this->assertSame(2, $cards['10']['yellow']);
        $this->assertSame(1, $cards['10']['red']);
    }

    public function test_penalty_kick_updates_penalty_score_and_finalize_sets_winner(): void
    {
        $strategy = new FootballScoringStrategy();
        $projection = $this->makeProjection();
        $projection->status = 'completed';
        $projection->score1 = 1;
        $projection->score2 = 1;

        $strategy->applyEvent($projection, $this->makeEvent([
            'event_type' => 'penalty_kick',
            'team_id' => 1,
            'metadata' => ['is_scored' => true],
        ]));

        $strategy->applyEvent($projection, $this->makeEvent([
            'event_type' => 'penalty_kick',
            'team_id' => 2,
            'metadata' => ['is_scored' => true],
        ]));

        $strategy->applyEvent($projection, $this->makeEvent([
            'event_type' => 'penalty_kick',
            'team_id' => 1,
            'metadata' => ['is_scored' => true],
        ]));

        $strategy->applyEvent($projection, $this->makeEvent([
            'event_type' => 'penalty_kick',
            'team_id' => 2,
            'metadata' => ['is_scored' => true],
        ]));

        $strategy->applyEvent($projection, $this->makeEvent([
            'event_type' => 'penalty_kick',
            'team_id' => 1,
            'metadata' => ['is_scored' => true],
        ]));

        $strategy->applyEvent($projection, $this->makeEvent([
            'event_type' => 'penalty_kick',
            'team_id' => 2,
            'metadata' => ['is_scored' => false],
        ]));

        $projection->pen_score2 = $projection->pen_score2 ?? 2;

        $strategy->finalize($projection);

        $this->assertSame(3, $projection->pen_score1);
        $this->assertSame(2, $projection->pen_score2);
        $this->assertSame(1, $projection->winner_team_id);
        $this->assertSame('penalties', $projection->result_type);
    }

    public function test_walkover_sets_standard_score_and_completed_status(): void
    {
        $strategy = new FootballScoringStrategy();
        $projection = $this->makeProjection();

        $strategy->applyEvent($projection, $this->makeEvent([
            'event_type' => 'walkover',
            'team_id' => 2,
        ]));

        $this->assertSame(0, $projection->score1);
        $this->assertSame(3, $projection->score2);
        $this->assertSame(2, $projection->winner_team_id);
        $this->assertSame('walkover', $projection->result_type);
        $this->assertSame('completed', $projection->status);
    }

    public function test_score_update_event_updates_projection_scores_and_result_type(): void
    {
        $strategy = new FootballScoringStrategy();
        $projection = $this->makeProjection();

        $strategy->applyEvent($projection, $this->makeEvent([
            'event_type' => 'score_update',
            'metadata' => [
                'score1' => 4,
                'score2' => 2,
            ],
        ]));

        $this->assertSame(4, $projection->score1);
        $this->assertSame(2, $projection->score2);
        $this->assertSame('normal', $projection->result_type);
    }
}

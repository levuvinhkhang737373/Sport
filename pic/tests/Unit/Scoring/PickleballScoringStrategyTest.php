<?php

namespace Tests\Unit\Scoring;

use App\Models\MatchEvent;
use App\Models\MatchProjection;
use App\Services\Scoring\PickleballScoringStrategy;
use PHPUnit\Framework\TestCase;

class PickleballScoringStrategyTest extends TestCase
{
    private function makeProjection(): MatchProjection
    {
        $projection = new MatchProjection();
        $projection->score1 = 0;
        $projection->score2 = 0;
        $projection->state_snapshot = [
            'score_details' => [
                'sets' => [],
                'current_set' => ['a' => 0, 'b' => 0],
            ],
        ];
        $projection->setRelation('matchable', (object) [
            'team1_id' => 1,
            'team2_id' => 2,
        ]);

        return $projection;
    }

    private function makeEvent(string $team, string $operation): MatchEvent
    {
        $event = new MatchEvent();
        $event->event_type = 'score_update';
        $event->metadata = [
            'team' => $team,
            'operation' => $operation,
        ];

        return $event;
    }

    public function test_score_update_increments_current_set_points(): void
    {
        $strategy = new PickleballScoringStrategy();
        $projection = $this->makeProjection();

        $strategy->applyEvent($projection, $this->makeEvent('a', 'increment'));

        $details = $projection->state_snapshot['score_details'];
        $this->assertSame(1, $details['current_set']['a']);
        $this->assertSame(0, $details['current_set']['b']);
    }

    public function test_win_by_two_rule_closes_set_at_twelve_ten(): void
    {
        $strategy = new PickleballScoringStrategy();
        $projection = $this->makeProjection();
        $projection->state_snapshot = [
            'score_details' => [
                'sets' => [],
                'current_set' => ['a' => 10, 'b' => 10],
            ],
        ];

        $strategy->applyEvent($projection, $this->makeEvent('a', 'increment'));
        $strategy->applyEvent($projection, $this->makeEvent('a', 'increment'));

        $details = $projection->state_snapshot['score_details'];
        $this->assertSame([['a' => 12, 'b' => 10]], $details['sets']);
        $this->assertSame(['a' => 0, 'b' => 0], $details['current_set']);
        $this->assertSame(1, $projection->score1);
        $this->assertSame(0, $projection->score2);
    }

    public function test_hard_cap_fifteen_closes_set_without_two_point_gap(): void
    {
        $strategy = new PickleballScoringStrategy();
        $projection = $this->makeProjection();
        $projection->state_snapshot = [
            'score_details' => [
                'sets' => [],
                'current_set' => ['a' => 14, 'b' => 14],
            ],
        ];

        $strategy->applyEvent($projection, $this->makeEvent('a', 'increment'));

        $details = $projection->state_snapshot['score_details'];
        $this->assertSame([['a' => 15, 'b' => 14]], $details['sets']);
        $this->assertSame(['a' => 0, 'b' => 0], $details['current_set']);
        $this->assertSame(1, $projection->score1);
        $this->assertSame(0, $projection->score2);
    }
}

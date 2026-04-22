<?php

namespace Tests\Unit\Matches;

use App\Services\Matches\TieBreakerResolver;
use PHPUnit\Framework\TestCase;

class TieBreakerResolverTest extends TestCase
{
    public function test_rank_prioritizes_points_then_head_to_head_then_goal_difference_then_goals_for(): void
    {
        $resolver = new TieBreakerResolver();

        $rows = [
            [
                'id' => 'a1',
                'db_id' => 1,
                'n' => 'Team A',
                'points' => 7,
                'gd' => 2,
                'gf' => 5,
            ],
            [
                'id' => 'a2',
                'db_id' => 2,
                'n' => 'Team B',
                'points' => 7,
                'gd' => 2,
                'gf' => 6,
            ],
            [
                'id' => 'a3',
                'db_id' => 3,
                'n' => 'Team C',
                'points' => 6,
                'gd' => 3,
                'gf' => 7,
            ],
        ];

        $headToHead = [
            '1:2' => 1002,
            '2:1' => 1004,
            '1:3' => 1000,
            '3:1' => 1000,
            '2:3' => 1000,
            '3:2' => 1000,
        ];

        $ranked = $resolver->rank($rows, function (int $teamAId, int $teamBId) use ($headToHead) {
            return $headToHead["{$teamAId}:{$teamBId}"] ?? 0;
        });

        $this->assertSame(2, $ranked[0]['db_id']);
        $this->assertSame(1, $ranked[1]['db_id']);
        $this->assertSame(3, $ranked[2]['db_id']);
        $this->assertSame(1, $ranked[0]['rank']);
        $this->assertSame(2, $ranked[1]['rank']);
        $this->assertSame(3, $ranked[2]['rank']);
    }
}

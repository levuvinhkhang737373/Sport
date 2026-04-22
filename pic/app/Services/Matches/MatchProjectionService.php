<?php

namespace App\Services\Matches;

use App\Models\MatchEvent;
use App\Models\MatchProjection;
use App\Services\Scoring\FootballScoringStrategy;
use App\Services\Scoring\PickleballScoringStrategy;
use App\Services\Scoring\ScoringStrategyInterface;
use Illuminate\Database\Eloquent\Model;

class MatchProjectionService
{
    public function rebuild(Model $match): MatchProjection
    {
        $projection = MatchProjection::query()->firstOrCreate([
            'tournament_id' => $match->tournament_id,
            'matchable_type' => $match->getMorphClass(),
            'matchable_id' => $match->id,
        ], [
            'status' => 'scheduled',
            'version' => 0,
        ]);

        $projection->loadMissing('matchable');

        $events = MatchEvent::query()
            ->where('matchable_type', $match->getMorphClass())
            ->where('matchable_id', $match->id)
            ->orderBy('sequence_no')
            ->get();

        $projection->forceFill([
            'status' => 'scheduled',
            'score1' => null,
            'score2' => null,
            'et_score1' => null,
            'et_score2' => null,
            'pen_score1' => null,
            'pen_score2' => null,
            'winner_team_id' => null,
            'result_type' => null,
            'cards_summary' => [],
            'state_snapshot' => [
                'timeline' => [],
            ],
        ]);

        $strategy = $this->resolveStrategy($match->tournament->sport_type ?? 'pickleball');

        $timeline = [];
        foreach ($events as $event) {
            if ($event->voided_by_event_id !== null) {
                continue;
            }

            $strategy->applyEvent($projection, $event);

            $timeline[] = [
                'event_id' => $event->id,
                'event_type' => $event->event_type,
                'match_period' => $event->match_period,
                'base_minute' => $event->base_minute,
                'stoppage_minute' => $event->stoppage_minute,
                'team_id' => $event->team_id,
                'player_id' => $event->player_id,
                'decision_status' => $event->decision_status,
                'metadata' => $event->metadata,
            ];
        }

        $strategy->finalize($projection);

        $projection->state_snapshot = [
            'timeline' => $timeline,
        ];

        $projection->version = $events->count();
        $projection->save();

        return $projection;
    }

    private function resolveStrategy(string $sportType): ScoringStrategyInterface
    {
        if ($sportType === 'football') {
            return app(FootballScoringStrategy::class);
        }

        return app(PickleballScoringStrategy::class);
    }
}

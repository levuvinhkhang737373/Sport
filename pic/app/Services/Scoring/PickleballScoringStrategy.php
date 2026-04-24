<?php

namespace App\Services\Scoring;

use App\Models\MatchEvent;
use App\Models\MatchProjection;

class PickleballScoringStrategy implements ScoringStrategyInterface
{
    public function applyEvent(MatchProjection $projection, MatchEvent $event): void
    {
        if ($event->event_type !== 'score_update') {
            return;
        }

        $scoreDetails = $projection->state_snapshot['score_details'] ?? [
            'sets' => [],
            'current_set' => ['a' => 0, 'b' => 0],
        ];

        if (! is_array($scoreDetails)) {
            $scoreDetails = [
                'sets' => [],
                'current_set' => ['a' => 0, 'b' => 0],
            ];
        }

        $team = $event->metadata['team'] ?? null;
        $operation = $event->metadata['operation'] ?? null;

        if (! in_array($team, ['a', 'b'], true) || ! in_array($operation, ['increment', 'decrement'], true)) {
            return;
        }

        $currentSet = $scoreDetails['current_set'] ?? ['a' => 0, 'b' => 0];
        if (! is_array($currentSet)) {
            $currentSet = ['a' => 0, 'b' => 0];
        }

        $currentSet['a'] = max(0, (int) ($currentSet['a'] ?? 0));
        $currentSet['b'] = max(0, (int) ($currentSet['b'] ?? 0));

        if ($operation === 'increment') {
            $currentSet[$team]++;
        } elseif ($currentSet[$team] > 0) {
            $currentSet[$team]--;
        }

        $maxPoint = max($currentSet['a'], $currentSet['b']);
        $pointDiff = abs($currentSet['a'] - $currentSet['b']);
        $isSetFinished = ($maxPoint >= 11 && $pointDiff >= 2) || $maxPoint >= 15;

        if ($isSetFinished) {
            $sets = $scoreDetails['sets'] ?? [];
            if (! is_array($sets)) {
                $sets = [];
            }

            $sets[] = ['a' => $currentSet['a'], 'b' => $currentSet['b']];
            $scoreDetails['sets'] = $sets;

            if ($currentSet['a'] > $currentSet['b']) {
                $projection->score1 = ((int) ($projection->score1 ?? 0)) + 1;
            } else {
                $projection->score2 = ((int) ($projection->score2 ?? 0)) + 1;
            }

            $currentSet = ['a' => 0, 'b' => 0];
        }

        $scoreDetails['current_set'] = $currentSet;
        $stateSnapshot = $projection->state_snapshot ?? [];
        $stateSnapshot['score_details'] = $scoreDetails;
        $projection->state_snapshot = $stateSnapshot;
        $projection->result_type = 'normal';
    }

    public function finalize(MatchProjection $projection): void
    {
        if ($projection->winner_team_id !== null) {
            return;
        }

        if ($projection->score1 === null || $projection->score2 === null || $projection->matchable === null) {
            return;
        }

        if ($projection->score1 === $projection->score2) {
            return;
        }

        $projection->winner_team_id = $projection->score1 > $projection->score2
            ? $projection->matchable->team1_id
            : $projection->matchable->team2_id;
    }
}

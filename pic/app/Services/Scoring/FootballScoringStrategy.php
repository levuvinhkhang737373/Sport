<?php

namespace App\Services\Scoring;

use App\Models\MatchEvent;
use App\Models\MatchProjection;

class FootballScoringStrategy implements ScoringStrategyInterface
{
    public function applyEvent(MatchProjection $projection, MatchEvent $event): void
    {
        if ($event->voided_by_event_id !== null) {
            return;
        }

        if ($event->event_type === 'status_change') {
            $projection->status = $event->metadata['status'] ?? $projection->status;

            return;
        }

        if ($event->event_type === 'walkover' || $event->event_type === 'forfeit') {
            $this->applyWalkoverOrForfeit($projection, $event);

            return;
        }

        if ($event->event_type === 'score_update') {
            $this->applyScoreUpdate($projection, $event);

            return;
        }

        if ($event->event_type === 'goal') {
            $this->applyGoal($projection, $event);

            return;
        }

        if ($event->event_type === 'penalty_kick') {
            $this->applyPenaltyKick($projection, $event);

            return;
        }

        if ($event->event_type === 'card') {
            $this->applyCard($projection, $event);
        }
    }

    public function finalize(MatchProjection $projection): void
    {
        if ($projection->winner_team_id !== null) {
            return;
        }

        if ($projection->result_type === 'walkover' || $projection->result_type === 'forfeit') {
            return;
        }

        if ($projection->status !== 'completed') {
            return;
        }

        if ($projection->score1 === null || $projection->score2 === null || $projection->matchable === null) {
            return;
        }

        if ($projection->score1 > $projection->score2) {
            $projection->winner_team_id = $projection->matchable->team1_id;
            $projection->result_type ??= 'normal';

            return;
        }

        if ($projection->score2 > $projection->score1) {
            $projection->winner_team_id = $projection->matchable->team2_id;
            $projection->result_type ??= 'normal';

            return;
        }

        if ($projection->et_score1 !== null && $projection->et_score2 !== null) {
            if ($projection->et_score1 > $projection->et_score2) {
                $projection->winner_team_id = $projection->matchable->team1_id;
                $projection->result_type = 'extra_time';

                return;
            }

            if ($projection->et_score2 > $projection->et_score1) {
                $projection->winner_team_id = $projection->matchable->team2_id;
                $projection->result_type = 'extra_time';

                return;
            }
        }

        if ($projection->pen_score1 !== null && $projection->pen_score2 !== null) {
            if ($projection->pen_score1 > $projection->pen_score2) {
                $projection->winner_team_id = $projection->matchable->team1_id;
                $projection->result_type = 'penalties';

                return;
            }

            if ($projection->pen_score2 > $projection->pen_score1) {
                $projection->winner_team_id = $projection->matchable->team2_id;
                $projection->result_type = 'penalties';
            }
        }
    }

    private function applyGoal(MatchProjection $projection, MatchEvent $event): void
    {
        $decision = $event->decision_status ?? 'confirmed';
        if ($decision !== 'confirmed') {
            return;
        }

        if ($event->team_id === $projection->matchable?->team1_id) {
            $projection->score1 = ($projection->score1 ?? 0) + 1;

            return;
        }

        if ($event->team_id === $projection->matchable?->team2_id) {
            $projection->score2 = ($projection->score2 ?? 0) + 1;
        }
    }

    private function applyPenaltyKick(MatchProjection $projection, MatchEvent $event): void
    {
        if (($event->metadata['is_scored'] ?? false) !== true) {
            return;
        }

        if ($event->team_id === $projection->matchable?->team1_id) {
            $projection->pen_score1 = ($projection->pen_score1 ?? 0) + 1;

            return;
        }

        if ($event->team_id === $projection->matchable?->team2_id) {
            $projection->pen_score2 = ($projection->pen_score2 ?? 0) + 1;
        }
    }

    private function applyScoreUpdate(MatchProjection $projection, MatchEvent $event): void
    {
        $metadata = is_array($event->metadata) ? $event->metadata : [];

        if (array_key_exists('score1', $metadata)) {
            $projection->score1 = $metadata['score1'];
        }

        if (array_key_exists('score2', $metadata)) {
            $projection->score2 = $metadata['score2'];
        }

        if ($projection->score1 !== null && $projection->score2 !== null && ! in_array($projection->result_type, ['walkover', 'forfeit'], true)) {
            $projection->result_type = 'normal';
        }
    }

    private function applyCard(MatchProjection $projection, MatchEvent $event): void
    {
        $cards = $projection->cards_summary ?? [];
        $playerId = (string) ($event->player_id ?? 0);
        if ($playerId === '0') {
            return;
        }

        $player = $cards[$playerId] ?? ['yellow' => 0, 'red' => 0];

        if (($event->metadata['card_type'] ?? 'yellow') === 'red') {
            $player['red']++;
            $cards[$playerId] = $player;
            $projection->cards_summary = $cards;

            return;
        }

        $player['yellow']++;
        if ($player['yellow'] >= 2) {
            $player['red']++;
        }

        $cards[$playerId] = $player;
        $projection->cards_summary = $cards;
    }

    private function applyWalkoverOrForfeit(MatchProjection $projection, MatchEvent $event): void
    {
        $winnerTeamId = $event->team_id;
        if ($winnerTeamId === null || $projection->matchable === null) {
            return;
        }

        if ($winnerTeamId === $projection->matchable->team1_id) {
            $projection->score1 = 3;
            $projection->score2 = 0;
        } elseif ($winnerTeamId === $projection->matchable->team2_id) {
            $projection->score1 = 0;
            $projection->score2 = 3;
        }

        $projection->winner_team_id = $winnerTeamId;
        $projection->result_type = $event->event_type;
        $projection->status = 'completed';
    }
}

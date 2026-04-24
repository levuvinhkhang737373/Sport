<?php

namespace App\Services\Scoring;

use App\Models\ScoreHistory;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class MatchScoringService
{
    public function applyScore(
        Tournament $tournament,
        TournamentMatch $match,
        string $team,
        string $operation,
        ?string $reason,
        ?int $actorUserId,
    ): TournamentMatch {
        return DB::transaction(function () use ($tournament, $match, $team, $operation, $reason, $actorUserId) {
            $lockedMatch = TournamentMatch::query()
                ->whereKey($match->id)
                ->where('tournament_id', $tournament->id)
                ->lockForUpdate()
                ->firstOrFail();

            $before = $this->snapshot($lockedMatch);

            if (($tournament->sport_type ?? 'pickleball') === 'pickleball') {
                $this->applyPickleballScore($lockedMatch, $team, $operation);
            } else {
                $this->applyFootballScore($lockedMatch, $team, $operation);
            }

            $lockedMatch->winner_team_id = $this->resolveWinnerTeamId($tournament, $lockedMatch);
            $lockedMatch->status = ((int) $lockedMatch->score_a > 0 || (int) $lockedMatch->score_b > 0)
                ? 'playing'
                : 'pending';

            $after = $this->snapshot($lockedMatch);
            if ($before === $after) {
                return $lockedMatch->fresh();
            }

            $lockedMatch->lock_version = ((int) $lockedMatch->lock_version) + 1;
            $lockedMatch->save();

            $this->createHistory(
                $lockedMatch,
                'update',
                $before,
                $after,
                $reason,
                $actorUserId,
                ['team' => $team, 'operation' => $operation]
            );

            return $lockedMatch->fresh();
        });
    }

    public function resetMatch(
        Tournament $tournament,
        TournamentMatch $match,
        string $reason,
        ?int $actorUserId,
        bool $allowZeroState = false,
    ): TournamentMatch {
        return DB::transaction(function () use ($tournament, $match, $reason, $actorUserId, $allowZeroState) {
            $lockedMatch = TournamentMatch::query()
                ->whereKey($match->id)
                ->where('tournament_id', $tournament->id)
                ->lockForUpdate()
                ->firstOrFail();

            if (! $allowZeroState && $this->isZeroState($tournament, $lockedMatch)) {
                throw ValidationException::withMessages([
                    'score' => ['Trận đang ở trạng thái 0-0, không thể reset thêm.'],
                ]);
            }

            $before = $this->snapshot($lockedMatch);

            $lockedMatch->score_a = 0;
            $lockedMatch->score_b = 0;
            $lockedMatch->status = 'pending';
            $lockedMatch->winner_team_id = null;
            $lockedMatch->score_details = ($tournament->sport_type ?? 'pickleball') === 'pickleball'
                ? $this->emptyPickleballDetails()
                : null;

            $after = $this->snapshot($lockedMatch);
            $lockedMatch->lock_version = ((int) $lockedMatch->lock_version) + 1;
            $lockedMatch->save();

            $this->createHistory(
                $lockedMatch,
                'reset',
                $before,
                $after,
                $reason,
                $actorUserId,
                ['reset_scope' => 'match']
            );

            return $lockedMatch->fresh();
        });
    }

    public function undoLastAction(Tournament $tournament, TournamentMatch $match, ?string $reason, ?int $actorUserId): TournamentMatch
    {
        return DB::transaction(function () use ($tournament, $match, $reason, $actorUserId) {
            $lockedMatch = TournamentMatch::query()
                ->whereKey($match->id)
                ->where('tournament_id', $tournament->id)
                ->lockForUpdate()
                ->firstOrFail();

            $histories = ScoreHistory::query()
                ->where('match_id', $lockedMatch->id)
                ->orderByDesc('id')
                ->lockForUpdate()
                ->get();

            $targetHistory = null;
            foreach ($histories as $history) {
                if ($history->action === 'undo') {
                    continue;
                }

                $detailData = is_array($history->detail_data) ? $history->detail_data : [];
                if (($detailData['undone'] ?? false) === true) {
                    continue;
                }

                $targetHistory = $history;

                break;
            }

            if ($targetHistory === null) {
                throw ValidationException::withMessages([
                    'undo' => ['Không còn thao tác hợp lệ để hoàn tác.'],
                ]);
            }

            $targetData = is_array($targetHistory->detail_data) ? $targetHistory->detail_data : [];
            $restoreTo = $targetData['before'] ?? null;
            if (! is_array($restoreTo)) {
                throw ValidationException::withMessages([
                    'undo' => ['Không tìm thấy trạng thái trước đó để hoàn tác.'],
                ]);
            }

            $before = $this->snapshot($lockedMatch);
            $this->restoreFromSnapshot($lockedMatch, $restoreTo);
            $after = $this->snapshot($lockedMatch);
            if ($before === $after) {
                throw ValidationException::withMessages([
                    'undo' => ['Không còn thao tác hợp lệ để hoàn tác.'],
                ]);
            }

            $lockedMatch->lock_version = ((int) $lockedMatch->lock_version) + 1;
            $lockedMatch->save();

            $targetData['undone'] = true;
            $targetData['undone_at'] = now()->toIso8601String();
            $targetHistory->detail_data = $targetData;
            $targetHistory->save();

            $this->createHistory(
                $lockedMatch,
                'undo',
                $before,
                $after,
                $reason,
                $actorUserId,
                [
                    'target_history_id' => $targetHistory->id,
                    'target_action' => $targetHistory->action,
                ]
            );

            return $lockedMatch->fresh();
        });
    }

    private function applyFootballScore(TournamentMatch $match, string $team, string $operation): void
    {
        if ($team === 'a') {
            if ($operation === 'increment') {
                $match->score_a = ((int) $match->score_a) + 1;

                return;
            }

            if ((int) $match->score_a === 0) {
                throw ValidationException::withMessages([
                    'score' => ['Điểm đội A đang là 0, không thể trừ thêm.'],
                ]);
            }

            $match->score_a = ((int) $match->score_a) - 1;

            return;
        }

        if ($operation === 'increment') {
            $match->score_b = ((int) $match->score_b) + 1;

            return;
        }

        if ((int) $match->score_b === 0) {
            throw ValidationException::withMessages([
                'score' => ['Điểm đội B đang là 0, không thể trừ thêm.'],
            ]);
        }

        $match->score_b = ((int) $match->score_b) - 1;
    }

    private function applyPickleballScore(TournamentMatch $match, string $team, string $operation): void
    {
        $details = $this->normalizePickleballDetails($match->score_details);

        $currentSet = $details['current_set'];
        if ($team === 'a') {
            if ($operation === 'increment') {
                $currentSet['a']++;
            } else {
                if ($currentSet['a'] === 0) {
                    throw ValidationException::withMessages([
                        'score' => ['Điểm set hiện tại của đội A đang là 0, không thể trừ thêm.'],
                    ]);
                }
                $currentSet['a']--;
            }
        } else {
            if ($operation === 'increment') {
                $currentSet['b']++;
            } else {
                if ($currentSet['b'] === 0) {
                    throw ValidationException::withMessages([
                        'score' => ['Điểm set hiện tại của đội B đang là 0, không thể trừ thêm.'],
                    ]);
                }
                $currentSet['b']--;
            }
        }

        if (max($currentSet['a'], $currentSet['b']) >= 11 && abs($currentSet['a'] - $currentSet['b']) >= 2) {
            $details['sets'][] = [
                'a' => $currentSet['a'],
                'b' => $currentSet['b'],
            ];

            if ($currentSet['a'] > $currentSet['b']) {
                $match->score_a = ((int) $match->score_a) + 1;
            } else {
                $match->score_b = ((int) $match->score_b) + 1;
            }

            $currentSet = ['a' => 0, 'b' => 0];
        }

        $details['current_set'] = $currentSet;
        $match->score_details = $details;
    }

    private function isZeroState(Tournament $tournament, TournamentMatch $match): bool
    {
        if (($tournament->sport_type ?? 'pickleball') !== 'pickleball') {
            return (int) $match->score_a === 0 && (int) $match->score_b === 0;
        }

        $details = $this->normalizePickleballDetails($match->score_details);

        return (int) $match->score_a === 0
            && (int) $match->score_b === 0
            && ($details['current_set']['a'] ?? 0) === 0
            && ($details['current_set']['b'] ?? 0) === 0
            && count($details['sets']) === 0;
    }

    public function setScoreline(
        Tournament $tournament,
        TournamentMatch $match,
        int $scoreA,
        int $scoreB,
        ?string $reason,
        ?int $actorUserId
    ): TournamentMatch {
        return DB::transaction(function () use ($tournament, $match, $scoreA, $scoreB, $reason, $actorUserId) {
            $lockedMatch = TournamentMatch::query()
                ->whereKey($match->id)
                ->where('tournament_id', $tournament->id)
                ->lockForUpdate()
                ->firstOrFail();

            $before = $this->snapshot($lockedMatch);

            $lockedMatch->score_a = $scoreA;
            $lockedMatch->score_b = $scoreB;

            if (($tournament->sport_type ?? 'pickleball') === 'pickleball') {
                $this->synchronizePickleballManualState($lockedMatch);
            } else {
                $this->synchronizeFootballState($lockedMatch);
                $lockedMatch->winner_team_id = $this->resolveWinnerTeamId($tournament, $lockedMatch);
            }

            $after = $this->snapshot($lockedMatch);
            if ($before === $after) {
                return $lockedMatch->fresh();
            }

            $lockedMatch->lock_version = ((int) $lockedMatch->lock_version) + 1;
            $lockedMatch->save();

            $this->createHistory(
                $lockedMatch,
                'update',
                $before,
                $after,
                $reason,
                $actorUserId,
                ['action' => 'set_scoreline', 'score_a' => $scoreA, 'score_b' => $scoreB]
            );

            return $lockedMatch->fresh();
        });
    }

    private function synchronizeFootballState(TournamentMatch $match): void
    {
        if ((int) $match->score_a === 0 && (int) $match->score_b === 0) {
            $match->status = 'pending';
            return;
        }

        $match->status = 'playing';
    }

    private function synchronizePickleballManualState(TournamentMatch $match): void
    {
        $scoreA = (int) $match->score_a;
        $scoreB = (int) $match->score_b;

        if ($scoreA === 0 && $scoreB === 0) {
            $match->status = 'pending';
            $match->winner_team_id = null;

            return;
        }

        $match->status = 'playing';
        $match->winner_team_id = null;
    }

    private function emptyPickleballDetails(): array
    {
        return [
            'sets' => [],
            'current_set' => [
                'a' => 0,
                'b' => 0,
            ],
        ];
    }

    private function normalizePickleballDetails(?array $scoreDetails): array
    {
        $details = is_array($scoreDetails) ? $scoreDetails : [];

        $sets = [];
        $rawSets = $details['sets'] ?? [];
        if (is_array($rawSets)) {
            foreach ($rawSets as $set) {
                if (! is_array($set)) {
                    continue;
                }

                $sets[] = [
                    'a' => max(0, (int) ($set['a'] ?? 0)),
                    'b' => max(0, (int) ($set['b'] ?? 0)),
                ];
            }
        }

        $rawCurrentSet = $details['current_set'] ?? [];
        if (! is_array($rawCurrentSet)) {
            $rawCurrentSet = [];
        }

        return [
            'sets' => $sets,
            'current_set' => [
                'a' => max(0, (int) ($rawCurrentSet['a'] ?? 0)),
                'b' => max(0, (int) ($rawCurrentSet['b'] ?? 0)),
            ],
        ];
    }

    private function snapshot(TournamentMatch $match): array
    {
        return [
            'status' => $match->status,
            'score_a' => (int) $match->score_a,
            'score_b' => (int) $match->score_b,
            'score_details' => $match->score_details,
            'winner_team_id' => $match->winner_team_id,
        ];
    }

    private function restoreFromSnapshot(TournamentMatch $match, array $snapshot): void
    {
        $match->status = $snapshot['status'] ?? 'pending';
        $match->score_a = (int) ($snapshot['score_a'] ?? 0);
        $match->score_b = (int) ($snapshot['score_b'] ?? 0);
        $match->score_details = $snapshot['score_details'] ?? null;
        $match->winner_team_id = $snapshot['winner_team_id'] ?? null;
    }

    private function resolveWinnerTeamId(Tournament $tournament, TournamentMatch $match): ?int
    {
        if ($match->status !== 'finished') {
            return null;
        }

        if (($tournament->sport_type ?? 'pickleball') === 'pickleball') {
            if ((int) $match->score_a === (int) $match->score_b) {
                return null;
            }

            return (int) $match->score_a > (int) $match->score_b
                ? $match->team_a_id
                : $match->team_b_id;
        }

        if ((int) $match->score_a === (int) $match->score_b) {
            return null;
        }

        return (int) $match->score_a > (int) $match->score_b
            ? $match->team_a_id
            : $match->team_b_id;
    }

    private function createHistory(
        TournamentMatch $match,
        string $action,
        array $before,
        array $after,
        ?string $reason,
        ?int $actorUserId,
        array $meta,
    ): void {
        ScoreHistory::query()->create([
            'match_id' => $match->id,
            'action' => $action,
            'detail_data' => [
                'before' => $before,
                'after' => $after,
                'meta' => $meta,
            ],
            'reason' => $reason,
            'actor_user_id' => $actorUserId,
        ]);
    }
}

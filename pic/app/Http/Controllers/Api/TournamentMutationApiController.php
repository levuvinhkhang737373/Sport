<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TournamentStateResource;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Services\Scoring\MatchScoringService;
use App\Services\TournamentStateService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class TournamentMutationApiController extends Controller
{
    use ApiResponse;

    public function __construct(
        private readonly TournamentStateService $tournamentStateService,
        private readonly MatchScoringService $matchScoringService,
    ) {
    }

    public function score(Request $request, Tournament $tournament, TournamentMatch $match): JsonResponse
    {
        try {
            abort_unless($match->tournament_id === $tournament->id, 404);

            $data = $request->validate([
                'team' => ['nullable', 'in:a,b'],
                'operation' => ['nullable', 'in:increment,decrement'],
                'score_a' => ['nullable', 'integer', 'min:0', 'max:255'],
                'score_b' => ['nullable', 'integer', 'min:0', 'max:255'],
                'reason' => ['nullable', 'string', 'max:1000'],
            ]);

            $hasManualScoreInput = array_key_exists('score_a', $data) || array_key_exists('score_b', $data);

            if ($hasManualScoreInput) {
                if (! array_key_exists('score_a', $data) || ! array_key_exists('score_b', $data)) {
                    throw ValidationException::withMessages([
                        'score' => ['Khi nhập tay tỉ số, bắt buộc truyền đủ score_a và score_b.'],
                    ]);
                }

                $this->matchScoringService->setScoreline(
                    $tournament,
                    $match,
                    (int) $data['score_a'],
                    (int) $data['score_b'],
                    $data['reason'] ?? null,
                    $request->user()?->id,
                );
            } else {
                if (! isset($data['team'], $data['operation'])) {
                    throw ValidationException::withMessages([
                        'score' => ['Bắt buộc truyền team + operation hoặc score_a + score_b.'],
                    ]);
                }

                $this->matchScoringService->applyScore(
                    $tournament,
                    $match,
                    $data['team'],
                    $data['operation'],
                    $data['reason'] ?? null,
                    $request->user()?->id,
                );
            }

            if ($tournament->knockout_locked_at === null) {
                $this->tournamentStateService->syncUnlockedQuarterfinals($tournament->fresh());
            }

            $state = $this->tournamentStateService->buildState($tournament->fresh());

            return $this->responseJson(true, 'Cập nhật điểm thành công', 200, new TournamentStateResource($state), 200);
        } catch (\Exception $exception) {
            report($exception);

            if ($exception instanceof ValidationException) {
                return $this->responseJson(false, $exception->getMessage(), 422, $exception->errors(), 422);
            }

            if ($exception instanceof ConflictHttpException) {
                return $this->responseJson(false, $exception->getMessage(), 409, '', 409);
            }

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }

    public function resetMatch(Request $request, Tournament $tournament, TournamentMatch $match): JsonResponse
    {
        try {
            abort_unless($match->tournament_id === $tournament->id, 404);

            $data = $request->validate([
                'reason' => ['required', 'string', 'max:1000'],
            ]);

            $this->matchScoringService->resetMatch(
                $tournament,
                $match,
                $data['reason'],
                $request->user()?->id,
            );

            if ($tournament->knockout_locked_at === null) {
                $this->tournamentStateService->syncUnlockedQuarterfinals($tournament->fresh());
            }

            $state = $this->tournamentStateService->buildState($tournament->fresh());

            return $this->responseJson(true, 'Reset trận đấu thành công', 200, new TournamentStateResource($state), 200);
        } catch (\Exception $exception) {
            report($exception);

            if ($exception instanceof ValidationException) {
                return $this->responseJson(false, $exception->getMessage(), 422, $exception->errors(), 422);
            }

            if ($exception instanceof ConflictHttpException) {
                return $this->responseJson(false, $exception->getMessage(), 409, '', 409);
            }

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }

    public function undoMatch(Request $request, Tournament $tournament, TournamentMatch $match): JsonResponse
    {
        try {
            abort_unless($match->tournament_id === $tournament->id, 404);

            $data = $request->validate([
                'reason' => ['nullable', 'string', 'max:1000'],
            ]);

            $this->matchScoringService->undoLastAction(
                $tournament,
                $match,
                $data['reason'] ?? null,
                $request->user()?->id,
            );

            if ($tournament->knockout_locked_at === null) {
                $this->tournamentStateService->syncUnlockedQuarterfinals($tournament->fresh());
            }

            $state = $this->tournamentStateService->buildState($tournament->fresh());

            return $this->responseJson(true, 'Hoàn tác trận đấu thành công', 200, new TournamentStateResource($state), 200);
        } catch (\Exception $exception) {
            report($exception);

            if ($exception instanceof ValidationException) {
                return $this->responseJson(false, $exception->getMessage(), 422, $exception->errors(), 422);
            }

            if ($exception instanceof ConflictHttpException) {
                return $this->responseJson(false, $exception->getMessage(), 409, '', 409);
            }

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }

    public function updateStatus(Request $request, Tournament $tournament, TournamentMatch $match): JsonResponse
    {
        try {
            abort_unless($match->tournament_id === $tournament->id, 404);

            $data = $request->validate([
                'status' => ['required', 'in:pending,playing,finished'],
            ]);

            $nextStatus = $data['status'];
            $scoreA = (int) $match->score_a;
            $scoreB = (int) $match->score_b;
            $sportType = $tournament->sport_type ?? 'pickleball';

            $winnerTeamId = null;
            if ($nextStatus === 'finished' && $scoreA !== $scoreB) {
                $winnerTeamId = $scoreA > $scoreB ? $match->team_a_id : $match->team_b_id;
            }


            $match->update([
                'status' => $nextStatus,
                'winner_team_id' => $nextStatus === 'finished' ? $winnerTeamId : null,
                'lock_version' => ((int) $match->lock_version) + 1,
            ]);

            if ($tournament->knockout_locked_at === null) {
                $this->tournamentStateService->syncUnlockedQuarterfinals($tournament->fresh());
            }

            $state = $this->tournamentStateService->buildState($tournament->fresh());

            return $this->responseJson(true, 'Cập nhật trạng thái trận đấu thành công', 200, new TournamentStateResource($state), 200);
        } catch (\Exception $exception) {
            report($exception);

            if ($exception instanceof ValidationException) {
                return $this->responseJson(false, $exception->getMessage(), 422, $exception->errors(), 422);
            }

            if ($exception instanceof ConflictHttpException) {
                return $this->responseJson(false, $exception->getMessage(), 409, '', 409);
            }

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }

    public function lockKnockout(Request $request, Tournament $tournament): JsonResponse
    {
        try {
            if ($tournament->knockout_locked_at === null) {
                $tournament->forceFill([
                    'knockout_locked_at' => now(),
                ])->save();
            }

            $this->tournamentStateService->syncUnlockedQuarterfinals($tournament->fresh());
            $state = $this->tournamentStateService->buildState($tournament->fresh());

            return $this->responseJson(true, 'Chốt vòng loại trực tiếp thành công', 200, new TournamentStateResource($state), 200);
        } catch (\Exception $exception) {
            report($exception);

            if ($exception instanceof ValidationException) {
                return $this->responseJson(false, $exception->getMessage(), 422, $exception->errors(), 422);
            }

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }

    public function resetTournament(Request $request, Tournament $tournament): JsonResponse
    {
        try {
            $matches = $tournament->matches()->get();
            foreach ($matches as $match) {
                $this->matchScoringService->resetMatch(
                    $tournament,
                    $match,
                    'Reset toàn giải',
                    $request->user()?->id,
                    true,
                );
            }

            $tournament->forceFill([
                'knockout_locked_at' => null,
            ])->save();

            $this->tournamentStateService->syncUnlockedQuarterfinals($tournament->fresh());
            $state = $this->tournamentStateService->buildState($tournament->fresh());

            return $this->responseJson(true, 'Reset giải đấu thành công', 200, new TournamentStateResource($state), 200);
        } catch (\Exception $exception) {
            report($exception);

            if ($exception instanceof ValidationException) {
                return $this->responseJson(false, $exception->getMessage(), 422, $exception->errors(), 422);
            }

            if ($exception instanceof ConflictHttpException) {
                return $this->responseJson(false, $exception->getMessage(), 409, '', 409);
            }

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }
}

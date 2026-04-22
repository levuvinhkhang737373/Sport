<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TournamentStateResource;
use App\Models\Tournament;
use App\Services\TournamentStateService;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TournamentStateApiController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly TournamentStateService $tournamentStateService)
    {
    }

    public function show(Request $request): JsonResponse
    {
        try {
            $tournament = $this->resolveCurrentTournament();

            return $this->responseJson(
                true,
                'Lấy trạng thái giải đấu thành công',
                200,
                $this->buildAuthenticatedPayload($request, $tournament),
                200
            );
        } catch (\Exception $exception) {
            report($exception);

            if ($exception instanceof ValidationException) {
                return $this->responseJson(false, $exception->getMessage(), 422, $exception->errors(), 422);
            }

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }

    public function showByTournament(Request $request, Tournament $tournament): JsonResponse
    {
        try {
            return $this->responseJson(
                true,
                'Lấy trạng thái giải đấu thành công',
                200,
                $this->buildAuthenticatedPayload($request, $tournament),
                200
            );
        } catch (\Exception $exception) {
            report($exception);

            if ($exception instanceof ValidationException) {
                return $this->responseJson(false, $exception->getMessage(), 422, $exception->errors(), 422);
            }

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }

    public function showPublic(Request $request): JsonResponse
    {
        try {
            $tournament = $this->resolveCurrentTournament();

            return $this->responseJson(
                true,
                'Lấy trạng thái công khai thành công',
                200,
                $this->buildPublicPayload($tournament),
                200
            );
        } catch (\Exception $exception) {
            report($exception);

            if ($exception instanceof ValidationException) {
                return $this->responseJson(false, $exception->getMessage(), 422, $exception->errors(), 422);
            }

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }

    public function showPublicByTournament(Request $request, Tournament $tournament): JsonResponse
    {
        try {
            return $this->responseJson(
                true,
                'Lấy trạng thái công khai thành công',
                200,
                $this->buildPublicPayload($tournament),
                200
            );
        } catch (\Exception $exception) {
            report($exception);

            if ($exception instanceof ValidationException) {
                return $this->responseJson(false, $exception->getMessage(), 422, $exception->errors(), 422);
            }

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }

    private function buildAuthenticatedPayload(Request $request, Tournament $tournament): array
    {
        $state = $this->tournamentStateService->buildState($tournament->fresh());

        return [
            'state' => new TournamentStateResource($state),
            'user' => [
                'id' => $request->user()->id,
                'username' => $request->user()->username,
                'name' => $request->user()->name,
                'role' => $request->user()->role,
            ],
            'can_manage_tournament' => $request->user()?->isAdmin() ?? false,
        ];
    }

    private function buildPublicPayload(Tournament $tournament): array
    {
        $state = $this->tournamentStateService->buildState($tournament->fresh());

        return [
            'state' => new TournamentStateResource($state),
        ];
    }

    private function resolveCurrentTournament(): Tournament
    {
        return Tournament::query()
            ->orderByRaw("CASE status WHEN 'ongoing' THEN 0 WHEN 'draft' THEN 1 ELSE 2 END")
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->firstOrFail();
    }
}

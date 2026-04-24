<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlayerResource;
use App\Models\Player;
use App\Models\Team;
use App\Models\Tournament;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class TournamentPlayerApiController extends Controller
{
    use ApiResponse;

    public function index(Request $request, Tournament $tournament, Team $team): JsonResponse
    {
        try {
            $this->ensureTeamOwnership($tournament, $team);

            $players = Player::query()
                ->where('tournament_id', $tournament->id)
                ->where('team_id', $team->id)
                ->with('team')
                ->orderBy('name')
                ->orderBy('id')
                ->get();

            return $this->responseJson(
                true,
                'Danh sách player',
                200,
                PlayerResource::collection($players),
                200
            );
        } catch (\Exception $exception) {
            report($exception);

            if ($exception instanceof ValidationException) {
                return $this->responseJson(false, $exception->getMessage(), 422, $exception->errors(), 422);
            }

            if ($exception instanceof HttpExceptionInterface) {
                return $this->responseJson(false, $exception->getMessage() ?: 'Not Found', $exception->getStatusCode(), '', $exception->getStatusCode());
            }

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }

    public function store(Request $request, Tournament $tournament, Team $team): JsonResponse
    {
        try {
            $this->ensureTeamOwnership($tournament, $team);

            $data = $request->validate([
                'name' => ['required', 'string', 'max:255'],
                'shirt_number' => ['nullable', 'string', 'max:16'],
                'position' => ['nullable', 'string', 'max:64'],
            ]);

            $payload = $this->preparePlayerPayload($data);

            $player = Player::query()->create([
                'tournament_id' => $tournament->id,
                'team_id' => $team->id,
                ...$payload,
            ]);

            $player->load('team');

            return $this->responseJson(
                true,
                'Tạo player thành công',
                201,
                new PlayerResource($player),
                201
            );
        } catch (\Exception $exception) {
            report($exception);

            if ($exception instanceof ValidationException) {
                return $this->responseJson(false, $exception->getMessage(), 422, $exception->errors(), 422);
            }

            if ($exception instanceof HttpExceptionInterface) {
                return $this->responseJson(false, $exception->getMessage() ?: 'Not Found', $exception->getStatusCode(), '', $exception->getStatusCode());
            }

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }

    public function show(Request $request, Tournament $tournament, Team $team, Player $player): JsonResponse
    {
        try {
            $this->ensurePlayerOwnership($tournament, $team, $player);

            $player->load('team');

            return $this->responseJson(
                true,
                'Chi tiết player',
                200,
                new PlayerResource($player),
                200
            );
        } catch (\Exception $exception) {
            report($exception);

            if ($exception instanceof ValidationException) {
                return $this->responseJson(false, $exception->getMessage(), 422, $exception->errors(), 422);
            }

            if ($exception instanceof HttpExceptionInterface) {
                return $this->responseJson(false, $exception->getMessage() ?: 'Not Found', $exception->getStatusCode(), '', $exception->getStatusCode());
            }

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }

    public function update(Request $request, Tournament $tournament, Team $team, Player $player): JsonResponse
    {
        try {
            $this->ensurePlayerOwnership($tournament, $team, $player);

            $data = $request->validate([
                'name' => ['sometimes', 'string', 'max:255'],
                'shirt_number' => ['sometimes', 'nullable', 'string', 'max:16'],
                'position' => ['sometimes', 'nullable', 'string', 'max:64'],
            ]);

            if ($data === []) {
                throw ValidationException::withMessages([
                    'payload' => ['Không có dữ liệu cập nhật.'],
                ]);
            }

            $mergedData = array_merge([
                'name' => $player->name,
                'shirt_number' => $player->shirt_number,
                'position' => $player->position,
            ], $data);

            $player->update($this->preparePlayerPayload($mergedData));
            $player->load('team');

            return $this->responseJson(
                true,
                'Cập nhật player thành công',
                200,
                new PlayerResource($player),
                200
            );
        } catch (\Exception $exception) {
            report($exception);

            if ($exception instanceof ValidationException) {
                return $this->responseJson(false, $exception->getMessage(), 422, $exception->errors(), 422);
            }

            if ($exception instanceof HttpExceptionInterface) {
                return $this->responseJson(false, $exception->getMessage() ?: 'Not Found', $exception->getStatusCode(), '', $exception->getStatusCode());
            }

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }

    public function destroy(Request $request, Tournament $tournament, Team $team, Player $player): JsonResponse
    {
        try {
            $this->ensurePlayerOwnership($tournament, $team, $player);

            $player->delete();

            return $this->responseJson(
                true,
                'Xóa player thành công',
                200,
                null,
                200
            );
        } catch (\Exception $exception) {
            report($exception);

            if ($exception instanceof ValidationException) {
                return $this->responseJson(false, $exception->getMessage(), 422, $exception->errors(), 422);
            }

            if ($exception instanceof HttpExceptionInterface) {
                return $this->responseJson(false, $exception->getMessage() ?: 'Not Found', $exception->getStatusCode(), '', $exception->getStatusCode());
            }

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }

    private function ensureTeamOwnership(Tournament $tournament, Team $team): void
    {
        abort_unless((int) $team->tournament_id === (int) $tournament->id, 404);
    }

    private function ensurePlayerOwnership(Tournament $tournament, Team $team, Player $player): void
    {
        $this->ensureTeamOwnership($tournament, $team);

        abort_unless((int) $player->tournament_id === (int) $tournament->id, 404);
        abort_unless((int) $player->team_id === (int) $team->id, 404);
    }

    private function preparePlayerPayload(array $data): array
    {
        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages([
                'name' => ['Tên player không hợp lệ.'],
            ]);
        }

        $shirtNumber = isset($data['shirt_number']) ? trim((string) $data['shirt_number']) : null;
        if ($shirtNumber === '') {
            $shirtNumber = null;
        }

        $position = isset($data['position']) ? trim((string) $data['position']) : null;
        if ($position === '') {
            $position = null;
        }

        return [
            'name' => $name,
            'shirt_number' => $shirtNumber,
            'position' => $position,
        ];
    }
}

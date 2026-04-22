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

class TournamentPlayerApiController extends Controller
{
    use ApiResponse;

    public function index(Request $request, Tournament $tournament, Team $team): JsonResponse
    {
        try {
            abort_unless((int) $team->tournament_id === (int) $tournament->id, 404);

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

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }

    public function store(Request $request, Tournament $tournament, Team $team): JsonResponse
    {
        try {
            abort_unless((int) $team->tournament_id === (int) $tournament->id, 404);

            $data = $request->validate([
                'name' => ['required', 'string', 'max:255'],
                'shirt_number' => ['nullable', 'string', 'max:16'],
                'position' => ['nullable', 'string', 'max:64'],
            ]);

            $name = trim($data['name']);
            if ($name === '') {
                throw ValidationException::withMessages([
                    'name' => ['Tên player không hợp lệ.'],
                ]);
            }

            $player = Player::query()->create([
                'tournament_id' => $tournament->id,
                'team_id' => $team->id,
                'name' => $name,
                'shirt_number' => isset($data['shirt_number']) ? trim((string) $data['shirt_number']) : null,
                'position' => isset($data['position']) ? trim((string) $data['position']) : null,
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

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }
}

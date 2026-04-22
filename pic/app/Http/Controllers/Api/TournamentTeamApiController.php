<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TeamResource;
use App\Models\Team;
use App\Models\Tournament;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TournamentTeamApiController extends Controller
{
    use ApiResponse;

    public function index(Request $request, Tournament $tournament): JsonResponse
    {
        try {
            $teams = Team::query()
                ->where('tournament_id', $tournament->id)
                ->withCount('players')
                ->orderBy('group_name')
                ->orderBy('code')
                ->get();

            return $this->responseJson(
                true,
                'Danh sách đội',
                200,
                TeamResource::collection($teams),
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

    public function store(Request $request, Tournament $tournament): JsonResponse
    {
        try {
            $data = $request->validate([
                'group_name' => ['required', 'string', 'max:1'],
                'code' => ['required', 'string', 'max:50'],
                'name' => ['required', 'string', 'max:255'],
                'rating' => ['required', 'numeric', 'min:0', 'max:9.9'],
            ]);

            $groupName = strtoupper(trim($data['group_name']));
            if (mb_strlen($groupName) !== 1) {
                throw ValidationException::withMessages([
                    'group_name' => ['Nhóm bảng phải là 1 ký tự.'],
                ]);
            }

            $code = trim($data['code']);
            if ($code === '') {
                throw ValidationException::withMessages([
                    'code' => ['Mã đội không hợp lệ.'],
                ]);
            }

            $name = trim($data['name']);
            if ($name === '') {
                throw ValidationException::withMessages([
                    'name' => ['Tên đội không hợp lệ.'],
                ]);
            }

            $existingCode = Team::query()
                ->where('tournament_id', $tournament->id)
                ->where('code', $code)
                ->exists();

            if ($existingCode) {
                throw ValidationException::withMessages([
                    'code' => ['Mã đội đã tồn tại trong giải đấu.'],
                ]);
            }

            $existingName = Team::query()
                ->where('tournament_id', $tournament->id)
                ->where('group_name', $groupName)
                ->where('name', $name)
                ->exists();

            if ($existingName) {
                throw ValidationException::withMessages([
                    'name' => ['Tên đội đã tồn tại trong bảng này.'],
                ]);
            }

            $team = Team::query()->create([
                'tournament_id' => $tournament->id,
                'group_name' => $groupName,
                'code' => $code,
                'name' => $name,
                'rating' => $data['rating'],
            ]);

            $team->loadCount('players');

            return $this->responseJson(
                true,
                'Tạo đội thành công',
                201,
                new TeamResource($team),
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

    public function show(Request $request, Tournament $tournament, Team $team): JsonResponse
    {
        try {
            abort_unless((int) $team->tournament_id === (int) $tournament->id, 404);

            $team->loadCount('players');

            return $this->responseJson(
                true,
                'Chi tiết đội',
                200,
                new TeamResource($team),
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
}

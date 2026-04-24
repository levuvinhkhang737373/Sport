<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TeamResource;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentGroup;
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

            if ($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                return $this->responseJson(false, $exception->getMessage() ?: 'Not Found', $exception->getStatusCode(), '', $exception->getStatusCode());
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

            $payload = $this->prepareTeamPayload($tournament, $data, null);

            $team = Team::query()->create($payload);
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

            if ($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                return $this->responseJson(false, $exception->getMessage() ?: 'Not Found', $exception->getStatusCode(), '', $exception->getStatusCode());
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

            if ($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                return $this->responseJson(false, $exception->getMessage() ?: 'Not Found', $exception->getStatusCode(), '', $exception->getStatusCode());
            }

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }

    public function update(Request $request, Tournament $tournament, Team $team): JsonResponse
    {
        try {
            abort_unless((int) $team->tournament_id === (int) $tournament->id, 404);

            $data = $request->validate([
                'group_name' => ['sometimes', 'string', 'max:1'],
                'code' => ['sometimes', 'string', 'max:50'],
                'name' => ['sometimes', 'string', 'max:255'],
                'rating' => ['sometimes', 'numeric', 'min:0', 'max:9.9'],
            ]);

            if ($data === []) {
                throw ValidationException::withMessages([
                    'payload' => ['Không có dữ liệu cập nhật.'],
                ]);
            }

            $merged = array_merge([
                'group_name' => $team->group_name,
                'code' => $team->code,
                'name' => $team->name,
                'rating' => $team->rating,
            ], $data);

            $payload = $this->prepareTeamPayload($tournament, $merged, $team);

            $team->update($payload);
            $team->loadCount('players');

            return $this->responseJson(
                true,
                'Cập nhật đội thành công',
                200,
                new TeamResource($team),
                200
            );
        } catch (\Exception $exception) {
            report($exception);

            if ($exception instanceof ValidationException) {
                return $this->responseJson(false, $exception->getMessage(), 422, $exception->errors(), 422);
            }

            if ($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                return $this->responseJson(false, $exception->getMessage() ?: 'Not Found', $exception->getStatusCode(), '', $exception->getStatusCode());
            }

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }

    public function destroy(Request $request, Tournament $tournament, Team $team): JsonResponse
    {
        try {
            abort_unless((int) $team->tournament_id === (int) $tournament->id, 404);

            $team->delete();

            return $this->responseJson(
                true,
                'Xóa đội thành công',
                200,
                null,
                200
            );
        } catch (\Exception $exception) {
            report($exception);

            if ($exception instanceof ValidationException) {
                return $this->responseJson(false, $exception->getMessage(), 422, $exception->errors(), 422);
            }

            if ($exception instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface) {
                return $this->responseJson(false, $exception->getMessage() ?: 'Not Found', $exception->getStatusCode(), '', $exception->getStatusCode());
            }

            return $this->responseJson(false, 'Server Error: '.$exception->getMessage(), 500, '', 500);
        }
    }

    private function prepareTeamPayload(Tournament $tournament, array $data, ?Team $team): array
    {
        $groupName = strtoupper(trim((string) ($data['group_name'] ?? '')));
        if (mb_strlen($groupName) !== 1) {
            throw ValidationException::withMessages([
                'group_name' => ['Nhóm bảng phải là 1 ký tự.'],
            ]);
        }

        $groupExists = TournamentGroup::query()
            ->where('tournament_id', $tournament->id)
            ->where('code', $groupName)
            ->exists();

        if (! $groupExists) {
            throw ValidationException::withMessages([
                'group_name' => ['Bảng đấu không tồn tại trong giải này.'],
            ]);
        }

        $code = trim((string) ($data['code'] ?? ''));
        if ($code === '') {
            throw ValidationException::withMessages([
                'code' => ['Mã đội không hợp lệ.'],
            ]);
        }

        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages([
                'name' => ['Tên đội không hợp lệ.'],
            ]);
        }

        $existingCodeQuery = Team::query()
            ->where('tournament_id', $tournament->id)
            ->where('code', $code);

        if ($team !== null) {
            $existingCodeQuery->where('id', '!=', $team->id);
        }

        if ($existingCodeQuery->exists()) {
            throw ValidationException::withMessages([
                'code' => ['Mã đội đã tồn tại trong giải đấu.'],
            ]);
        }

        $existingNameQuery = Team::query()
            ->where('tournament_id', $tournament->id)
            ->where('group_name', $groupName)
            ->where('name', $name);

        if ($team !== null) {
            $existingNameQuery->where('id', '!=', $team->id);
        }

        if ($existingNameQuery->exists()) {
            throw ValidationException::withMessages([
                'name' => ['Tên đội đã tồn tại trong bảng này.'],
            ]);
        }

        return [
            'tournament_id' => $tournament->id,
            'group_name' => $groupName,
            'code' => $code,
            'name' => $name,
            'rating' => (float) $data['rating'],
        ];
    }
}

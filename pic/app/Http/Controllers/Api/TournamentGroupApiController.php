<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TournamentGroupResource;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentGroup;
use App\Models\TournamentMatch;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TournamentGroupApiController extends Controller
{
    use ApiResponse;

    public function index(Request $request, Tournament $tournament): JsonResponse
    {
        try {
            $groups = TournamentGroup::query()
                ->where('tournament_id', $tournament->id)
                ->with([
                    'teams' => fn ($query) => $query
                        ->where('tournament_id', $tournament->id)
                        ->orderBy('code')
                        ->orderBy('name'),
                ])
                ->withCount([
                    'teams as teams_count' => fn ($query) => $query->where('tournament_id', $tournament->id),
                    'matches as matches_count' => fn ($query) => $query->where('tournament_id', $tournament->id),
                ])
                ->orderBy('code')
                ->get();

            return $this->responseJson(
                true,
                'Danh sách bảng đấu',
                200,
                TournamentGroupResource::collection($groups),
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
                'code' => ['required', 'string', 'max:1'],
                'name' => ['required', 'string', 'max:255'],
            ]);

            $payload = $this->prepareGroupPayload($tournament, $data, null);

            $group = TournamentGroup::query()->create($payload);
            $group->load([
                'teams' => fn ($query) => $query
                    ->where('tournament_id', $tournament->id)
                    ->orderBy('code')
                    ->orderBy('name'),
            ]);
            $group->loadCount([
                'teams as teams_count' => fn ($query) => $query->where('tournament_id', $tournament->id),
                'matches as matches_count' => fn ($query) => $query->where('tournament_id', $tournament->id),
            ]);

            return $this->responseJson(
                true,
                'Tạo bảng đấu thành công',
                201,
                new TournamentGroupResource($group),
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

    public function show(Request $request, Tournament $tournament, TournamentGroup $group): JsonResponse
    {
        try {
            $this->ensureGroupOwnership($tournament, $group);

            $group->load([
                'teams' => fn ($query) => $query
                    ->where('tournament_id', $tournament->id)
                    ->orderBy('code')
                    ->orderBy('name'),
            ]);
            $group->loadCount([
                'teams as teams_count' => fn ($query) => $query->where('tournament_id', $tournament->id),
                'matches as matches_count' => fn ($query) => $query->where('tournament_id', $tournament->id),
            ]);

            return $this->responseJson(
                true,
                'Chi tiết bảng đấu',
                200,
                new TournamentGroupResource($group),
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

    public function update(Request $request, Tournament $tournament, TournamentGroup $group): JsonResponse
    {
        try {
            $this->ensureGroupOwnership($tournament, $group);

            $data = $request->validate([
                'code' => ['sometimes', 'string', 'max:1'],
                'name' => ['sometimes', 'string', 'max:255'],
            ]);

            if ($data === []) {
                throw ValidationException::withMessages([
                    'payload' => ['Không có dữ liệu cập nhật.'],
                ]);
            }

            $merged = array_merge([
                'code' => $group->code,
                'name' => $group->name,
            ], $data);

            $newCode = strtoupper(trim((string) ($merged['code'] ?? '')));
            $oldCode = strtoupper(trim((string) $group->code));

            if ($newCode !== $oldCode && Team::query()->where('tournament_id', $tournament->id)->where('group_name', $oldCode)->exists()) {
                throw ValidationException::withMessages([
                    'code' => ['Không thể đổi mã bảng khi đã có đội. Vui lòng chuyển đội trước.'],
                ]);
            }

            if ($newCode !== $oldCode && TournamentMatch::query()->where('tournament_id', $tournament->id)->where('phase', 'group')->where('group_name', $oldCode)->exists()) {
                throw ValidationException::withMessages([
                    'code' => ['Không thể đổi mã bảng khi đã có trận đấu.'],
                ]);
            }

            $payload = $this->prepareGroupPayload($tournament, $merged, $group);

            $group->update($payload);
            $group->load([
                'teams' => fn ($query) => $query
                    ->where('tournament_id', $tournament->id)
                    ->orderBy('code')
                    ->orderBy('name'),
            ]);
            $group->loadCount([
                'teams as teams_count' => fn ($query) => $query->where('tournament_id', $tournament->id),
                'matches as matches_count' => fn ($query) => $query->where('tournament_id', $tournament->id),
            ]);

            return $this->responseJson(
                true,
                'Cập nhật bảng đấu thành công',
                200,
                new TournamentGroupResource($group),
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

    public function destroy(Request $request, Tournament $tournament, TournamentGroup $group): JsonResponse
    {
        try {
            $this->ensureGroupOwnership($tournament, $group);

            $groupCode = strtoupper(trim((string) $group->code));

            if (Team::query()->where('tournament_id', $tournament->id)->where('group_name', $groupCode)->exists()) {
                throw ValidationException::withMessages([
                    'group' => ['Không thể xóa bảng đấu khi vẫn còn đội.'],
                ]);
            }

            if (TournamentMatch::query()->where('tournament_id', $tournament->id)->where('phase', 'group')->where('group_name', $groupCode)->exists()) {
                throw ValidationException::withMessages([
                    'group' => ['Không thể xóa bảng đấu khi vẫn còn trận đấu.'],
                ]);
            }

            $group->delete();

            return $this->responseJson(
                true,
                'Xóa bảng đấu thành công',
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

    private function ensureGroupOwnership(Tournament $tournament, TournamentGroup $group): void
    {
        abort_unless((int) $group->tournament_id === (int) $tournament->id, 404);
    }

    private function prepareGroupPayload(Tournament $tournament, array $data, ?TournamentGroup $group): array
    {
        $code = strtoupper(trim((string) ($data['code'] ?? '')));
        if (mb_strlen($code) !== 1) {
            throw ValidationException::withMessages([
                'code' => ['Mã bảng phải là 1 ký tự.'],
            ]);
        }

        $name = trim((string) ($data['name'] ?? ''));
        if ($name === '') {
            throw ValidationException::withMessages([
                'name' => ['Tên bảng không hợp lệ.'],
            ]);
        }

        $existingCodeQuery = TournamentGroup::query()
            ->where('tournament_id', $tournament->id)
            ->where('code', $code);

        if ($group !== null) {
            $existingCodeQuery->where('id', '!=', $group->id);
        }

        if ($existingCodeQuery->exists()) {
            throw ValidationException::withMessages([
                'code' => ['Mã bảng đã tồn tại trong giải đấu.'],
            ]);
        }

        return [
            'tournament_id' => $tournament->id,
            'code' => $code,
            'name' => $name,
        ];
    }
}

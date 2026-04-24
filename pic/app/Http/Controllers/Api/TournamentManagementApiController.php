<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\TournamentDetailResource;
use App\Http\Resources\TournamentListResource;
use App\Models\Tournament;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TournamentManagementApiController extends Controller
{
    use ApiResponse;

    public function index(Request $request): JsonResponse
    {
        try {
            $tournaments = Tournament::query()
                ->withCount(['teams', 'matches', 'players'])
                ->orderByDesc('updated_at')
                ->orderByDesc('id')
                ->get();

            return $this->responseJson(
                true,
                'Danh sách giải đấu',
                200,
                TournamentListResource::collection($tournaments),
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

    public function store(Request $request): JsonResponse
    {
        try {
            $data = $request->validate([
                'name' => ['required', 'string', 'max:255'],
                'slug' => ['nullable', 'string', 'max:255'],
                'sport_type' => ['required', 'in:pickleball,football'],
                'status' => ['nullable', 'in:draft,ongoing,completed'],
                'knockout_teams_per_group' => ['nullable', 'integer', 'min:1', 'max:32'],
            ]);

            $name = trim($data['name']);
            if ($name === '') {
                throw ValidationException::withMessages([
                    'name' => ['Tên giải đấu không hợp lệ.'],
                ]);
            }

            $slug = isset($data['slug']) ? trim($data['slug']) : Str::slug($name);
            if ($slug === '') {
                throw ValidationException::withMessages([
                    'slug' => ['Slug không hợp lệ.'],
                ]);
            }

            if (Tournament::query()->where('slug', $slug)->exists()) {
                throw ValidationException::withMessages([
                    'slug' => ['Slug đã tồn tại.'],
                ]);
            }

            $tournament = Tournament::query()->create([
                'name' => $name,
                'slug' => $slug,
                'sport_type' => $data['sport_type'],
                'status' => $data['status'] ?? 'draft',
                'knockout_locked_at' => null,
                'knockout_teams_per_group' => (int) ($data['knockout_teams_per_group'] ?? 2),
            ]);

            return $this->responseJson(
                true,
                'Tạo giải đấu thành công',
                201,
                new TournamentDetailResource($tournament),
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

    public function show(Request $request, Tournament $tournament): JsonResponse
    {
        try {
            $tournament->loadCount(['teams', 'matches', 'players']);

            return $this->responseJson(
                true,
                'Chi tiết giải đấu',
                200,
                new TournamentDetailResource($tournament),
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

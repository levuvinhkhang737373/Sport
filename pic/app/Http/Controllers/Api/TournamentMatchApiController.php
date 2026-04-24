<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\MatchResource;
use App\Models\MatchEvent;
use App\Models\MatchProjection;
use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Models\TournamentGroup;
use App\Support\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class TournamentMatchApiController extends Controller
{
    use ApiResponse;

    public function index(Request $request, Tournament $tournament): JsonResponse
    {
        try {
            $matches = TournamentMatch::query()
                ->where('tournament_id', $tournament->id)
                ->with(['teamA', 'teamB', 'winner'])
                ->orderByRaw("CASE WHEN phase = 'group' THEN 0 ELSE 1 END")
                ->orderBy('group_name')
                ->orderBy('match_no')
                ->orderBy('stage')
                ->orderBy('slot_no')
                ->orderBy('id')
                ->get();

            return $this->responseJson(
                true,
                'Danh sách trận đấu',
                200,
                MatchResource::collection($matches),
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
                'phase' => ['required', 'in:group,knockout'],
                'group_name' => ['nullable', 'string', 'max:1'],
                'match_no' => ['nullable', 'integer', 'min:1', 'max:255'],
                'stage' => ['nullable', 'string', 'max:10'],
                'match_key' => ['nullable', 'string', 'max:32'],
                'slot_no' => ['nullable', 'integer', 'min:1', 'max:255'],
                'team_a_id' => ['nullable', 'integer', 'exists:teams,id'],
                'team_b_id' => ['nullable', 'integer', 'exists:teams,id'],
                'status' => ['nullable', 'in:pending,playing,finished'],
            ]);

            $payload = $this->preparePayloadForUpsert($tournament, $data, null);

            $match = TournamentMatch::query()->create($payload);
            $match->load(['teamA', 'teamB', 'winner']);

            return $this->responseJson(
                true,
                'Tạo trận đấu thành công',
                201,
                new MatchResource($match),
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

    public function show(Request $request, Tournament $tournament, TournamentMatch $match): JsonResponse
    {
        try {
            abort_unless((int) $match->tournament_id === (int) $tournament->id, 404);

            $match->load(['teamA', 'teamB', 'winner']);

            return $this->responseJson(
                true,
                'Chi tiết trận đấu',
                200,
                new MatchResource($match),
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

    public function update(Request $request, Tournament $tournament, TournamentMatch $match): JsonResponse
    {
        try {
            abort_unless((int) $match->tournament_id === (int) $tournament->id, 404);

            $data = $request->validate([
                'phase' => ['sometimes', 'in:group,knockout'],
                'group_name' => ['sometimes', 'nullable', 'string', 'max:1'],
                'match_no' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:255'],
                'stage' => ['sometimes', 'nullable', 'string', 'max:10'],
                'match_key' => ['sometimes', 'nullable', 'string', 'max:32'],
                'slot_no' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:255'],
                'team_a_id' => ['sometimes', 'nullable', 'integer', 'exists:teams,id'],
                'team_b_id' => ['sometimes', 'nullable', 'integer', 'exists:teams,id'],
                'status' => ['sometimes', 'in:pending,playing,finished'],
            ]);

            if ($data === []) {
                throw ValidationException::withMessages([
                    'payload' => ['Không có dữ liệu cập nhật.'],
                ]);
            }

            $merged = array_merge([
                'phase' => $match->phase,
                'group_name' => $match->group_name,
                'match_no' => $match->match_no,
                'stage' => $match->stage,
                'match_key' => $match->match_key,
                'slot_no' => $match->slot_no,
                'team_a_id' => $match->team_a_id,
                'team_b_id' => $match->team_b_id,
                'status' => $match->status,
            ], $data);

            $payload = $this->preparePayloadForUpsert($tournament, $merged, $match);

            $assignmentChanged =
                ((int) ($payload['team_a_id'] ?? 0) !== (int) ($match->team_a_id ?? 0)) ||
                ((int) ($payload['team_b_id'] ?? 0) !== (int) ($match->team_b_id ?? 0));

            if ($assignmentChanged && (((int) $match->score_a > 0) || ((int) $match->score_b > 0))) {
                throw ValidationException::withMessages([
                    'team_assignment' => ['Không thể đổi đội khi trận đã có điểm. Hãy reset trận trước.'],
                ]);
            }

            if ($assignmentChanged && $match->scoreHistories()->exists()) {
                throw ValidationException::withMessages([
                    'team_assignment' => ['Không thể đổi đội khi đã có lịch sử điểm. Hãy reset trận trước.'],
                ]);
            }

            if ($assignmentChanged) {
                $payload['winner_team_id'] = null;
                $payload['score_details'] = null;
                $payload['lock_version'] = 0;
                $payload['status'] = 'pending';
            }

            $match->update($payload);
            $match->load(['teamA', 'teamB', 'winner']);

            return $this->responseJson(
                true,
                'Cập nhật trận đấu thành công',
                200,
                new MatchResource($match),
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

    public function destroy(Request $request, Tournament $tournament, TournamentMatch $match): JsonResponse
    {
        try {
            abort_unless((int) $match->tournament_id === (int) $tournament->id, 404);

            MatchEvent::query()
                ->where('matchable_type', $match->getMorphClass())
                ->where('matchable_id', $match->id)
                ->delete();

            MatchProjection::query()
                ->where('matchable_type', $match->getMorphClass())
                ->where('matchable_id', $match->id)
                ->delete();

            $match->delete();

            return $this->responseJson(
                true,
                'Xóa trận đấu thành công',
                200,
                null,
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

    private function preparePayloadForUpsert(Tournament $tournament, array $data, ?TournamentMatch $match): array
    {
        $phase = $data['phase'];

        if ($phase === 'group') {
            $groupName = strtoupper(trim((string) ($data['group_name'] ?? '')));
            $matchNo = $data['match_no'] ?? null;

            if ($groupName === '' || $matchNo === null) {
                throw ValidationException::withMessages([
                    'group_name' => ['Trận vòng bảng bắt buộc group_name và match_no.'],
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

            $duplicateQuery = TournamentMatch::query()
                ->where('tournament_id', $tournament->id)
                ->where('phase', 'group')
                ->where('group_name', $groupName)
                ->where('match_no', (int) $matchNo);

            if ($match !== null) {
                $duplicateQuery->where('id', '!=', $match->id);
            }

            if ($duplicateQuery->exists()) {
                throw ValidationException::withMessages([
                    'match_no' => ['Match number đã tồn tại trong bảng này.'],
                ]);
            }

            $data['group_name'] = $groupName;
            $data['match_no'] = (int) $matchNo;
            $data['stage'] = null;
            $data['slot_no'] = null;
            $data['match_key'] = null;
        }

        if ($phase === 'knockout') {
            $stage = trim((string) ($data['stage'] ?? ''));
            $slotNo = $data['slot_no'] ?? null;
            $matchKey = trim((string) ($data['match_key'] ?? ''));

            if ($stage === '' || $slotNo === null || $matchKey === '') {
                throw ValidationException::withMessages([
                    'stage' => ['Trận knockout bắt buộc stage, slot_no và match_key.'],
                ]);
            }

            $duplicateQuery = TournamentMatch::query()
                ->where('tournament_id', $tournament->id)
                ->where('match_key', $matchKey);

            if ($match !== null) {
                $duplicateQuery->where('id', '!=', $match->id);
            }

            if ($duplicateQuery->exists()) {
                throw ValidationException::withMessages([
                    'match_key' => ['match_key đã tồn tại trong giải đấu.'],
                ]);
            }

            $data['group_name'] = null;
            $data['match_no'] = null;
            $data['stage'] = $stage;
            $data['slot_no'] = (int) $slotNo;
            $data['match_key'] = $matchKey;
        }

        $teamAId = $data['team_a_id'] ?? null;
        $teamBId = $data['team_b_id'] ?? null;

        if ($teamAId !== null) {
            $teamA = Team::query()->findOrFail($teamAId);
            if ((int) $teamA->tournament_id !== (int) $tournament->id) {
                throw ValidationException::withMessages([
                    'team_a_id' => ['team_a_id không thuộc giải đấu hiện tại.'],
                ]);
            }
            if ($phase === 'group' && $teamA->group_name !== ($data['group_name'] ?? null)) {
                throw ValidationException::withMessages([
                    'team_a_id' => ['team_a_id phải cùng bảng với trận vòng bảng.'],
                ]);
            }
        }

        if ($teamBId !== null) {
            $teamB = Team::query()->findOrFail($teamBId);
            if ((int) $teamB->tournament_id !== (int) $tournament->id) {
                throw ValidationException::withMessages([
                    'team_b_id' => ['team_b_id không thuộc giải đấu hiện tại.'],
                ]);
            }
            if ($phase === 'group' && $teamB->group_name !== ($data['group_name'] ?? null)) {
                throw ValidationException::withMessages([
                    'team_b_id' => ['team_b_id phải cùng bảng với trận vòng bảng.'],
                ]);
            }
        }

        if ($teamAId !== null && $teamBId !== null && (int) $teamAId === (int) $teamBId) {
            throw ValidationException::withMessages([
                'team_b_id' => ['team_a_id và team_b_id không được trùng nhau.'],
            ]);
        }

        return [
            'tournament_id' => $tournament->id,
            'phase' => $phase,
            'group_name' => $data['group_name'] ?? null,
            'match_no' => $data['match_no'] ?? null,
            'stage' => $data['stage'] ?? null,
            'match_key' => $data['match_key'] ?? null,
            'slot_no' => $data['slot_no'] ?? null,
            'team_a_id' => $teamAId,
            'team_b_id' => $teamBId,
            'status' => $data['status'] ?? 'pending',
        ];
    }
}

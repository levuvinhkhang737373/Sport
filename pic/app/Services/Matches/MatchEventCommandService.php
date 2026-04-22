<?php

namespace App\Services\Matches;

use App\Models\GroupMatch;
use App\Models\KnockoutMatch;
use App\Models\MatchEvent;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

class MatchEventCommandService
{
    public function __construct(private readonly MatchProjectionService $projectionService)
    {
    }

    public function appendEvent(Model $match, array $payload, int $actorUserId, ?int $expectedVersion): array
    {
        return DB::transaction(function () use ($match, $payload, $actorUserId, $expectedVersion) {
            $match = $this->lockMatch($match);

            $actualVersion = (int) ($match->lock_version ?? 0);
            if ($expectedVersion !== null && $expectedVersion !== $actualVersion) {
                throw new ConflictHttpException('Dữ liệu trận đã thay đổi, vui lòng tải lại và thử lại.');
            }

            $event = MatchEvent::query()->create([
                'tournament_id' => $match->tournament_id,
                'matchable_type' => $match->getMorphClass(),
                'matchable_id' => $match->id,
                'sequence_no' => $actualVersion + 1,
                'event_type' => $payload['event_type'],
                'team_id' => $payload['team_id'] ?? null,
                'player_id' => $payload['player_id'] ?? null,
                'actor_user_id' => $actorUserId,
                'match_period' => $payload['match_period'] ?? null,
                'base_minute' => $payload['base_minute'] ?? null,
                'stoppage_minute' => $payload['stoppage_minute'] ?? null,
                'decision_status' => $payload['decision_status'] ?? null,
                'metadata' => $payload['metadata'] ?? [],
            ]);

            $match->forceFill([
                'lock_version' => $actualVersion + 1,
            ])->save();

            $projection = $this->projectionService->rebuild($match->fresh('tournament'));

            return [$event, $projection, $match->fresh()];
        });
    }

    public function undoEvent(Model $match, MatchEvent $event, int $actorUserId, ?int $expectedVersion): array
    {
        return DB::transaction(function () use ($match, $event, $actorUserId, $expectedVersion) {
            $match = $this->lockMatch($match);

            $actualVersion = (int) ($match->lock_version ?? 0);
            if ($expectedVersion !== null && $expectedVersion !== $actualVersion) {
                throw new ConflictHttpException('Dữ liệu trận đã thay đổi, vui lòng tải lại và thử lại.');
            }

            if ($event->voided_by_event_id !== null) {
                throw new ConflictHttpException('Sự kiện đã được hoàn tác trước đó.');
            }

            $undoEvent = MatchEvent::query()->create([
                'tournament_id' => $match->tournament_id,
                'matchable_type' => $match->getMorphClass(),
                'matchable_id' => $match->id,
                'sequence_no' => $actualVersion + 1,
                'event_type' => 'undo_event',
                'actor_user_id' => $actorUserId,
                'metadata' => [
                    'target_event_id' => $event->id,
                ],
            ]);

            $event->forceFill([
                'voided_by_event_id' => $undoEvent->id,
            ])->save();

            $match->forceFill([
                'lock_version' => $actualVersion + 1,
            ])->save();

            $projection = $this->projectionService->rebuild($match->fresh('tournament'));

            return [$undoEvent, $projection, $match->fresh()];
        });
    }

    private function lockMatch(Model $match): Model
    {
        if ($match instanceof GroupMatch) {
            return GroupMatch::query()->whereKey($match->id)->lockForUpdate()->firstOrFail();
        }

        if ($match instanceof KnockoutMatch) {
            return KnockoutMatch::query()->whereKey($match->id)->lockForUpdate()->firstOrFail();
        }

        throw new ConflictHttpException('Không hỗ trợ loại trận đấu này.');
    }
}

<?php

namespace App\Services;

use App\Models\Team;
use App\Models\Tournament;
use App\Models\TournamentMatch;
use App\Services\Matches\TieBreakerResolver;
use Illuminate\Support\Collection;

class TournamentStateService
{
    public function __construct(private readonly TieBreakerResolver $tieBreakerResolver)
    {
    }

    public function buildState(Tournament $tournament): array
    {
        $tournament->load([
            'teams' => fn ($query) => $query->orderBy('group_name')->orderBy('code'),
            'matches.teamA',
            'matches.teamB',
            'matches.winner',
        ]);

        if ($tournament->knockout_locked_at === null) {
            $this->syncUnlockedQuarterfinals($tournament);
            $tournament->load([
                'matches.teamA',
                'matches.teamB',
                'matches.winner',
            ]);
        }

        $groupNames = $this->resolveGroupNames($tournament);

        $groups = [];
        foreach ($groupNames as $group) {
            $groups[$group] = $tournament->teams
                ->where('group_name', $group)
                ->values()
                ->map(fn (Team $team) => [
                    'id' => $team->code,
                    'db_id' => $team->id,
                    'n' => $team->name,
                    'r' => $team->rating,
                ])
                ->all();
        }

        $standings = [];
        foreach (array_keys($groups) as $group) {
            $standings[$group] = $this->calculateStandings($tournament, $group);
        }

        $groups = $this->withLegacyGroupKeys($groups);
        $standings = $this->withLegacyGroupKeys($standings);

        $scores = [];
        foreach ($tournament->matches->where('phase', 'group') as $match) {
            if ($match->group_name === null || $match->match_no === null) {
                continue;
            }

            $scores[$match->group_name.'_m'.($match->match_no - 1)] = [
                'match_id' => $match->id,
                's1' => $match->score_a,
                's2' => $match->score_b,
                'status' => $match->status,
                'version' => $match->lock_version,
                'score_details' => $match->score_details,
            ];
        }

        $schedule = [];
        foreach (array_keys($groups) as $group) {
            $schedule[$group] = $tournament->matches
                ->where('phase', 'group')
                ->where('group_name', $group)
                ->sortBy('match_no')
                ->values()
                ->map(function (TournamentMatch $match) {
                    return [
                        'id' => $match->group_name.'_m'.($match->match_no - 1),
                        'match_id' => $match->id,
                        'match_no' => $match->match_no,
                        'phase' => $match->phase,
                        'p1' => $match->teamA ? ['id' => $match->teamA->code, 'n' => $match->teamA->name, 'r' => $match->teamA->rating] : null,
                        'p2' => $match->teamB ? ['id' => $match->teamB->code, 'n' => $match->teamB->name, 'r' => $match->teamB->rating] : null,
                        's1' => $match->score_a,
                        's2' => $match->score_b,
                        'status' => $match->status,
                        'winner_team_id' => $match->winner_team_id,
                        'version' => $match->lock_version,
                        'score_details' => $match->score_details,
                        'timeline' => [],
                    ];
                })
                ->all();
        }

        ksort($groups);
        ksort($schedule);
        ksort($standings);

        return [
            'tournament' => [
                'id' => $tournament->id,
                'name' => $tournament->name,
                'slug' => $tournament->slug,
                'sport_type' => $tournament->sport_type,
                'status' => $tournament->status,
            ],
            'groups' => $groups,
            'schedule' => $schedule,
            'scores' => $scores,
            'standings' => $standings,
            'ko' => $this->formatKnockoutState($tournament),
        ];
    }

    public function calculateStandings(Tournament $tournament, string $group): array
    {
        if (($tournament->sport_type ?? 'pickleball') === 'football') {
            return $this->calculateFootballStandings($tournament, $group);
        }

        return $this->calculatePickleballStandings($tournament, $group);
    }

    public function syncUnlockedQuarterfinals(Tournament $tournament): void
    {
        $tournament->loadMissing('teams', 'matches');

        $groupNames = $this->resolveGroupNames($tournament);
        foreach (['A', 'B', 'C', 'D'] as $requiredGroup) {
            if (! in_array($requiredGroup, $groupNames, true)) {
                return;
            }
        }

        $matches = $tournament->matches()->where('phase', 'knockout')->get()->keyBy('match_key');
        foreach (['qf1', 'qf2', 'qf3', 'qf4'] as $requiredMatchKey) {
            if (! $matches->has($requiredMatchKey)) {
                return;
            }
        }

        $standings = [
            'A' => $this->calculateStandings($tournament, 'A'),
            'B' => $this->calculateStandings($tournament, 'B'),
            'C' => $this->calculateStandings($tournament, 'C'),
            'D' => $this->calculateStandings($tournament, 'D'),
        ];

        $mapping = [
            'qf1' => [$standings['A'][0]['db_id'] ?? null, $standings['B'][1]['db_id'] ?? null],
            'qf2' => [$standings['B'][0]['db_id'] ?? null, $standings['A'][1]['db_id'] ?? null],
            'qf3' => [$standings['C'][0]['db_id'] ?? null, $standings['D'][1]['db_id'] ?? null],
            'qf4' => [$standings['D'][0]['db_id'] ?? null, $standings['C'][1]['db_id'] ?? null],
        ];

        foreach ($mapping as $matchKey => [$teamAId, $teamBId]) {
            $match = $matches->get($matchKey);
            if (! $match) {
                continue;
            }

            $match->forceFill([
                'team_a_id' => $teamAId,
                'team_b_id' => $teamBId,
            ])->save();
        }

        $this->propagateKnockout($tournament->fresh());
    }

    public function propagateKnockout(Tournament $tournament): void
    {
        $matches = $tournament->matches()->where('phase', 'knockout')->get()->keyBy('match_key');

        if (! isset($matches['sf1'], $matches['sf2'], $matches['f1'])) {
            return;
        }

        $sf1WinnerFrom = isset($matches['qf1']) ? $this->winnerTeamId($matches['qf1']) : null;
        $sf1WinnerFrom2 = isset($matches['qf2']) ? $this->winnerTeamId($matches['qf2']) : null;
        $sf2WinnerFrom = isset($matches['qf3']) ? $this->winnerTeamId($matches['qf3']) : null;
        $sf2WinnerFrom2 = isset($matches['qf4']) ? $this->winnerTeamId($matches['qf4']) : null;

        $this->syncNextMatch($matches['sf1'], $sf1WinnerFrom, $sf1WinnerFrom2);
        $this->syncNextMatch($matches['sf2'], $sf2WinnerFrom, $sf2WinnerFrom2);

        $matches = $tournament->matches()->where('phase', 'knockout')->get()->keyBy('match_key');
        if (! isset($matches['sf1'], $matches['sf2'], $matches['f1'])) {
            return;
        }

        $final1 = $this->winnerTeamId($matches['sf1']);
        $final2 = $this->winnerTeamId($matches['sf2']);
        $this->syncNextMatch($matches['f1'], $final1, $final2);
    }

    public function resolveWinnerTeamId(TournamentMatch $match, ?int $scoreA, ?int $scoreB): ?int
    {
        if ($match->status !== 'finished') {
            return null;
        }

        if ($scoreA === null || $scoreB === null || $scoreA === $scoreB) {
            return null;
        }

        return $scoreA > $scoreB ? $match->team_a_id : $match->team_b_id;
    }

    private function resolveGroupNames(Tournament $tournament): array
    {
        $teamGroups = $tournament->teams
            ->pluck('group_name')
            ->filter(fn ($value) => is_string($value) && $value !== '')
            ->map(fn (string $value) => strtoupper(trim($value)))
            ->values();

        $matchGroups = $tournament->matches
            ->where('phase', 'group')
            ->pluck('group_name')
            ->filter(fn ($value) => is_string($value) && $value !== '')
            ->map(fn (string $value) => strtoupper(trim($value)))
            ->values();

        return $teamGroups
            ->merge($matchGroups)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    private function withLegacyGroupKeys(array $map): array
    {
        foreach (['A', 'B', 'C', 'D'] as $legacyGroup) {
            $map[$legacyGroup] ??= [];
        }

        return $map;
    }

    private function calculatePickleballStandings(Tournament $tournament, string $group): array
    {
        $teams = $tournament->teams->where('group_name', $group)->values();
        $stats = $teams->map(function (Team $team) {
            return [
                'sport' => 'pickleball',
                'id' => $team->code,
                'db_id' => $team->id,
                'n' => $team->name,
                'r' => $team->rating,
                'fullName' => $team->name,
                'wins' => 0,
                'draws' => 0,
                'losses' => 0,
                'points' => 0,
                'pPlus' => 0,
                'pMinus' => 0,
                'diff' => 0,
                'played' => 0,
                'ratio' => 0,
                'gf' => 0,
                'ga' => 0,
                'gd' => 0,
            ];
        })->keyBy('db_id');

        $matches = $tournament->matches
            ->where('phase', 'group')
            ->where('group_name', $group)
            ->sortBy('match_no')
            ->values();

        foreach ($matches as $match) {
            $scoreA = $match->score_a;
            $scoreB = $match->score_b;

            $teamA = $stats[$match->team_a_id] ?? null;
            $teamB = $stats[$match->team_b_id] ?? null;
            if ($teamA === null || $teamB === null) {
                continue;
            }

            $teamA['played']++;
            $teamB['played']++;
            $teamA['pPlus'] += $scoreA;
            $teamA['pMinus'] += $scoreB;
            $teamB['pPlus'] += $scoreB;
            $teamB['pMinus'] += $scoreA;
            $teamA['gf'] += $scoreA;
            $teamA['ga'] += $scoreB;
            $teamB['gf'] += $scoreB;
            $teamB['ga'] += $scoreA;

            if ($scoreA > $scoreB) {
                $teamA['wins']++;
                $teamA['points'] += 1;
                $teamB['losses']++;
            } elseif ($scoreB > $scoreA) {
                $teamB['wins']++;
                $teamB['points'] += 1;
                $teamA['losses']++;
            } else {
                $teamA['draws']++;
                $teamB['draws']++;
            }

            $stats[$match->team_a_id] = $teamA;
            $stats[$match->team_b_id] = $teamB;
        }

        return $stats
            ->map(function (array $team) {
                $team['diff'] = $team['pPlus'] - $team['pMinus'];
                $team['ratio'] = $team['pMinus'] === 0 ? $team['pPlus'] : round($team['pPlus'] / $team['pMinus'], 3);
                $team['gd'] = $team['gf'] - $team['ga'];

                return $team;
            })
            ->sort(function (array $a, array $b) {
                return [$b['wins'], $b['diff'], $b['ratio'], $b['pPlus']] <=> [$a['wins'], $a['diff'], $a['ratio'], $a['pPlus']];
            })
            ->values()
            ->map(function (array $team, int $index) {
                $team['rank'] = $index + 1;

                return $team;
            })
            ->all();
    }

    private function calculateFootballStandings(Tournament $tournament, string $group): array
    {
        $teams = $tournament->teams->where('group_name', $group)->values();
        $stats = $teams->map(function (Team $team) {
            return [
                'sport' => 'football',
                'id' => $team->code,
                'db_id' => $team->id,
                'n' => $team->name,
                'r' => $team->rating,
                'fullName' => $team->name,
                'wins' => 0,
                'draws' => 0,
                'losses' => 0,
                'points' => 0,
                'played' => 0,
                'gf' => 0,
                'ga' => 0,
                'gd' => 0,
                'pPlus' => 0,
                'pMinus' => 0,
                'diff' => 0,
                'ratio' => 0,
            ];
        })->keyBy('db_id');

        $matches = $tournament->matches
            ->where('phase', 'group')
            ->where('group_name', $group)
            ->sortBy('match_no')
            ->values();

        foreach ($matches as $match) {
            $scoreA = $match->score_a;
            $scoreB = $match->score_b;

            $teamA = $stats[$match->team_a_id] ?? null;
            $teamB = $stats[$match->team_b_id] ?? null;
            if ($teamA === null || $teamB === null) {
                continue;
            }

            $teamA['played']++;
            $teamB['played']++;
            $teamA['gf'] += $scoreA;
            $teamA['ga'] += $scoreB;
            $teamB['gf'] += $scoreB;
            $teamB['ga'] += $scoreA;
            $teamA['pPlus'] = $teamA['gf'];
            $teamA['pMinus'] = $teamA['ga'];
            $teamB['pPlus'] = $teamB['gf'];
            $teamB['pMinus'] = $teamB['ga'];

            if ($scoreA > $scoreB) {
                $teamA['wins']++;
                $teamA['points'] += 3;
                $teamB['losses']++;
            } elseif ($scoreB > $scoreA) {
                $teamB['wins']++;
                $teamB['points'] += 3;
                $teamA['losses']++;
            } else {
                $teamA['draws']++;
                $teamB['draws']++;
                $teamA['points']++;
                $teamB['points']++;
            }

            $stats[$match->team_a_id] = $teamA;
            $stats[$match->team_b_id] = $teamB;
        }

        $rows = $stats
            ->map(function (array $team) {
                $team['gd'] = $team['gf'] - $team['ga'];
                $team['diff'] = $team['gd'];
                $team['ratio'] = $team['ga'] === 0 ? $team['gf'] : round($team['gf'] / $team['ga'], 3);

                return $team;
            })
            ->values()
            ->all();

        return $this->tieBreakerResolver->rank($rows, function (int $teamAId, int $teamBId) use ($matches) {
            $headToHead = $this->calculateHeadToHead($matches, $teamAId, $teamBId);

            return ($headToHead['points'] * 1000000) + (($headToHead['gd'] + 1000) * 1000) + $headToHead['gf'];
        });
    }

    private function calculateHeadToHead(Collection $matches, int $teamAId, int $teamBId): array
    {
        $result = ['points' => 0, 'gd' => 0, 'gf' => 0];

        foreach ($matches as $match) {
            if (! in_array($teamAId, [$match->team_a_id, $match->team_b_id], true) || ! in_array($teamBId, [$match->team_a_id, $match->team_b_id], true)) {
                continue;
            }

            if ($match->team_a_id === $teamAId) {
                $gf = $match->score_a;
                $ga = $match->score_b;
            } else {
                $gf = $match->score_b;
                $ga = $match->score_a;
            }

            $result['gf'] += $gf;
            $result['gd'] += $gf - $ga;

            if ($gf > $ga) {
                $result['points'] += 3;
            } elseif ($gf === $ga) {
                $result['points'] += 1;
            }
        }

        return $result;
    }

    private function formatKnockoutState(Tournament $tournament): array
    {
        $matches = $tournament->matches
            ->where('phase', 'knockout')
            ->keyBy('match_key');

        return [
            'locked' => $tournament->knockout_locked_at !== null,
            'qf' => [
                'qf1' => isset($matches['qf1']) ? $this->formatKnockoutMatch($matches['qf1']) : null,
                'qf2' => isset($matches['qf2']) ? $this->formatKnockoutMatch($matches['qf2']) : null,
                'qf3' => isset($matches['qf3']) ? $this->formatKnockoutMatch($matches['qf3']) : null,
                'qf4' => isset($matches['qf4']) ? $this->formatKnockoutMatch($matches['qf4']) : null,
            ],
            'sf' => [
                'sf1' => isset($matches['sf1']) ? $this->formatKnockoutMatch($matches['sf1']) : null,
                'sf2' => isset($matches['sf2']) ? $this->formatKnockoutMatch($matches['sf2']) : null,
            ],
            'f' => [
                'f1' => isset($matches['f1']) ? $this->formatKnockoutMatch($matches['f1']) : null,
            ],
        ];
    }

    private function formatKnockoutMatch(TournamentMatch $match): array
    {
        return [
            'match_id' => $match->id,
            'phase' => $match->phase,
            's1' => $match->score_a,
            's2' => $match->score_b,
            't1' => $match->teamA?->name ?? '',
            't2' => $match->teamB?->name ?? '',
            'status' => $match->status,
            'winner_team_id' => $match->winner_team_id,
            'result_type' => null,
            'et_s1' => null,
            'et_s2' => null,
            'pen_s1' => null,
            'pen_s2' => null,
            'version' => $match->lock_version,
            'timeline' => [],
            'score_details' => $match->score_details,
        ];
    }

    private function syncNextMatch(TournamentMatch $match, ?int $teamAId, ?int $teamBId): void
    {
        $changed = $match->team_a_id !== $teamAId || $match->team_b_id !== $teamBId;

        $payload = [
            'team_a_id' => $teamAId,
            'team_b_id' => $teamBId,
        ];

        if ($changed) {
            $payload['score_a'] = 0;
            $payload['score_b'] = 0;
            $payload['winner_team_id'] = null;
            $payload['score_details'] = null;
            $payload['lock_version'] = 0;
            $payload['status'] = 'pending';
        } else {
            $payload['winner_team_id'] = $this->resolveWinnerTeamId($match, $match->score_a, $match->score_b);
        }

        $match->forceFill($payload)->save();
    }

    private function winnerTeamId(TournamentMatch $match): ?int
    {
        if ($match->winner_team_id !== null) {
            return $match->winner_team_id;
        }

        return $this->resolveWinnerTeamId($match, $match->score_a, $match->score_b);
    }
}

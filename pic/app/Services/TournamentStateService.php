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
            'groups',
            'teams' => fn ($query) => $query->orderBy('group_name')->orderBy('code'),
            'matches.teamA',
            'matches.teamB',
            'matches.winner',
        ]);

        $this->ensureKnockoutBracketStructure($tournament);

        if ($tournament->knockout_locked_at === null) {
            $this->syncUnlockedQuarterfinals($tournament);
        } else {
            $this->propagateKnockout($tournament);
        }

        $tournament->load([
            'groups',
            'teams' => fn ($query) => $query->orderBy('group_name')->orderBy('code'),
            'matches.teamA',
            'matches.teamB',
            'matches.winner',
        ]);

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
                'knockout_teams_per_group' => max(1, (int) ($tournament->knockout_teams_per_group ?? 2)),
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

    /**
     * Legacy method name kept to avoid changing controller contracts.
     */
    public function syncUnlockedQuarterfinals(Tournament $tournament): void
    {
        $tournament->loadMissing('groups', 'teams', 'matches');

        $this->ensureKnockoutBracketStructure($tournament);

        $freshTournament = $tournament->fresh();
        if (! $freshTournament instanceof Tournament) {
            return;
        }

        $freshTournament->loadMissing('groups', 'teams', 'matches');

        $structure = $this->resolveKnockoutStructure($freshTournament);
        if ($structure === null) {
            return;
        }

        $firstRound = $structure['rounds'][0] ?? null;
        if (! is_array($firstRound)) {
            return;
        }

        $matches = TournamentMatch::query()
            ->where('tournament_id', $freshTournament->id)
            ->where('phase', 'knockout')
            ->get()
            ->keyBy('match_key');

        $qualifiedTeamIds = $this->resolveQualifiedTeamIds(
            $freshTournament,
            $structure['group_names'],
            $structure['teams_per_group']
        );

        $pairings = $this->seedFirstRoundPairings($qualifiedTeamIds, $structure['bracket_size']);

        foreach ($pairings as $slot => [$teamAId, $teamBId]) {
            $matchKey = $this->buildKnockoutMatchKey($firstRound['stage'], $slot);
            $match = $matches->get($matchKey);
            if (! $match instanceof TournamentMatch) {
                continue;
            }

            $this->syncNextMatch($match, $teamAId, $teamBId);
        }

        $freshAfterSeed = $freshTournament->fresh();
        if ($freshAfterSeed instanceof Tournament) {
            $this->propagateKnockout($freshAfterSeed);
        }
    }

    public function propagateKnockout(Tournament $tournament): void
    {
        $tournament->loadMissing('groups', 'teams', 'matches');

        $structure = $this->resolveKnockoutStructure($tournament);
        if ($structure === null) {
            return;
        }

        $rounds = $structure['rounds'];
        if (count($rounds) < 2) {
            return;
        }

        $matches = TournamentMatch::query()
            ->where('tournament_id', $tournament->id)
            ->where('phase', 'knockout')
            ->get()
            ->keyBy('match_key');

        for ($roundIndex = 1; $roundIndex < count($rounds); $roundIndex++) {
            $previousRound = $rounds[$roundIndex - 1];
            $currentRound = $rounds[$roundIndex];

            for ($slot = 1; $slot <= $currentRound['match_count']; $slot++) {
                $currentKey = $this->buildKnockoutMatchKey($currentRound['stage'], $slot);
                $currentMatch = $matches->get($currentKey);
                if (! $currentMatch instanceof TournamentMatch) {
                    continue;
                }

                $prevAKey = $this->buildKnockoutMatchKey($previousRound['stage'], ($slot * 2) - 1);
                $prevBKey = $this->buildKnockoutMatchKey($previousRound['stage'], $slot * 2);

                $prevAMatch = $matches->get($prevAKey);
                $prevBMatch = $matches->get($prevBKey);

                $winnerA = $prevAMatch instanceof TournamentMatch ? $this->winnerTeamId($prevAMatch) : null;
                $winnerB = $prevBMatch instanceof TournamentMatch ? $this->winnerTeamId($prevBMatch) : null;

                $this->syncNextMatch($currentMatch, $winnerA, $winnerB);
            }
        }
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
        $groupCodes = $tournament->groups()
            ->orderBy('code')
            ->pluck('code')
            ->filter(fn ($value) => is_string($value) && $value !== '')
            ->map(fn (string $value) => strtoupper(trim($value)))
            ->values();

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

        return $groupCodes
            ->merge($teamGroups)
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
            ->whereIn('status', ['finished', 'playing'])
            ->sortBy('match_no')
            ->values();

        foreach ($matches as $match) {
            [$scoreA, $scoreB, $rallyPointA, $rallyPointB] = $this->resolvePickleballScoreCard($match);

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

            $teamA['gf'] += $rallyPointA;
            $teamA['ga'] += $rallyPointB;
            $teamB['gf'] += $rallyPointB;
            $teamB['ga'] += $rallyPointA;

            if ($scoreA > $scoreB) {
                $teamA['wins']++;
                $teamA['points'] += 1;
                $teamB['losses']++;
            } elseif ($scoreB > $scoreA) {
                $teamB['wins']++;
                $teamB['points'] += 1;
                $teamA['losses']++;
            }

            $stats[$match->team_a_id] = $teamA;
            $stats[$match->team_b_id] = $teamB;
        }

        return $stats
            ->map(function (array $team) {
                $team['diff'] = $team['pPlus'] - $team['pMinus'];
                $team['gd'] = $team['gf'] - $team['ga'];
                $team['ratio'] = $team['pMinus'] === 0 ? (float) $team['pPlus'] : round($team['pPlus'] / $team['pMinus'], 3);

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
            ->whereIn('status', ['finished', 'playing'])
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

            if (! in_array($match->status, ['finished', 'playing'], true)) {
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

    private function resolvePickleballScoreCard(TournamentMatch $match): array
    {
        $details = is_array($match->score_details) ? $match->score_details : [];
        $mode = (string) ($details['mode'] ?? '');

        if ($mode === 'manual') {
            $manualScore = is_array($details['manual_score'] ?? null) ? $details['manual_score'] : [];
            $scoreA = max(0, (int) ($manualScore['a'] ?? $match->score_a ?? 0));
            $scoreB = max(0, (int) ($manualScore['b'] ?? $match->score_b ?? 0));

            return [$scoreA, $scoreB, $scoreA, $scoreB];
        }

        $setWinA = max(0, (int) ($match->score_a ?? 0));
        $setWinB = max(0, (int) ($match->score_b ?? 0));

        [$rallyA, $rallyB] = $this->extractPickleballRallyPoints($match);
        if ($rallyA === 0 && $rallyB === 0 && ($setWinA > 0 || $setWinB > 0)) {
            $rallyA = $setWinA;
            $rallyB = $setWinB;
        }

        return [$setWinA, $setWinB, $rallyA, $rallyB];
    }

    private function extractPickleballRallyPoints(TournamentMatch $match): array
    {
        $details = is_array($match->score_details) ? $match->score_details : [];
        $mode = (string) ($details['mode'] ?? '');

        if ($mode === 'manual') {
            $manualScore = is_array($details['manual_score'] ?? null) ? $details['manual_score'] : [];

            return [
                max(0, (int) ($manualScore['a'] ?? $match->score_a ?? 0)),
                max(0, (int) ($manualScore['b'] ?? $match->score_b ?? 0)),
            ];
        }

        $sets = $details['sets'] ?? [];

        if (! is_array($sets) || $sets === []) {
            return [0, 0];
        }

        $pointA = 0;
        $pointB = 0;

        foreach ($sets as $set) {
            if (! is_array($set)) {
                continue;
            }

            $pointA += max(0, (int) ($set['a'] ?? 0));
            $pointB += max(0, (int) ($set['b'] ?? 0));
        }

        return [$pointA, $pointB];
    }

    private function formatKnockoutState(Tournament $tournament): array
    {
        $matches = $tournament->matches
            ->where('phase', 'knockout')
            ->keyBy('match_key');

        $structure = $this->resolveKnockoutStructure($tournament);
        $rounds = [];

        if ($structure !== null) {
            foreach ($structure['rounds'] as $round) {
                $roundMatches = [];

                for ($slot = 1; $slot <= $round['match_count']; $slot++) {
                    $matchKey = $this->buildKnockoutMatchKey($round['stage'], $slot);
                    $match = $matches->get($matchKey);
                    if (! $match instanceof TournamentMatch) {
                        continue;
                    }

                    $roundMatches[] = $this->formatKnockoutMatch($match);
                }

                $rounds[] = [
                    'stage' => $round['stage'],
                    'label' => $round['label'],
                    'size' => $round['size'],
                    'matches' => $roundMatches,
                ];
            }
        }

        return [
            'locked' => $tournament->knockout_locked_at !== null,
            'teams_per_group' => max(1, (int) ($tournament->knockout_teams_per_group ?? 2)),
            'bracket_size' => $structure['bracket_size'] ?? 0,
            'rounds' => $rounds,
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
            'stage' => $match->stage,
            'match_key' => $match->match_key,
            'slot_no' => $match->slot_no,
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

    private function ensureKnockoutBracketStructure(Tournament $tournament): void
    {
        $structure = $this->resolveKnockoutStructure($tournament);
        if ($structure === null) {
            return;
        }

        $existingMatches = TournamentMatch::query()
            ->where('tournament_id', $tournament->id)
            ->where('phase', 'knockout')
            ->get()
            ->keyBy('match_key');

        foreach ($structure['rounds'] as $round) {
            $stage = $round['stage'];

            for ($slot = 1; $slot <= $round['match_count']; $slot++) {
                $matchKey = $this->buildKnockoutMatchKey($stage, $slot);
                $existingMatch = $existingMatches->get($matchKey);

                if (! $existingMatch instanceof TournamentMatch) {
                    $created = TournamentMatch::query()->create([
                        'tournament_id' => $tournament->id,
                        'phase' => 'knockout',
                        'stage' => $stage,
                        'match_key' => $matchKey,
                        'slot_no' => $slot,
                        'status' => 'pending',
                        'score_a' => 0,
                        'score_b' => 0,
                        'score_details' => null,
                    ]);

                    $existingMatches->put($matchKey, $created);

                    continue;
                }

                if (
                    $existingMatch->phase !== 'knockout'
                    || $existingMatch->stage !== $stage
                    || (int) ($existingMatch->slot_no ?? 0) !== $slot
                ) {
                    $existingMatch->forceFill([
                        'phase' => 'knockout',
                        'stage' => $stage,
                        'slot_no' => $slot,
                    ])->save();
                }
            }
        }
    }

    private function resolveKnockoutStructure(Tournament $tournament): ?array
    {
        $groupNames = $this->resolveGroupNames($tournament);
        if ($groupNames === []) {
            return null;
        }

        $teamsPerGroup = max(1, (int) ($tournament->knockout_teams_per_group ?? 2));
        $totalQualified = count($groupNames) * $teamsPerGroup;
        if ($totalQualified < 2) {
            return null;
        }

        $bracketSize = $this->nextPowerOfTwo($totalQualified);

        $rounds = [];
        for ($size = $bracketSize; $size >= 2; $size = intdiv($size, 2)) {
            $stage = $this->stageCodeForRoundSize($size);
            $rounds[] = [
                'size' => $size,
                'stage' => $stage,
                'label' => $this->stageLabel($stage, $size),
                'match_count' => intdiv($size, 2),
            ];
        }

        return [
            'group_names' => $groupNames,
            'teams_per_group' => $teamsPerGroup,
            'total_qualified' => $totalQualified,
            'bracket_size' => $bracketSize,
            'rounds' => $rounds,
        ];
    }

    private function resolveQualifiedTeamIds(Tournament $tournament, array $groupNames, int $teamsPerGroup): array
    {
        $standingsByGroup = [];
        foreach ($groupNames as $groupName) {
            $standingsByGroup[$groupName] = $this->calculateStandings($tournament, $groupName);
        }

        $qualifiedTeamIds = [];

        for ($rankIndex = 0; $rankIndex < $teamsPerGroup; $rankIndex++) {
            foreach ($groupNames as $groupName) {
                $teamId = $standingsByGroup[$groupName][$rankIndex]['db_id'] ?? null;
                if ($teamId === null) {
                    continue;
                }

                $qualifiedTeamIds[] = (int) $teamId;
            }
        }

        return $qualifiedTeamIds;
    }

    private function seedFirstRoundPairings(array $qualifiedTeamIds, int $bracketSize): array
    {
        $seeds = array_values($qualifiedTeamIds);

        while (count($seeds) < $bracketSize) {
            $seeds[] = null;
        }

        $pairings = [];
        $matchCount = intdiv($bracketSize, 2);

        for ($index = 0; $index < $matchCount; $index++) {
            $pairings[$index + 1] = [
                $seeds[$index] ?? null,
                $seeds[$bracketSize - 1 - $index] ?? null,
            ];
        }

        return $pairings;
    }

    private function buildKnockoutMatchKey(string $stage, int $slot): string
    {
        if (in_array($stage, ['qf', 'sf', 'f'], true)) {
            return $stage.$slot;
        }

        return $stage.'_'.$slot;
    }

    private function stageCodeForRoundSize(int $roundSize): string
    {
        return match ($roundSize) {
            2 => 'f',
            4 => 'sf',
            8 => 'qf',
            default => 'r'.$roundSize,
        };
    }

    private function stageLabel(string $stage, int $roundSize): string
    {
        return match ($stage) {
            'f' => 'Chung kết',
            'sf' => 'Bán kết',
            'qf' => 'Tứ kết',
            default => 'Vòng 1/'.$roundSize,
        };
    }

    private function nextPowerOfTwo(int $value): int
    {
        $power = 1;

        while ($power < $value) {
            $power *= 2;
        }

        return $power;
    }

    private function syncNextMatch(TournamentMatch $match, ?int $teamAId, ?int $teamBId): void
    {
        $currentTeamAId = $match->team_a_id !== null ? (int) $match->team_a_id : null;
        $currentTeamBId = $match->team_b_id !== null ? (int) $match->team_b_id : null;

        $changed = $currentTeamAId !== $teamAId || $currentTeamBId !== $teamBId;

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
        }

        if ($teamAId === null && $teamBId === null) {
            $payload['status'] = 'pending';
            $payload['winner_team_id'] = null;
            $payload['score_a'] = 0;
            $payload['score_b'] = 0;
            $payload['score_details'] = null;
        } elseif ($teamAId !== null && $teamBId === null) {
            $payload['status'] = 'pending';
            $payload['winner_team_id'] = null;
            $payload['score_a'] = 0;
            $payload['score_b'] = 0;
            $payload['score_details'] = null;
        } elseif ($teamAId === null && $teamBId !== null) {
            $payload['status'] = 'pending';
            $payload['winner_team_id'] = null;
            $payload['score_a'] = 0;
            $payload['score_b'] = 0;
            $payload['score_details'] = null;
        } elseif (! $changed) {
            $payload['winner_team_id'] = $this->resolveWinnerTeamId($match, $match->score_a, $match->score_b);
        }

        $match->forceFill($payload)->save();
    }

    private function winnerTeamId(TournamentMatch $match): ?int
    {
        if ($match->winner_team_id !== null) {
            return (int) $match->winner_team_id;
        }

        if ($match->team_a_id !== null && $match->team_b_id === null) {
            return (int) $match->team_a_id;
        }

        if ($match->team_b_id !== null && $match->team_a_id === null) {
            return (int) $match->team_b_id;
        }

        return $this->resolveWinnerTeamId($match, $match->score_a, $match->score_b);
    }
}

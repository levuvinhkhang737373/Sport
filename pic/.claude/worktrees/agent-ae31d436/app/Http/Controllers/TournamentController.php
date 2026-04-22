<?php

namespace App\Http\Controllers;

use App\Models\GroupMatch;
use App\Models\KnockoutMatch;
use App\Models\Team;
use App\Models\Tournament;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TournamentController extends Controller
{
    public function index(): View
    {
        $tournament = Tournament::query()->where('slug', 'nkc-pickleball-pro-v5')->firstOrFail();

        return $this->renderTournament($tournament);
    }

    public function updateGroupMatch(Request $request, Tournament $tournament, GroupMatch $match): JsonResponse|RedirectResponse
    {
        abort_unless($match->tournament_id === $tournament->id, 404);

        $data = $request->validate([
            'score1' => ['nullable', 'integer', 'min:0'],
            'score2' => ['nullable', 'integer', 'min:0'],
        ]);

        $match->update([
            'score1' => $data['score1'] ?? null,
            'score2' => $data['score2'] ?? null,
        ]);

        if ($tournament->knockout_locked_at === null) {
            $this->syncUnlockedQuarterfinals($tournament->fresh());
        }

        if ($request->expectsJson()) {
            return response()->json($this->buildState($tournament->fresh()));
        }

        return redirect('/chiadiem');
    }

    public function lockKnockout(Request $request, Tournament $tournament): JsonResponse|RedirectResponse
    {
        if ($tournament->knockout_locked_at === null) {
            $tournament->forceFill([
                'knockout_locked_at' => now(),
            ])->save();
        }

        $this->syncUnlockedQuarterfinals($tournament->fresh());

        if ($request->expectsJson()) {
            return response()->json($this->buildState($tournament->fresh()));
        }

        return redirect('/chiadiem');
    }

    public function updateKnockoutMatch(Request $request, Tournament $tournament, KnockoutMatch $match): JsonResponse|RedirectResponse
    {
        abort_unless($match->tournament_id === $tournament->id, 404);

        $data = $request->validate([
            'score1' => ['nullable', 'integer', 'min:0'],
            'score2' => ['nullable', 'integer', 'min:0'],
        ]);

        $match->update([
            'score1' => $data['score1'] ?? null,
            'score2' => $data['score2'] ?? null,
            'winner_team_id' => $this->resolveWinnerTeamId($match, $data['score1'] ?? null, $data['score2'] ?? null),
        ]);

        $this->propagateKnockout($tournament->fresh());

        if ($request->expectsJson()) {
            return response()->json($this->buildState($tournament->fresh()));
        }

        return redirect('/chiadiem');
    }

    public function resetTournament(Request $request, Tournament $tournament): JsonResponse|RedirectResponse
    {
        $tournament->groupMatches()->update([
            'score1' => null,
            'score2' => null,
        ]);

        $tournament->knockoutMatches()->whereIn('stage', ['qf', 'sf', 'f'])->update([
            'score1' => null,
            'score2' => null,
            'winner_team_id' => null,
        ]);

        $tournament->knockoutMatches()->whereIn('stage', ['sf', 'f'])->update([
            'team1_id' => null,
            'team2_id' => null,
        ]);

        $tournament->forceFill([
            'knockout_locked_at' => null,
        ])->save();

        $this->syncUnlockedQuarterfinals($tournament->fresh());

        if ($request->expectsJson()) {
            return response()->json($this->buildState($tournament->fresh()));
        }

        return redirect('/chiadiem');
    }

    private function renderTournament(Tournament $tournament): View
    {
        return view('chiadiem', [
            'state' => $this->buildState($tournament->fresh()),
            'user' => request()->user(),
            'canManageTournament' => request()->user()?->isAdmin() ?? false,
        ]);
    }

    private function buildState(Tournament $tournament): array
    {
        $tournament->load([
            'teams' => fn ($query) => $query->orderBy('group_name')->orderBy('code'),
            'groupMatches.team1',
            'groupMatches.team2',
            'knockoutMatches.team1',
            'knockoutMatches.team2',
            'knockoutMatches.winner',
        ]);

        if ($tournament->knockout_locked_at === null) {
            $this->syncUnlockedQuarterfinals($tournament);
            $tournament->load([
                'knockoutMatches.team1',
                'knockoutMatches.team2',
                'knockoutMatches.winner',
            ]);
        }

        $groups = [];
        foreach (['A', 'B', 'C', 'D'] as $group) {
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

        $scores = [];
        foreach ($tournament->groupMatches as $match) {
            $scores[$match->group_name.'_m'.($match->match_no - 1)] = [
                'match_id' => $match->id,
                's1' => $match->score1 ?? '',
                's2' => $match->score2 ?? '',
            ];
        }

        $schedule = [];
        foreach (['A', 'B', 'C', 'D'] as $group) {
            $schedule[$group] = $tournament->groupMatches
                ->where('group_name', $group)
                ->sortBy('match_no')
                ->values()
                ->map(fn (GroupMatch $match) => [
                    'id' => $match->group_name.'_m'.($match->match_no - 1),
                    'match_id' => $match->id,
                    'match_no' => $match->match_no,
                    'p1' => ['id' => $match->team1->code, 'n' => $match->team1->name, 'r' => $match->team1->rating],
                    'p2' => ['id' => $match->team2->code, 'n' => $match->team2->name, 'r' => $match->team2->rating],
                    's1' => $match->score1 ?? '',
                    's2' => $match->score2 ?? '',
                ])
                ->all();
        }

        return [
            'tournament' => [
                'id' => $tournament->id,
                'name' => $tournament->name,
                'slug' => $tournament->slug,
            ],
            'groups' => $groups,
            'schedule' => $schedule,
            'scores' => $scores,
            'standings' => $standings,
            'ko' => $this->formatKnockoutState($tournament),
        ];
    }

    private function calculateStandings(Tournament $tournament, string $group): array
    {
        $teams = $tournament->teams->where('group_name', $group)->values();
        $stats = $teams->map(function (Team $team) {
            return [
                'id' => $team->code,
                'db_id' => $team->id,
                'n' => $team->name,
                'r' => $team->rating,
                'fullName' => $team->name,
                'wins' => 0,
                'pPlus' => 0,
                'pMinus' => 0,
                'diff' => 0,
                'played' => 0,
                'ratio' => 0,
            ];
        })->keyBy('db_id');

        $matches = $tournament->groupMatches
            ->where('group_name', $group)
            ->sortBy('match_no')
            ->values();

        foreach ($matches as $match) {
            if ($match->score1 === null || $match->score2 === null) {
                continue;
            }

            $team1 = $stats[$match->team1_id];
            $team2 = $stats[$match->team2_id];

            $team1['played']++;
            $team2['played']++;
            $team1['pPlus'] += $match->score1;
            $team1['pMinus'] += $match->score2;
            $team2['pPlus'] += $match->score2;
            $team2['pMinus'] += $match->score1;

            if ($match->score1 > $match->score2) {
                $team1['wins']++;
            } elseif ($match->score2 > $match->score1) {
                $team2['wins']++;
            }

            $stats[$match->team1_id] = $team1;
            $stats[$match->team2_id] = $team2;
        }

        $ranked = $stats
            ->map(function (array $team) {
                $team['diff'] = $team['pPlus'] - $team['pMinus'];
                $team['ratio'] = $team['pMinus'] === 0 ? $team['pPlus'] : round($team['pPlus'] / $team['pMinus'], 3);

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

        return $ranked;
    }

    private function formatKnockoutState(Tournament $tournament): array
    {
        $matches = $tournament->knockoutMatches->keyBy('match_key');

        return [
            'locked' => $tournament->knockout_locked_at !== null,
            'qf' => [
                'qf1' => $this->formatKnockoutMatch($matches['qf1']),
                'qf2' => $this->formatKnockoutMatch($matches['qf2']),
                'qf3' => $this->formatKnockoutMatch($matches['qf3']),
                'qf4' => $this->formatKnockoutMatch($matches['qf4']),
            ],
            'sf' => [
                'sf1' => $this->formatKnockoutMatch($matches['sf1']),
                'sf2' => $this->formatKnockoutMatch($matches['sf2']),
            ],
            'f' => [
                'f1' => $this->formatKnockoutMatch($matches['f1']),
            ],
        ];
    }

    private function formatKnockoutMatch(KnockoutMatch $match): array
    {
        return [
            'match_id' => $match->id,
            's1' => $match->score1 ?? '',
            's2' => $match->score2 ?? '',
            't1' => $match->team1?->name ?? '',
            't2' => $match->team2?->name ?? '',
        ];
    }

    private function syncUnlockedQuarterfinals(Tournament $tournament): void
    {
        $standings = [
            'A' => $this->calculateStandings($tournament->loadMissing('teams', 'groupMatches'), 'A'),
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

        foreach ($mapping as $matchKey => [$team1Id, $team2Id]) {
            $match = $tournament->knockoutMatches()->where('match_key', $matchKey)->first();
            if (! $match) {
                continue;
            }

            $match->forceFill([
                'team1_id' => $team1Id,
                'team2_id' => $team2Id,
            ])->save();
        }

        $this->propagateKnockout($tournament->fresh());
    }

    private function propagateKnockout(Tournament $tournament): void
    {
        $matches = $tournament->knockoutMatches()->get()->keyBy('match_key');

        $sf1WinnerFrom = $this->winnerTeamId($matches['qf1']) ?: null;
        $sf1WinnerFrom2 = $this->winnerTeamId($matches['qf2']) ?: null;
        $sf2WinnerFrom = $this->winnerTeamId($matches['qf3']) ?: null;
        $sf2WinnerFrom2 = $this->winnerTeamId($matches['qf4']) ?: null;

        $this->syncNextMatch($matches['sf1'], $sf1WinnerFrom, $sf1WinnerFrom2);
        $this->syncNextMatch($matches['sf2'], $sf2WinnerFrom, $sf2WinnerFrom2);

        $matches = $tournament->knockoutMatches()->get()->keyBy('match_key');
        $final1 = $this->winnerTeamId($matches['sf1']) ?: null;
        $final2 = $this->winnerTeamId($matches['sf2']) ?: null;
        $this->syncNextMatch($matches['f1'], $final1, $final2);
    }

    private function syncNextMatch(KnockoutMatch $match, ?int $team1Id, ?int $team2Id): void
    {
        $changed = $match->team1_id !== $team1Id || $match->team2_id !== $team2Id;

        $payload = [
            'team1_id' => $team1Id,
            'team2_id' => $team2Id,
        ];

        if ($changed) {
            $payload['score1'] = null;
            $payload['score2'] = null;
            $payload['winner_team_id'] = null;
        } else {
            $payload['winner_team_id'] = $this->resolveWinnerTeamId($match, $match->score1, $match->score2);
        }

        $match->forceFill($payload)->save();
    }

    private function winnerTeamId(KnockoutMatch $match): ?int
    {
        return $this->resolveWinnerTeamId($match, $match->score1, $match->score2);
    }

    private function resolveWinnerTeamId(KnockoutMatch $match, ?int $score1, ?int $score2): ?int
    {
        if ($score1 === null || $score2 === null) {
            return null;
        }

        if ($score1 === $score2) {
            return null;
        }

        return $score1 > $score2 ? $match->team1_id : $match->team2_id;
    }
}

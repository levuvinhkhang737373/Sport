"use client";

import { useMemo, useState } from "react";
import { lockKnockout, logout, resetMatch, resetTournament, scoreMatch, undoMatch } from "@/lib/api-client";
import type { AuthUser, MatchState, TournamentState } from "@/types/api";
import ResetReasonModal from "@/components/tournament/ResetReasonModal";

type TabKey = "groups" | "schedule" | "standings" | "knockout";

type TournamentData = {
  state: TournamentState;
  user: AuthUser;
  can_manage_tournament: boolean;
};

type PickleballTournamentDashboardProps = {
  initialData: TournamentData;
};

const TABS: Array<{ key: TabKey; label: string }> = [
  { key: "groups", label: "1. Cấu trúc bảng" },
  { key: "schedule", label: "2. Ghi tỉ số" },
  { key: "standings", label: "3. BXH" },
  { key: "knockout", label: "4. Nhánh chung kết" },
];

export default function PickleballTournamentDashboard({ initialData }: PickleballTournamentDashboardProps) {
  const [error, setError] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const [activeTab, setActiveTab] = useState<TabKey>("groups");
  const [data, setData] = useState<TournamentData>(initialData);
  const [resetMatchTarget, setResetMatchTarget] = useState<MatchState | null>(null);

  const canManage = data.can_manage_tournament;

  const groupList = useMemo(() => {
    return Object.entries(data.state.groups);
  }, [data]);

  async function handleScore(matchId: number, team: "a" | "b", operation: "increment" | "decrement") {
    if (!canManage) return;

    try {
      setSubmitting(true);
      const nextState = await scoreMatch(data.state.tournament.id, matchId, team, operation);
      setData({ ...data, state: nextState });
    } catch (submitError) {
      setError(submitError instanceof Error ? submitError.message : "Cập nhật điểm thất bại");
    } finally {
      setSubmitting(false);
    }
  }

  async function handleUndo(matchId: number) {
    if (!canManage) return;

    try {
      setSubmitting(true);
      const nextState = await undoMatch(data.state.tournament.id, matchId, "Undo điểm vừa cộng");
      setData({ ...data, state: nextState });
    } catch (submitError) {
      setError(submitError instanceof Error ? submitError.message : "Hoàn tác thất bại");
    } finally {
      setSubmitting(false);
    }
  }

  async function handleResetMatch(reason: string) {
    if (!canManage || !resetMatchTarget) return;

    try {
      setSubmitting(true);
      const nextState = await resetMatch(data.state.tournament.id, resetMatchTarget.match_id, reason);
      setData({ ...data, state: nextState });
      setResetMatchTarget(null);
    } catch (submitError) {
      setError(submitError instanceof Error ? submitError.message : "Reset trận thất bại");
    } finally {
      setSubmitting(false);
    }
  }

  async function handleLockKnockout() {
    if (!canManage) return;

    try {
      setSubmitting(true);
      const nextState = await lockKnockout(data.state.tournament.id);
      setData({ ...data, state: nextState });
    } catch (submitError) {
      setError(submitError instanceof Error ? submitError.message : "Chốt knockout thất bại");
    } finally {
      setSubmitting(false);
    }
  }

  async function handleResetTournament() {
    if (!canManage) return;

    try {
      setSubmitting(true);
      const nextState = await resetTournament(data.state.tournament.id);
      setData({ ...data, state: nextState });
    } catch (submitError) {
      setError(submitError instanceof Error ? submitError.message : "Reset giải đấu thất bại");
    } finally {
      setSubmitting(false);
    }
  }

  async function handleLogout() {
    try {
      await logout();
      window.location.href = "/login";
    } catch (logoutError) {
      setError(logoutError instanceof Error ? logoutError.message : "Đăng xuất thất bại");
    }
  }

  function currentSetDisplay(match: MatchState) {
    const details = match.score_details;
    if (!details) {
      return { a: 0, b: 0, sets: [] as Array<{ a: number; b: number }> };
    }

    return {
      a: details.current_set?.a ?? 0,
      b: details.current_set?.b ?? 0,
      sets: details.sets ?? [],
    };
  }

  function renderPickleballPanel(match: MatchState, teamLabelA: string, teamLabelB: string) {
    const details = currentSetDisplay(match);

    return (
      <div className="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-4">
        <p className="mb-2 text-xs font-bold uppercase text-slate-500">Set hiện tại</p>
        <div className="grid grid-cols-[1fr_auto_1fr] items-center gap-3">
          <div className="space-y-2 text-center">
            <p className="text-xs font-semibold text-slate-500">{teamLabelA}</p>
            <div className="text-4xl font-black text-blue-700">{details.a}</div>
            <div className="flex justify-center gap-2">
              <button
                onClick={() => handleScore(match.match_id, "a", "decrement")}
                disabled={!canManage || submitting}
                className="h-8 w-8 rounded-md border text-lg font-bold text-slate-700 disabled:opacity-60"
              >
                -
              </button>
              <button
                onClick={() => handleScore(match.match_id, "a", "increment")}
                disabled={!canManage || submitting}
                className="h-8 w-8 rounded-md bg-blue-600 text-lg font-bold text-white disabled:opacity-60"
              >
                +
              </button>
            </div>
          </div>

          <div className="text-sm font-black text-slate-500">:</div>

          <div className="space-y-2 text-center">
            <p className="text-xs font-semibold text-slate-500">{teamLabelB}</p>
            <div className="text-4xl font-black text-blue-700">{details.b}</div>
            <div className="flex justify-center gap-2">
              <button
                onClick={() => handleScore(match.match_id, "b", "decrement")}
                disabled={!canManage || submitting}
                className="h-8 w-8 rounded-md border text-lg font-bold text-slate-700 disabled:opacity-60"
              >
                -
              </button>
              <button
                onClick={() => handleScore(match.match_id, "b", "increment")}
                disabled={!canManage || submitting}
                className="h-8 w-8 rounded-md bg-blue-600 text-lg font-bold text-white disabled:opacity-60"
              >
                +
              </button>
            </div>
          </div>
        </div>

        <div className="mt-3 grid grid-cols-2 gap-2 text-xs">
          <div className="rounded-lg border border-emerald-200 bg-emerald-50 px-2 py-1 text-emerald-700">
            Set thắng A: <strong>{match.s1}</strong>
          </div>
          <div className="rounded-lg border border-indigo-200 bg-indigo-50 px-2 py-1 text-indigo-700">
            Set thắng B: <strong>{match.s2}</strong>
          </div>
        </div>

        <div className="mt-3 rounded-lg border border-slate-200 bg-white p-2 text-xs">
          <p className="mb-1 font-bold text-slate-600">Lịch sử set</p>
          {details.sets.length === 0 ? (
            <p className="text-slate-400">Chưa có set hoàn thành</p>
          ) : (
            <ul className="space-y-1">
              {details.sets.map((set, index) => (
                <li key={`${match.match_id}-set-${index}`} className="text-slate-700">
                  Set {index + 1}: {set.a} - {set.b}
                </li>
              ))}
            </ul>
          )}
        </div>

        {canManage ? (
          <div className="mt-3 flex flex-wrap justify-end gap-2">
            <button
              onClick={() => handleUndo(match.match_id)}
              disabled={submitting}
              className="rounded-lg border border-amber-200 bg-amber-50 px-3 py-1.5 text-xs font-bold text-amber-700 disabled:opacity-60"
            >
              Undo điểm vừa cộng
            </button>
            <button
              onClick={() => setResetMatchTarget(match)}
              disabled={submitting}
              className="rounded-lg border border-red-200 bg-red-50 px-3 py-1.5 text-xs font-bold text-red-700 disabled:opacity-60"
            >
              Reset trận
            </button>
          </div>
        ) : null}
      </div>
    );
  }

  return (
    <>
      <main className="mx-auto w-full max-w-6xl px-4 py-8">
        <header className="mb-8 flex flex-col items-start justify-between gap-4 rounded-2xl border-b-4 border-blue-600 bg-white p-6 shadow-sm md:flex-row md:items-center">
          <div>
            <h1 className="text-2xl font-black uppercase italic tracking-tight text-blue-900">{data.state.tournament.name} • Pickleball</h1>
            <p className="mt-1 text-sm font-medium text-slate-500">Điểm set hiện tại nổi bật và lịch sử set</p>
            <p className={`mt-2 text-xs font-bold ${canManage ? "text-green-600" : "text-slate-500"}`}>
              {data.user.username} • {data.user.role.toUpperCase()}
            </p>
          </div>

          <div className="flex flex-wrap gap-2">
            {canManage ? (
              <>
                <button
                  onClick={handleLockKnockout}
                  disabled={submitting}
                  className="rounded-lg bg-orange-600 px-4 py-2 text-sm font-bold text-white transition hover:bg-orange-700 disabled:cursor-not-allowed disabled:opacity-70"
                >
                  Chốt Top 8
                </button>
                <button
                  onClick={handleResetTournament}
                  disabled={submitting}
                  className="rounded-lg border bg-slate-100 px-4 py-2 text-sm font-bold text-red-600 transition hover:bg-red-50 disabled:cursor-not-allowed disabled:opacity-70"
                >
                  Reset giải
                </button>
              </>
            ) : null}

            <button
              onClick={handleLogout}
              className="rounded-lg border bg-white px-4 py-2 text-sm font-bold text-slate-700 transition hover:bg-slate-50"
            >
              Đăng xuất
            </button>
          </div>
        </header>

        <nav className="mb-8 flex gap-2 overflow-x-auto rounded-xl border bg-white p-1 shadow-sm">
          {TABS.map((tab) => (
            <button
              key={tab.key}
              onClick={() => setActiveTab(tab.key)}
              className={`rounded-lg px-4 py-3 text-xs font-bold uppercase tracking-wide transition ${
                activeTab === tab.key ? "bg-blue-600 text-white" : "text-slate-600 hover:bg-slate-50"
              }`}
            >
              {tab.label}
            </button>
          ))}
        </nav>

        {error ? (
          <div className="mb-6 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-700">{error}</div>
        ) : null}

        {activeTab === "groups" ? (
          <section className="grid grid-cols-1 gap-6 md:grid-cols-2 lg:grid-cols-4">
            {groupList.map(([groupName, teams]) => (
              <article key={groupName} className="rounded-2xl border bg-white p-4 shadow-sm">
                <h2 className="mb-4 text-sm font-black uppercase tracking-wide text-blue-700">Bảng {groupName}</h2>
                <ul className="space-y-2 text-sm text-slate-700">
                  {teams.map((team) => (
                    <li key={team.db_id} className="rounded-lg bg-slate-50 px-3 py-2">
                      <p className="font-semibold">{team.n}</p>
                      <p className="text-xs text-slate-500">Rating: {team.r}</p>
                    </li>
                  ))}
                </ul>
              </article>
            ))}
          </section>
        ) : null}

        {activeTab === "schedule" ? (
          <section className="grid grid-cols-1 gap-4 md:grid-cols-2">
            {Object.entries(data.state.schedule).flatMap(([groupName, matches]) =>
              matches.map((match) => (
                <article key={`${groupName}-${match.match_id}`} className="rounded-2xl border bg-white p-4 shadow-sm">
                  <p className="mb-1 text-xs font-bold uppercase tracking-wide text-blue-600">
                    Bảng {groupName} • Trận {match.match_no}
                  </p>
                  <div className="space-y-2">
                    <p className="rounded-lg bg-slate-50 px-3 py-2 text-sm font-semibold text-slate-700">{match.p1?.n ?? "TBD"}</p>
                    <p className="rounded-lg bg-slate-50 px-3 py-2 text-sm font-semibold text-slate-700">{match.p2?.n ?? "TBD"}</p>
                  </div>
                  {renderPickleballPanel(match, match.p1?.n ?? "Team A", match.p2?.n ?? "Team B")}
                </article>
              )),
            )}
          </section>
        ) : null}

        {activeTab === "standings" ? (
          <section className="grid grid-cols-1 gap-6 lg:grid-cols-2">
            {Object.entries(data.state.standings).map(([groupName, standings]) => (
              <article key={groupName} className="rounded-2xl border bg-white p-4 shadow-sm">
                <h2 className="mb-4 text-sm font-black uppercase tracking-wide text-blue-700">BXH bảng {groupName}</h2>
                <div className="overflow-x-auto">
                  <table className="min-w-full text-left text-sm">
                    <thead>
                      <tr className="border-b text-xs uppercase tracking-wide text-slate-500">
                        <th className="px-2 py-2">#</th>
                        <th className="px-2 py-2">Đội</th>
                        <th className="px-2 py-2">W</th>
                        <th className="px-2 py-2">+/-</th>
                        <th className="px-2 py-2">Diff</th>
                      </tr>
                    </thead>
                    <tbody>
                      {standings.map((team) => (
                        <tr key={team.db_id} className="border-b last:border-0">
                          <td className="px-2 py-2 font-black text-slate-700">{team.rank}</td>
                          <td className="px-2 py-2 font-semibold text-slate-700">{team.n}</td>
                          <td className="px-2 py-2 text-slate-600">{team.wins}</td>
                          <td className="px-2 py-2 text-slate-600">
                            {team.pPlus}/{team.pMinus}
                          </td>
                          <td className="px-2 py-2 text-slate-600">{team.diff}</td>
                        </tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </article>
            ))}
          </section>
        ) : null}

        {activeTab === "knockout" ? (
          <section className="rounded-2xl border bg-white p-6 shadow-sm">
            <h2 className="mb-6 text-lg font-black uppercase tracking-wide text-orange-600">Nhánh loại trực tiếp Pickleball</h2>

            <div className="grid grid-cols-1 gap-6 lg:grid-cols-3">
              {(["qf", "sf", "f"] as const).map((stage) => (
                <div key={stage} className="space-y-3">
                  <h3 className="text-sm font-black uppercase tracking-wide text-slate-700">{stage.toUpperCase()}</h3>
                  {Object.values(data.state.ko[stage]).map((match) => {
                    if (!match) return null;

                    return (
                      <article key={`${stage}-${match.match_id}`} className="rounded-xl border bg-slate-50 p-3">
                        <p className="text-sm font-semibold text-slate-700">{match.t1 || "TBD"}</p>
                        <p className="mb-3 text-sm font-semibold text-slate-700">{match.t2 || "TBD"}</p>
                        {renderPickleballPanel(match, match.t1 || "Team A", match.t2 || "Team B")}
                      </article>
                    );
                  })}
                </div>
              ))}
            </div>
          </section>
        ) : null}
      </main>

      <ResetReasonModal
        open={resetMatchTarget !== null}
        title="Nhập lý do reset trận"
        submitting={submitting}
        onCancel={() => setResetMatchTarget(null)}
        onConfirm={handleResetMatch}
      />
    </>
  );
}

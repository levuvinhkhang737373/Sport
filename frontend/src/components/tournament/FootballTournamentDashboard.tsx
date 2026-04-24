"use client";

import { useEffect, useMemo, useRef, useState } from "react";
import { useRouter } from "next/navigation";
import { fetchTournamentStateById, lockKnockout, logout, resetMatch, resetTournament, scoreMatch, undoMatch, updateMatchStatus } from "@/lib/api-client";
import type { AuthUser, MatchState, TournamentState } from "@/types/api";
import ResetReasonModal from "@/components/tournament/ResetReasonModal";

type TabKey = "groups" | "schedule" | "standings" | "knockout";

type TournamentData = {
  state: TournamentState;
  user: AuthUser;
  can_manage_tournament: boolean;
};

type FootballTournamentDashboardProps = {
  initialData: TournamentData;
};

const TABS: Array<{ key: TabKey; label: string }> = [
  { key: "groups", label: "1. Cấu trúc bảng" },
  { key: "schedule", label: "2. Nhập điểm trực tiếp" },
  { key: "standings", label: "3. Bảng xếp hạng bóng đá" },
  { key: "knockout", label: "4. Nhánh chung kết bóng đá" },
];

export default function FootballTournamentDashboard({ initialData }: FootballTournamentDashboardProps) {
  const router = useRouter();
  const [error, setError] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const [activeTab, setActiveTab] = useState<TabKey>("groups");
  const [data, setData] = useState<TournamentData>(initialData);
  const [resetMatchTarget, setResetMatchTarget] = useState<MatchState | null>(null);
  const [scoreDrafts, setScoreDrafts] = useState<Record<number, { a: string; b: string }>>(() => {
    if (typeof window === "undefined" || !initialData.can_manage_tournament) {
      return {};
    }

    try {
      const raw = window.localStorage.getItem(`football.scoreDrafts.${initialData.state.tournament.id}`);
      if (!raw) {
        return {};
      }

      const parsed = JSON.parse(raw) as Record<number, { a: string; b: string }>;
      return parsed && typeof parsed === "object" ? parsed : {};
    } catch {
      return {};
    }
  });
  const syncTimeoutRef = useRef<Record<number, number>>({});

  const canManage = data.can_manage_tournament;
  const draftStorageKey = `football.scoreDrafts.${data.state.tournament.id}`;

  useEffect(() => {
    if (!error) return;

    const timer = window.setTimeout(() => {
      setError("");
    }, 1500);

    return () => window.clearTimeout(timer);
  }, [error]);

  useEffect(() => {
    if (canManage) {
      return;
    }

    let cancelled = false;

    const pollState = async () => {
      try {
        const payload = await fetchTournamentStateById(data.state.tournament.id);
        if (cancelled) return;
        setData({
          state: payload.state,
          user: payload.user,
          can_manage_tournament: payload.can_manage_tournament,
        });
      } catch (err) {
        console.error("Lỗi đồng bộ dữ liệu live:", err);
      }
    };

    void pollState();
    const timer = window.setInterval(() => {
      void pollState();
    }, 2500);

    return () => {
      cancelled = true;
      window.clearInterval(timer);
    };
  }, [canManage, data.state.tournament.id]);

  const groupList = useMemo(() => {
    return Object.entries(data.state.groups);
  }, [data]);

  const standingPointsByTeamName = useMemo(() => {
    const entries = Object.values(data.state.standings).flat();

    return entries.reduce<Record<string, number>>((acc, team) => {
      acc[team.n.trim()] = Number(team.points ?? 0);
      return acc;
    }, {});
  }, [data.state.standings]);



  // Removed statusBadgeClass to match Pickleball UI

  async function handleSetScoreline(matchId: number, scoreA: number, scoreB: number, reason?: string) {
    if (!canManage) return;

    try {
      setError("");
      setSubmitting(true);
      const nextState = await scoreMatch(data.state.tournament.id, matchId, "a", undefined, reason, scoreA, scoreB);
      setData({ ...data, state: nextState });
      setScoreDrafts((prev) => {
        const next = { ...prev };
        delete next[matchId];
        return next;
      });
    } catch (submitError) {
      setError(submitError instanceof Error ? submitError.message : "Cập nhật điểm thất bại");
    } finally {
      setSubmitting(false);
    }
  }

  async function handleUndo(matchId: number) {
    if (!canManage) return;

    const match = data.state.schedule[Object.keys(data.state.schedule)[0]]?.find(m => m.match_id === matchId)
      || Object.values(data.state.schedule).flat().find(m => m.match_id === matchId);

    if (!match) return;

    const persistedA = Number(match.s1 ?? 0);
    const persistedB = Number(match.s2 ?? 0);
    const draft = readDraftScore(match);
    const hasLocalChange = Number(draft.a || 0) !== persistedA || Number(draft.b || 0) !== persistedB;

    // Nếu đang có thay đổi nháp (vừa bấm nhầm), thì chỉ cần xóa nháp để về tỉ số cũ trên server
    if (hasLocalChange) {
      if (syncTimeoutRef.current[matchId]) {
        window.clearTimeout(syncTimeoutRef.current[matchId]);
        delete syncTimeoutRef.current[matchId];
      }
      setScoreDrafts((prev) => {
        const next = { ...prev };
        delete next[matchId];
        if (typeof window !== "undefined") {
          window.localStorage.setItem(draftStorageKey, JSON.stringify(next));
        }
        return next;
      });
      return;
    }

    // Nếu nháp đã khớp server (đã lưu xong), thì mới gọi API để lùi điểm server
    try {
      setError("");
      setSubmitting(true);
      const nextState = await undoMatch(data.state.tournament.id, matchId, "Hoàn tác điểm");
      setData({ ...data, state: nextState });

      setScoreDrafts((prev) => {
        const next = { ...prev };
        delete next[matchId];
        if (typeof window !== "undefined") {
          window.localStorage.setItem(draftStorageKey, JSON.stringify(next));
        }
        return next;
      });
    } catch (submitError) {
      setError(submitError instanceof Error ? submitError.message : "Hoàn tác thất bại");
    } finally {
      setSubmitting(false);
    }
  }

  async function handleResetMatch(reason: string) {
    if (!canManage || !resetMatchTarget) return;

    try {
      setError("");
      setSubmitting(true);
      const nextState = await resetMatch(data.state.tournament.id, resetMatchTarget.match_id, reason);
      setData({ ...data, state: nextState });
      setResetMatchTarget(null);
    } catch (submitError) {
      setError(submitError instanceof Error ? submitError.message : "Đặt lại trận thất bại");
    } finally {
      setSubmitting(false);
    }
  }

  async function handleLockKnockout() {
    if (!canManage) return;

    try {
      setError("");
      setSubmitting(true);
      const nextState = await lockKnockout(data.state.tournament.id);
      setData({ ...data, state: nextState });
    } catch (submitError) {
      setError(submitError instanceof Error ? submitError.message : "Chốt vòng loại trực tiếp thất bại");
    } finally {
      setSubmitting(false);
    }
  }

  async function handleResetTournament() {
    if (!canManage) return;

    try {
      setError("");
      setSubmitting(true);
      const nextState = await resetTournament(data.state.tournament.id);
      setData({ ...data, state: nextState });
    } catch (submitError) {
      setError(submitError instanceof Error ? submitError.message : "Đặt lại giải đấu thất bại");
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

  function readDraftScore(match: MatchState) {
    return scoreDrafts[match.match_id] ?? {
      a: String(Number(match.s1 ?? 0)),
      b: String(Number(match.s2 ?? 0)),
    };
  }

  function scheduleSync(matchId: number, scoreA: number, scoreB: number) {
    if (!canManage) return;

    if (syncTimeoutRef.current[matchId]) {
      window.clearTimeout(syncTimeoutRef.current[matchId]);
    }

    syncTimeoutRef.current[matchId] = window.setTimeout(() => {
      handleSetScoreline(matchId, scoreA, scoreB, "Auto sync live score").catch(() => { });
    }, 600);
  }

  function updateDraftScore(match: MatchState, side: "a" | "b", value: string) {
    if (!/^\d{0,3}$/.test(value)) {
      return;
    }

    const current = readDraftScore(match);
    const nextDraft = {
      ...current,
      [side]: value,
    };

    setScoreDrafts((prev) => {
      const updated = {
        ...prev,
        [match.match_id]: nextDraft,
      };
      if (typeof window !== "undefined") {
        window.localStorage.setItem(draftStorageKey, JSON.stringify(updated));
      }
      return updated;
    });

    const scoreA = Number(nextDraft.a || 0);
    const scoreB = Number(nextDraft.b || 0);
    if (Number.isInteger(scoreA) && Number.isInteger(scoreB) && scoreA >= 0 && scoreB >= 0) {
      scheduleSync(match.match_id, scoreA, scoreB);
    }
  }

  function adjustDraftScore(match: MatchState, side: "a" | "b", delta: number) {
    const current = readDraftScore(match);
    const nextValue = Math.max(0, Number(current[side] || 0) + delta);

    const nextDraft = {
      ...current,
      [side]: String(nextValue),
    };

    setScoreDrafts((prev) => {
      const updated = {
        ...prev,
        [match.match_id]: nextDraft,
      };
      if (typeof window !== "undefined") {
        window.localStorage.setItem(draftStorageKey, JSON.stringify(updated));
      }
      return updated;
    });

    if (!canManage || delta === 0) {
      return;
    }

    const scoreA = Number(nextDraft.a || 0);
    const scoreB = Number(nextDraft.b || 0);

    if (Number.isInteger(scoreA) && Number.isInteger(scoreB) && scoreA >= 0 && scoreB >= 0) {
      scheduleSync(match.match_id, scoreA, scoreB);
    }
  }

  async function handleFinishMatch(match: MatchState) {
    if (!canManage) return;
    try {
      setError("");
      setSubmitting(true);

      const draft = readDraftScore(match);
      const scoreA = Number(draft.a);
      const scoreB = Number(draft.b);

      if (Number.isInteger(scoreA) && Number.isInteger(scoreB) && scoreA >= 0 && scoreB >= 0) {
        await scoreMatch(data.state.tournament.id, match.match_id, "a", undefined, "Chốt kết thúc", scoreA, scoreB);
      }

      const nextState = await updateMatchStatus(data.state.tournament.id, match.match_id, "finished");
      setData({ ...data, state: nextState });
    } catch (err) {
      setError(err instanceof Error ? err.message : "Lỗi kết thúc trận");
    } finally {
      setSubmitting(false);
    }
  }

  function getTeamNameClass(match: MatchState, side: "a" | "b"): string {
    const scoreA = Number(match.s1 ?? 0);
    const scoreB = Number(match.s2 ?? 0);

    if (match.status !== "finished" || scoreA === scoreB) {
      return "text-slate-700";
    }

    const isLoser = side === "a" ? scoreA < scoreB : scoreB < scoreA;
    return isLoser ? "text-slate-700 opacity-50" : "text-slate-700";
  }

  function renderScorePanel(match: MatchState, teamLabelA: string, teamLabelB: string) {
    return (
      <div className="mt-3 min-w-0 rounded-xl border border-slate-200 bg-slate-50 p-2.5">
        <div className="mb-2 flex items-center justify-between gap-2">
          <p className="text-xs font-bold uppercase text-slate-500">Bảng tỷ số bàn thắng</p>

        </div>

        <div className="grid grid-cols-1 items-center gap-2 sm:grid-cols-[1fr_auto_1fr]">
          <div className="min-w-0 space-y-1.5 text-center">
            <p
              title={teamLabelA}
              className={`h-8 overflow-hidden px-1 text-[11px] font-semibold leading-4 text-slate-500 ${match.status === "finished" && Number(match.s1 ?? 0) < Number(match.s2 ?? 0) ? "opacity-50" : ""}`}
            >
              {teamLabelA}
            </p>
            <div className="text-2xl font-black text-blue-700">{readDraftScore(match).a || 0}</div>
            <div className="mx-auto flex items-center justify-center gap-1">
              <button
                onClick={() => adjustDraftScore(match, "a", -1)}
                disabled={!canManage || submitting}
                className="h-8 w-8 rounded-lg border border-slate-300 bg-white text-lg font-black text-slate-600 disabled:opacity-50"
              >
                -
              </button>
              <input
                inputMode="numeric"
                value={readDraftScore(match).a}
                onChange={(event) => updateDraftScore(match, "a", event.target.value)}
                disabled={!canManage || submitting}
                className="h-9 w-14 rounded-lg border border-slate-300 bg-white text-center text-lg font-black text-blue-700 outline-none ring-blue-300 focus:ring-2 disabled:bg-slate-100"
              />
              <button
                onClick={() => adjustDraftScore(match, "a", 1)}
                disabled={!canManage || submitting}
                className="h-8 w-8 rounded-lg border border-emerald-200 bg-emerald-50 text-lg font-black text-emerald-700 disabled:opacity-50"
              >
                +
              </button>
            </div>
          </div>

          <div className="hidden text-sm font-black text-slate-500 sm:block">:</div>

          <div className="min-w-0 space-y-1.5 text-center">
            <p
              title={teamLabelB}
              className={`h-8 overflow-hidden px-1 text-[11px] font-semibold leading-4 text-slate-500 ${match.status === "finished" && Number(match.s2 ?? 0) < Number(match.s1 ?? 0) ? "opacity-50" : ""}`}
            >
              {teamLabelB}
            </p>
            <div className="text-2xl font-black text-blue-700">{readDraftScore(match).b || 0}</div>
            <div className="mx-auto flex items-center justify-center gap-1">
              <button
                onClick={() => adjustDraftScore(match, "b", -1)}
                disabled={!canManage || submitting}
                className="h-8 w-8 rounded-lg border border-slate-300 bg-white text-lg font-black text-slate-600 disabled:opacity-50"
              >
                -
              </button>
              <input
                inputMode="numeric"
                value={readDraftScore(match).b}
                onChange={(event) => updateDraftScore(match, "b", event.target.value)}
                disabled={!canManage || submitting}
                className="h-9 w-14 rounded-lg border border-slate-300 bg-white text-center text-lg font-black text-blue-700 outline-none ring-blue-300 focus:ring-2 disabled:bg-slate-100"
              />
              <button
                onClick={() => adjustDraftScore(match, "b", 1)}
                disabled={!canManage || submitting}
                className="h-8 w-8 rounded-lg border border-emerald-200 bg-emerald-50 text-lg font-black text-emerald-700 disabled:opacity-50"
              >
                +
              </button>
            </div>
          </div>
        </div>

        {canManage ? (
          <div className="mt-2.5 flex flex-wrap justify-end gap-1.5">
            <button
              onClick={() => handleFinishMatch(match)}
              disabled={submitting || match.status === "finished"}
              className="rounded-lg border border-emerald-200 bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-700 disabled:opacity-60"
            >
              KẾT THÚC TRẬN
            </button>
            <button
              onClick={() => handleUndo(match.match_id)}
              disabled={submitting}
              className="rounded-lg border border-amber-200 bg-amber-50 px-2.5 py-1 text-[11px] font-bold text-amber-700 disabled:opacity-60"
            >
              Hoàn tác
            </button>
            <button
              onClick={() => setResetMatchTarget(match)}
              disabled={submitting}
              className="rounded-lg border border-red-200 bg-red-50 px-2.5 py-1 text-[11px] font-bold text-red-700 disabled:opacity-60"
            >
              Đặt lại trận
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
            <h1 className="text-2xl font-black uppercase italic tracking-tight text-blue-900">{data.state.tournament.name} • Football</h1>
            <p className="mt-1 text-sm font-medium text-slate-500">Nhập trực tiếp tỉ số trận đấu và tự động cập nhật bảng xếp hạng</p>
            <p className={`mt-2 text-xs font-bold ${canManage ? "text-green-600" : "text-slate-500"}`}>
              {data.user.username} • {data.user.role.toUpperCase()}
            </p>
          </div>

          <div className="flex flex-wrap gap-2">
            {canManage ? (
              <>
                <button
                  onClick={() => router.push("/chiadiem/admin")}
                  className="rounded-lg border bg-white px-4 py-2 text-sm font-bold text-blue-700 transition hover:bg-blue-50"
                >
                  Quản trị giải
                </button>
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
                  Đặt lại giải
                </button>
              </>
            ) : null}

            <button
              onClick={() => router.push("/chiadiem")}
              className="rounded-lg border bg-white px-4 py-2 text-sm font-bold text-slate-700 transition hover:bg-slate-50"
            >
              Danh sách giải
            </button>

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
              className={`rounded-lg px-4 py-3 text-xs font-bold uppercase tracking-wide transition ${activeTab === tab.key ? "bg-blue-600 text-white" : "text-slate-600 hover:bg-slate-50"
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
          <section className="grid grid-cols-1 gap-4 xl:grid-cols-2">
            {Object.entries(data.state.schedule).flatMap(([groupName, matches]) =>
              matches.map((match) => (
                <article key={`${groupName}-${match.match_id}`} className="min-w-0 rounded-2xl border bg-white p-4 shadow-sm">
                  <div className="mb-1 flex items-center justify-between gap-2">
                    <p className="text-xs font-bold uppercase tracking-wide text-blue-600">
                      Bảng {groupName} • Trận {match.match_no}
                    </p>

                  </div>
                  <div className="space-y-2">
                    <p className={`rounded-lg bg-slate-50 px-3 py-2 text-sm font-semibold ${getTeamNameClass(match, "a")}`}>{match.p1?.n ?? "TBD"}</p>
                    <p className={`rounded-lg bg-slate-50 px-3 py-2 text-sm font-semibold ${getTeamNameClass(match, "b")}`}>{match.p2?.n ?? "TBD"}</p>
                  </div>
                  {renderScorePanel(match, match.p1?.n ?? "Team A", match.p2?.n ?? "Team B")}
                </article>
              )),
            )}
          </section>
        ) : null}

        {activeTab === "standings" ? (
          <section className="grid grid-cols-1 gap-6 lg:grid-cols-2">
            {Object.entries(data.state.standings).map(([groupName, standings]) => (
              <article key={groupName} className="rounded-2xl border bg-white p-4 shadow-sm">
                <h2 className="mb-4 text-sm font-black uppercase tracking-wide text-blue-700">Bảng xếp hạng bảng {groupName}</h2>
                <div className="overflow-x-auto">
                  <table className="min-w-full text-left text-sm">
                    <thead>
                      <tr className="border-b text-xs uppercase tracking-wide text-slate-500">
                        <th className="px-2 py-2">#</th>
                        <th className="px-2 py-2">Đội</th>
                        <th className="px-2 py-2">P</th>
                        <th className="px-2 py-2">W</th>
                        <th className="px-2 py-2">D</th>
                        <th className="px-2 py-2">L</th>
                        <th className="px-2 py-2">GF/GA</th>
                        <th className="px-2 py-2">GD</th>
                        <th className="px-2 py-2">Pts</th>
                      </tr>
                    </thead>
                    <tbody>
                      {standings.map((team) => (
                        <tr key={team.db_id} className="border-b last:border-0">
                          <td className="px-2 py-2 font-black text-slate-700">{team.rank}</td>
                          <td className="px-2 py-2 font-semibold text-slate-700">{team.n}</td>
                          <td className="px-2 py-2 text-slate-600">{team.played}</td>
                          <td className="px-2 py-2 text-slate-600">{team.wins}</td>
                          <td className="px-2 py-2 text-slate-600">{team.draws}</td>
                          <td className="px-2 py-2 text-slate-600">{team.losses}</td>
                          <td className="px-2 py-2 text-slate-600">
                            {team.gf}/{team.ga}
                          </td>
                          <td className="px-2 py-2 text-slate-600">{team.gd}</td>
                          <td className="px-2 py-2 font-bold text-blue-700">{team.points}</td>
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
            <h2 className="mb-2 text-lg font-black uppercase tracking-wide text-orange-600">Nhánh loại trực tiếp bóng đá</h2>
            <p className="mb-6 text-xs font-semibold text-slate-500">
              Chọn từ top {data.state.ko.teams_per_group ?? data.state.tournament.knockout_teams_per_group ?? 2} đội mỗi bảng
            </p>

            <div className="grid grid-cols-1 gap-5 lg:grid-cols-2 2xl:grid-cols-3">
              {(data.state.ko.rounds && data.state.ko.rounds.length > 0
                ? data.state.ko.rounds
                : [
                  { stage: "qf", label: "Tứ kết", size: 8, matches: Object.values(data.state.ko.qf).filter(Boolean) as MatchState[] },
                  { stage: "sf", label: "Bán kết", size: 4, matches: Object.values(data.state.ko.sf).filter(Boolean) as MatchState[] },
                  { stage: "f", label: "Chung kết", size: 2, matches: Object.values(data.state.ko.f).filter(Boolean) as MatchState[] },
                ])
                .filter((round) => round.matches.length > 0)
                .map((round) => (
                  <div key={round.stage} className="min-w-0 space-y-3">
                    <h3 className="text-sm font-black uppercase tracking-wide text-slate-700">{round.label}</h3>
                    {round.matches.map((match) => {
                      const teamNameA = (match.t1 ?? "").trim();
                      const teamNameB = (match.t2 ?? "").trim();

                      const showTeamA = teamNameA.length > 0 && (standingPointsByTeamName[teamNameA] ?? 0) > 0;
                      const showTeamB = teamNameB.length > 0 && (standingPointsByTeamName[teamNameB] ?? 0) > 0;

                      const displayTeamA = showTeamA ? teamNameA : "TBD";
                      const displayTeamB = showTeamB ? teamNameB : "TBD";

                      return (
                        <article key={`${round.stage}-${match.match_id}`} className="min-w-0 overflow-hidden rounded-xl border bg-slate-50 p-3">

                          <p title={displayTeamA} className={`truncate text-sm font-semibold ${getTeamNameClass(match, "a")}`}>{displayTeamA}</p>
                          <p title={displayTeamB} className={`mb-3 truncate text-sm font-semibold ${getTeamNameClass(match, "b")}`}>{displayTeamB}</p>
                          {renderScorePanel(match, displayTeamA, displayTeamB)}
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
        title="Nhập lý do đặt lại trận"
        submitting={submitting}
        onCancel={() => setResetMatchTarget(null)}
        onConfirm={handleResetMatch}
      />
    </>
  );
}

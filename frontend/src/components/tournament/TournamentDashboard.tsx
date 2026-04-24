"use client";

import { useEffect, useState } from "react";
import { fetchTournamentStateById } from "@/lib/api-client";
import type { AuthUser, TournamentState } from "@/types/api";
import FootballTournamentDashboard from "@/components/tournament/FootballTournamentDashboard";
import PickleballTournamentDashboard from "@/components/tournament/PickleballTournamentDashboard";

type TournamentData = {
  state: TournamentState;
  user: AuthUser;
  can_manage_tournament: boolean;
};

type TournamentDashboardProps = {
  tournamentId: number;
};

export default function TournamentDashboard({ tournamentId }: TournamentDashboardProps) {
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [data, setData] = useState<TournamentData | null>(null);

  function hydrateScheduleWithScores(payload: TournamentData): TournamentData {
    const scoreByMatchId = new Map<number, { s1: number | string; s2: number | string; status?: string; score_details?: unknown }>();

    Object.values(payload.state.scores).forEach((score) => {
      scoreByMatchId.set(Number(score.match_id), {
        s1: score.s1,
        s2: score.s2,
        status: score.status,
        score_details: (score as { score_details?: unknown }).score_details,
      });
    });

    const nextSchedule = Object.fromEntries(
      Object.entries(payload.state.schedule).map(([groupName, matches]) => [
        groupName,
        matches.map((match) => {
          const synced = scoreByMatchId.get(Number(match.match_id));
          if (!synced) {
            return match;
          }

          return {
            ...match,
            s1: synced.s1,
            s2: synced.s2,
            status: synced.status ?? match.status,
            score_details: (synced.score_details as typeof match.score_details | undefined) ?? match.score_details,
          };
        }),
      ]),
    );

    return {
      ...payload,
      state: {
        ...payload.state,
        schedule: nextSchedule,
      },
    };
  }

  useEffect(() => {
    let cancelled = false;

    async function loadState(showLoading = false) {
      if (showLoading) {
        setLoading(true);
      }

      setError("");
      try {
        const payload = await fetchTournamentStateById(tournamentId);
        if (!cancelled) {
          setData(hydrateScheduleWithScores(payload));
        }
      } catch (fetchError) {
        if (fetchError instanceof Error && fetchError.message === "UNAUTHENTICATED") {
          window.location.href = "/login";
          return;
        }

        if (!cancelled) {
          setError(fetchError instanceof Error ? fetchError.message : "Không tải được dữ liệu giải đấu");
        }
      } finally {
        if (!cancelled) {
          setLoading(false);
        }
      }
    }

    void loadState(true);
    const timer = window.setInterval(() => {
      void loadState(false);
    }, 2000);

    return () => {
      cancelled = true;
      window.clearInterval(timer);
    };
  }, [tournamentId]);

  if (loading) {
    return (
      <main className="mx-auto flex min-h-screen w-full max-w-6xl items-center justify-center px-4 py-8">
        <p className="rounded-2xl bg-white px-6 py-4 text-sm font-semibold text-slate-600 shadow">Đang tải dữ liệu...</p>
      </main>
    );
  }

  if (!data) {
    return (
      <main className="mx-auto flex min-h-screen w-full max-w-6xl items-center justify-center px-4 py-8">
        <div className="rounded-2xl border border-red-200 bg-red-50 px-6 py-4 text-sm font-semibold text-red-700">
          {error || "Không có dữ liệu"}
        </div>
      </main>
    );
  }

  if ((data.state.tournament.sport_type ?? "pickleball") === "football") {
    return <FootballTournamentDashboard initialData={data} />;
  }

  return <PickleballTournamentDashboard initialData={data} />;
}

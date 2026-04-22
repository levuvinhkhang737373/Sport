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

  useEffect(() => {
    let cancelled = false;

    async function loadState() {
      setError("");
      try {
        const payload = await fetchTournamentStateById(tournamentId);
        if (!cancelled) {
          setData(payload);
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

    void loadState();

    return () => {
      cancelled = true;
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

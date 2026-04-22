"use client";

import { useEffect, useState } from "react";
import { fetchTournamentState } from "@/lib/api-client";

export default function ChiadiemPage() {
  const [error, setError] = useState("");

  useEffect(() => {
    async function redirectToCurrentTournament() {
      try {
        const payload = await fetchTournamentState();
        const tournamentId = payload.state.tournament.id;
        window.location.href = `/chiadiem/${tournamentId}`;
      } catch (fetchError) {
        if (fetchError instanceof Error && fetchError.message === "UNAUTHENTICATED") {
          window.location.href = "/login";
          return;
        }

        setError(fetchError instanceof Error ? fetchError.message : "Không tải được dữ liệu giải đấu");
      }
    }

    void redirectToCurrentTournament();
  }, []);

  return (
    <main className="mx-auto flex min-h-screen w-full max-w-6xl items-center justify-center px-4 py-8">
      <div className="rounded-2xl bg-white px-6 py-4 text-sm font-semibold text-slate-600 shadow">
        {error || "Đang chuyển hướng vào giải đấu..."}
      </div>
    </main>
  );
}

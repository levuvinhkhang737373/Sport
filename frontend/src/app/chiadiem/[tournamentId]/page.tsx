"use client";

import { use } from "react";
import TournamentDashboard from "@/components/tournament/TournamentDashboard";

type PageProps = {
  params: Promise<{ tournamentId: string }>;
};

export default function ChiadiemTournamentPage({ params }: PageProps) {
  const { tournamentId } = use(params);
  const numericTournamentId = Number(tournamentId);

  if (!Number.isInteger(numericTournamentId) || numericTournamentId <= 0) {
    return (
      <main className="mx-auto flex min-h-screen w-full max-w-6xl items-center justify-center px-4 py-8">
        <div className="rounded-2xl border border-red-200 bg-red-50 px-6 py-4 text-sm font-semibold text-red-700">
          Tournament không hợp lệ
        </div>
      </main>
    );
  }

  return <TournamentDashboard tournamentId={numericTournamentId} />;
}

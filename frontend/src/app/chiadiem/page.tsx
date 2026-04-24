"use client";

import { useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import { listTournaments, me } from "@/lib/api-client";
import type { TournamentListItem } from "@/types/api";

export default function ChiadiemPage() {
  const router = useRouter();
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [canManage, setCanManage] = useState(false);
  const [tournaments, setTournaments] = useState<TournamentListItem[]>([]);

  useEffect(() => {
    async function loadData() {
      setError("");
      setLoading(true);

      try {
        const [currentUser, tournamentList] = await Promise.all([me(), listTournaments()]);
        setCanManage(currentUser.role === "admin");
        setTournaments(tournamentList);
      } catch (fetchError) {
        if (fetchError instanceof Error && fetchError.message === "UNAUTHENTICATED") {
          router.push("/login");
          return;
        }

        setError(fetchError instanceof Error ? fetchError.message : "Không tải được danh sách giải đấu");
      } finally {
        setLoading(false);
      }
    }

    void loadData();
  }, [router]);

  return (
    <main className="mx-auto w-full max-w-6xl px-4 py-8">
      <header className="mb-6 rounded-2xl border-b-4 border-blue-600 bg-white p-6 shadow-sm">
        <h1 className="text-2xl font-black uppercase tracking-tight text-blue-900">Danh sách giải đấu</h1>
        <p className="mt-1 text-sm text-slate-500">Chọn giải để vào màn chấm điểm</p>
        {canManage ? (
          <button
            onClick={() => router.push("/chiadiem/admin")}
            className="mt-3 rounded-lg bg-blue-600 px-4 py-2 text-xs font-bold text-white hover:bg-blue-700"
          >
            Vào trang quản trị
          </button>
        ) : null}
      </header>

      {loading ? (
        <div className="rounded-xl bg-white px-4 py-3 text-sm font-semibold text-slate-600 shadow">Đang tải dữ liệu...</div>
      ) : null}

      {error ? <div className="rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-700">{error}</div> : null}

      {!loading && !error ? (
        tournaments.length > 0 ? (
          <section className="grid grid-cols-1 gap-4 md:grid-cols-2">
            {tournaments.map((tournament) => (
              <article key={tournament.id} className="rounded-2xl border bg-white p-4 shadow-sm">
                <h2 className="text-lg font-black text-blue-800">{tournament.name}</h2>
                <p className="mt-1 text-xs text-slate-500">
                  {tournament.sport_type.toUpperCase()} • {tournament.status.toUpperCase()}
                </p>
                <p className="mt-2 text-xs text-slate-500">
                  Teams: {tournament.teams_count ?? 0} • Matches: {tournament.matches_count ?? 0} • Players: {tournament.players_count ?? 0}
                </p>

                <div className="mt-3 flex gap-2">
                  <button
                    onClick={() => router.push(`/chiadiem/${tournament.id}`)}
                    className="rounded-lg bg-blue-600 px-4 py-2 text-xs font-bold text-white hover:bg-blue-700"
                  >
                    Vào dashboard
                  </button>
                </div>
              </article>
            ))}
          </section>
        ) : (
          <div className="rounded-xl border bg-white px-4 py-3 text-sm font-semibold text-slate-600 shadow">Chưa có giải đấu nào</div>
        )
      ) : null}
    </main>
  );
}

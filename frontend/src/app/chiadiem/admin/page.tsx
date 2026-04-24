"use client";

import { useEffect, useState } from "react";
import { useRouter } from "next/navigation";
import { me } from "@/lib/api-client";
import type { AuthUser } from "@/types/api";
import TournamentAdminPanel from "@/components/admin/TournamentAdminPanel";

export default function TournamentAdminPage() {
  const router = useRouter();
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [user, setUser] = useState<AuthUser | null>(null);

  useEffect(() => {
    async function loadMe() {
      setError("");

      try {
        const currentUser = await me();
        if (currentUser.role !== "admin") {
          router.push("/chiadiem");
          return;
        }

        setUser(currentUser);
      } catch (fetchError) {
        if (fetchError instanceof Error && fetchError.message === "UNAUTHENTICATED") {
          router.push("/login");
          return;
        }

        setError(fetchError instanceof Error ? fetchError.message : "Không xác thực được người dùng");
      } finally {
        setLoading(false);
      }
    }

    void loadMe();
  }, [router]);

  if (loading) {
    return (
      <main className="mx-auto flex min-h-screen w-full max-w-6xl items-center justify-center px-4 py-8">
        <p className="rounded-2xl bg-white px-6 py-4 text-sm font-semibold text-slate-600 shadow">Đang tải quyền quản trị...</p>
      </main>
    );
  }

  if (!user) {
    return (
      <main className="mx-auto flex min-h-screen w-full max-w-6xl items-center justify-center px-4 py-8">
        <div className="rounded-2xl border border-red-200 bg-red-50 px-6 py-4 text-sm font-semibold text-red-700">
          {error || "Không có quyền truy cập"}
        </div>
      </main>
    );
  }

  return <TournamentAdminPanel user={user} />;
}

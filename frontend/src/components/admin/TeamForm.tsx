"use client";

import { FormEvent, useMemo, useState } from "react";
import { createTeam } from "@/lib/api-client";
import type { TeamItem, TournamentGroupItem, TournamentListItem } from "@/types/api";

type TeamFormProps = {
  tournaments: TournamentListItem[];
  teams: TeamItem[];
  groups: TournamentGroupItem[];
  onCreated: (team: TeamItem) => void;
};

export default function TeamForm({ tournaments, teams, groups, onCreated }: TeamFormProps) {
  const [tournamentId, setTournamentId] = useState<number>(tournaments[0]?.id ?? 0);
  const [groupName, setGroupName] = useState("");
  const [name, setName] = useState("");
  const [rating, setRating] = useState("5.0");
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState("");

  const filteredTeams = useMemo(
    () => teams.filter((team) => team.tournament_id === tournamentId),
    [teams, tournamentId],
  );

  const tournamentGroups = useMemo(
    () =>
      groups
        .filter((group) => group.tournament_id === tournamentId)
        .sort((a, b) => a.code.localeCompare(b.code)),
    [groups, tournamentId],
  );

  const selectedGroupCode = useMemo(() => {
    if (tournamentGroups.length === 0) {
      return "";
    }

    const hasCurrent = tournamentGroups.some((group) => group.code === groupName);
    return hasCurrent ? groupName : tournamentGroups[0].code;
  }, [groupName, tournamentGroups]);

  const autoCode = useMemo(() => {
    const usedCodes = new Set(filteredTeams.map((team) => team.code.trim().toUpperCase()).filter(Boolean));

    for (let index = 1; index <= 9999; index += 1) {
      const candidate = `TEAM-${String(index).padStart(4, "0")}`;
      if (!usedCodes.has(candidate)) {
        return candidate;
      }
    }

    return "";
  }, [filteredTeams]);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();

    if (!tournamentId) {
      setError("Vui lòng chọn giải đấu");
      return;
    }

    if (tournamentGroups.length === 0) {
      setError("Vui lòng tạo bảng đấu trước khi thêm đội");
      return;
    }

    if (!selectedGroupCode.trim()) {
      setError("Vui lòng chọn bảng đấu");
      return;
    }

    if (!autoCode) {
      setError("Không thể tự tạo mã đội mới. Giải đấu đã đạt giới hạn mã tự động.");
      return;
    }

    const parsedRating = Number(rating);
    if (Number.isNaN(parsedRating)) {
      setError("Rating không hợp lệ");
      return;
    }

    setSubmitting(true);
    setError("");

    try {
      const created = await createTeam(tournamentId, {
        group_name: selectedGroupCode.trim().toUpperCase(),
        code: autoCode,
        name: name.trim(),
        rating: parsedRating,
      });

      setName("");
      setRating("5.0");
      onCreated(created);
    } catch (submitError) {
      setError(submitError instanceof Error ? submitError.message : "Tạo đội thất bại");
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <form onSubmit={handleSubmit} className="space-y-3 rounded-xl border bg-white p-4 shadow-sm">
      <h3 className="text-sm font-black uppercase text-blue-700">Tạo đội</h3>

      <div>
        <label className="mb-1 block text-xs font-bold text-slate-600">Giải đấu</label>
        <select
          value={tournamentId}
          onChange={(event) => {
            const nextTournamentId = Number(event.target.value);
            setTournamentId(nextTournamentId);
            const firstGroupCode = groups
              .filter((group) => group.tournament_id === nextTournamentId)
              .sort((a, b) => a.code.localeCompare(b.code))[0]?.code;
            setGroupName(firstGroupCode ?? "");
          }}
          className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none ring-blue-400 focus:ring-2"
          disabled={submitting || tournaments.length === 0}
        >
          {tournaments.map((tournament) => (
            <option key={tournament.id} value={tournament.id}>
              • {tournament.name}
            </option>
          ))}
        </select>
      </div>

      <div className="grid gap-3 md:grid-cols-2">
        <div>
          <label className="mb-1 block text-xs font-bold text-slate-600">Bảng đấu</label>
          <select
            value={selectedGroupCode}
            onChange={(event) => setGroupName(event.target.value)}
            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none ring-blue-400 focus:ring-2"
            disabled={submitting || tournamentGroups.length === 0}
            required
          >
            {tournamentGroups.length === 0 ? <option value="">Chưa có bảng đấu</option> : null}
            {tournamentGroups.map((group) => (
              <option key={group.id} value={group.code}>
                {group.name}
              </option>
            ))}
          </select>
        </div>

        <div>
          <label className="mb-1 block text-xs font-bold text-slate-600">Rating</label>
          <input
            value={rating}
            onChange={(event) => setRating(event.target.value)}
            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none ring-blue-400 focus:ring-2"
            disabled={submitting}
            required
            type="number"
            min={0}
            max={9.9}
            step={0.1}
          />
        </div>
      </div>

      <div>
        <label className="mb-1 block text-xs font-bold text-slate-600">Tên đội</label>
        <input
          value={name}
          onChange={(event) => setName(event.target.value)}
          className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none ring-blue-400 focus:ring-2"
          disabled={submitting}
          required
        />
      </div>

      {tournamentGroups.length === 0 ? (
        <div className="rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs font-semibold text-amber-700">
          Chưa có bảng đấu trong giải này. Hãy tạo bảng đấu trước khi thêm đội.
        </div>
      ) : null}



      {error ? <p className="text-xs font-semibold text-red-600">{error}</p> : null}

      <button
        type="submit"
        disabled={submitting || tournaments.length === 0 || tournamentGroups.length === 0}
        className="rounded-lg bg-blue-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-70"
      >
        {submitting ? "Đang tạo..." : "Tạo đội"}
      </button>
    </form>
  );
}

"use client";

import { FormEvent, useMemo, useState } from "react";
import { createPlayer } from "@/lib/api-client";
import type { PlayerItem, TeamItem, TournamentListItem } from "@/types/api";

type PlayerFormProps = {
  tournaments: TournamentListItem[];
  teams: TeamItem[];
  onCreated: (player: PlayerItem) => void;
};

export default function PlayerForm({ tournaments, teams, onCreated }: PlayerFormProps) {
  const [tournamentId, setTournamentId] = useState<number>(tournaments[0]?.id ?? 0);
  const [teamId, setTeamId] = useState<number>(0);
  const [name, setName] = useState("");
  const [shirtNumber, setShirtNumber] = useState("");
  const [position, setPosition] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState("");

  const tournamentTeams = useMemo(() => {
    return teams
      .filter((team) => team.tournament_id === tournamentId)
      .sort((a, b) => (a.group_name + a.code).localeCompare(b.group_name + b.code));
  }, [teams, tournamentId]);

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();

    if (!tournamentId) {
      setError("Vui lòng chọn giải đấu");
      return;
    }

    if (!teamId) {
      setError("Vui lòng chọn đội");
      return;
    }

    if (!name.trim()) {
      setError("Tên player là bắt buộc");
      return;
    }

    setSubmitting(true);
    setError("");

    try {
      const created = await createPlayer(tournamentId, teamId, {
        name: name.trim(),
        shirt_number: shirtNumber.trim() || undefined,
        position: position.trim() || undefined,
      });

      setName("");
      setShirtNumber("");
      setPosition("");
      onCreated(created);
    } catch (submitError) {
      setError(submitError instanceof Error ? submitError.message : "Tạo player thất bại");
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <form onSubmit={handleSubmit} className="space-y-3 rounded-xl border bg-white p-4 shadow-sm">
      <h3 className="text-sm font-black uppercase text-blue-700">Tạo player</h3>

      <div className="grid gap-3 md:grid-cols-2">
        <div>
          <label className="mb-1 block text-xs font-bold text-slate-600">Giải đấu</label>
          <select
            value={tournamentId}
            onChange={(event) => {
              const nextTournamentId = Number(event.target.value);
              setTournamentId(nextTournamentId);
              const firstTeam = teams.find((team) => team.tournament_id === nextTournamentId);
              setTeamId(firstTeam?.id ?? 0);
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

        <div>
          <label className="mb-1 block text-xs font-bold text-slate-600">Đội</label>
          <select
            value={teamId}
            onChange={(event) => setTeamId(Number(event.target.value))}
            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none ring-blue-400 focus:ring-2"
            disabled={submitting || tournamentTeams.length === 0}
          >
            <option value={0}>Chọn đội</option>
            {tournamentTeams.map((team) => (
              <option key={team.id} value={team.id}>
                {team.name}
              </option>
            ))}
          </select>
        </div>
      </div>

      <div className="grid gap-3 md:grid-cols-3">
        <div className="md:col-span-2">
          <label className="mb-1 block text-xs font-bold text-slate-600">Tên player</label>
          <input
            value={name}
            onChange={(event) => setName(event.target.value)}
            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none ring-blue-400 focus:ring-2"
            disabled={submitting}
            required
          />
        </div>

        <div>
          <label className="mb-1 block text-xs font-bold text-slate-600">Số áo</label>
          <input
            value={shirtNumber}
            onChange={(event) => setShirtNumber(event.target.value)}
            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none ring-blue-400 focus:ring-2"
            disabled={submitting}
          />
        </div>
      </div>

      <div>
        <label className="mb-1 block text-xs font-bold text-slate-600">Vị trí (tuỳ chọn)</label>
        <input
          value={position}
          onChange={(event) => setPosition(event.target.value)}
          className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none ring-blue-400 focus:ring-2"
          disabled={submitting}
        />
      </div>

      {error ? <p className="text-xs font-semibold text-red-600">{error}</p> : null}

      <button
        type="submit"
        disabled={submitting || tournaments.length === 0 || tournamentTeams.length === 0}
        className="rounded-lg bg-blue-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-70"
      >
        {submitting ? "Đang tạo..." : "Tạo player"}
      </button>
    </form>
  );
}

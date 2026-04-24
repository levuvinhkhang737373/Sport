"use client";

import { FormEvent, useMemo, useState } from "react";
import { createManagedMatch, updateManagedMatch } from "@/lib/api-client";
import type { ManagedMatch, TeamItem, TournamentGroupItem, TournamentListItem } from "@/types/api";

type MatchFormProps = {
  tournaments: TournamentListItem[];
  teams: TeamItem[];
  groups: TournamentGroupItem[];
  matches: ManagedMatch[];
  onCreated: (match: ManagedMatch) => void;
  onUpdated: (match: ManagedMatch) => void;
};

export default function MatchForm({ tournaments, teams, groups, matches, onCreated, onUpdated }: MatchFormProps) {
  const [mode, setMode] = useState<"create" | "update">("create");
  const [tournamentId, setTournamentId] = useState<number>(tournaments[0]?.id ?? 0);
  const [selectedMatchId, setSelectedMatchId] = useState<number>(0);
  const [phase, setPhase] = useState<"group" | "knockout">("group");
  const [groupName, setGroupName] = useState("");
  const [matchNo, setMatchNo] = useState("1");
  const [stage, setStage] = useState("qf");
  const [matchKey, setMatchKey] = useState("qf1");
  const [slotNo, setSlotNo] = useState("1");
  const [teamAId, setTeamAId] = useState<number>(0);
  const [teamBId, setTeamBId] = useState<number>(0);
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState("");

  const tournamentGroups = useMemo(
    () =>
      groups
        .filter((group) => group.tournament_id === tournamentId)
        .sort((a, b) => a.code.localeCompare(b.code)),
    [groups, tournamentId],
  );

  const availableGroupCodes = useMemo(
    () => tournamentGroups.map((group) => group.code.trim().toUpperCase()),
    [tournamentGroups],
  );

  const normalizedGroupName = groupName.trim().toUpperCase();
  const selectedGroupName = availableGroupCodes.includes(normalizedGroupName) ? normalizedGroupName : "";

  const tournamentTeams = useMemo(
    () => teams.filter((team) => team.tournament_id === tournamentId),
    [teams, tournamentId],
  );

  const tournamentMatches = useMemo(
    () => matches.filter((match) => match.tournament_id === tournamentId),
    [matches, tournamentId],
  );

  function preloadMatch(matchId: number) {
    const selected = tournamentMatches.find((match) => match.id === matchId);
    if (!selected) {
      return;
    }

    const selectedGroupName = (selected.group_name ?? "").trim().toUpperCase();

    setPhase(selected.phase);
    setGroupName(selectedGroupName && availableGroupCodes.includes(selectedGroupName) ? selectedGroupName : "");
    setMatchNo(selected.match_no ? String(selected.match_no) : "1");
    setStage(selected.stage ?? "qf");
    setMatchKey(selected.match_key ?? "qf1");
    setSlotNo(selected.slot_no ? String(selected.slot_no) : "1");
    setTeamAId(selected.team_a_id ?? 0);
    setTeamBId(selected.team_b_id ?? 0);
  }

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();

    if (!tournamentId) {
      setError("Vui lòng chọn giải đấu");
      return;
    }

    if (teamAId !== 0 && teamBId !== 0 && teamAId === teamBId) {
      setError("Team A và Team B không được trùng nhau");
      return;
    }

    const payload: {
      phase: "group" | "knockout";
      group_name?: string;
      match_no?: number;
      stage?: string;
      match_key?: string;
      slot_no?: number;
      team_a_id?: number;
      team_b_id?: number;
    } = {
      phase,
    };

    if (phase === "group") {
      const parsedMatchNo = Number(matchNo);

      if (availableGroupCodes.length === 0) {
        setError("Giải đấu chưa có bảng. Vui lòng tạo bảng trước khi tạo trận vòng bảng");
        return;
      }

      if (!normalizedGroupName || !availableGroupCodes.includes(normalizedGroupName)) {
        setError("Vui lòng chọn bảng đấu hợp lệ cho vòng bảng");
        return;
      }

      if (!Number.isInteger(parsedMatchNo) || parsedMatchNo <= 0) {
        setError("Vòng bảng yêu cầu match_no hợp lệ");
        return;
      }

      payload.group_name = normalizedGroupName;
      payload.match_no = parsedMatchNo;
    } else {
      setError("Nhánh knockout được tự động sinh và tự set. Vui lòng thao tác ở phase Group.");
      return;
    }

    if (teamAId > 0) {
      payload.team_a_id = teamAId;
    }

    if (teamBId > 0) {
      payload.team_b_id = teamBId;
    }

    setSubmitting(true);
    setError("");

    try {
      if (mode === "create") {
        const created = await createManagedMatch(tournamentId, payload);
        setSelectedMatchId(created.id);
        onCreated(created);
      } else {
        if (!selectedMatchId) {
          throw new Error("Vui lòng chọn trận để cập nhật");
        }
        const updated = await updateManagedMatch(tournamentId, selectedMatchId, payload);
        onUpdated(updated);
      }
    } catch (submitError) {
      setError(submitError instanceof Error ? submitError.message : "Lưu trận đấu thất bại");
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <form onSubmit={handleSubmit} className="space-y-3 rounded-xl border bg-white p-4 shadow-sm">
      <div className="flex flex-wrap items-center justify-between gap-2">
        <h3 className="text-sm font-black uppercase text-blue-700">Tạo / cập nhật trận</h3>
        <div className="flex items-center gap-2 text-xs">
          <button
            type="button"
            onClick={() => setMode("create")}
            className={`rounded px-3 py-1 font-bold ${mode === "create" ? "bg-blue-600 text-white" : "bg-slate-100 text-slate-600"}`}
          >
            Create
          </button>
          <button
            type="button"
            onClick={() => setMode("update")}
            className={`rounded px-3 py-1 font-bold ${mode === "update" ? "bg-blue-600 text-white" : "bg-slate-100 text-slate-600"}`}
          >
            Update
          </button>
        </div>
      </div>

      <div>
        <label className="mb-1 block text-xs font-bold text-slate-600">Giải đấu</label>
        <select
          value={tournamentId}
          onChange={(event) => {
            const nextTournamentId = Number(event.target.value);
            setTournamentId(nextTournamentId);
            setSelectedMatchId(0);
            setGroupName("");
            setTeamAId(0);
            setTeamBId(0);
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

      {mode === "update" ? (
        <div>
          <label className="mb-1 block text-xs font-bold text-slate-600">Chọn trận</label>
          <select
            value={selectedMatchId}
            onChange={(event) => {
              const nextMatchId = Number(event.target.value);
              setSelectedMatchId(nextMatchId);
              preloadMatch(nextMatchId);
            }}
            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none ring-blue-400 focus:ring-2"
            disabled={submitting}
          >
            <option value={0}>Chọn trận cần cập nhật</option>
            {tournamentMatches.map((match) => (
              <option key={match.id} value={match.id}>
                #{match.id} • {match.phase === "group" ? `${match.group_name}-${match.match_no}` : `${match.match_key}`}
              </option>
            ))}
          </select>
        </div>
      ) : null}

      <div>
        <label className="mb-1 block text-xs font-bold text-slate-600">Phase</label>
        <select
          value={phase}
          onChange={(event) => {
            setPhase(event.target.value as "group" | "knockout");
            setGroupName("");
            setTeamAId(0);
            setTeamBId(0);
          }}
          className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none ring-blue-400 focus:ring-2"
          disabled={submitting}
        >
          <option value="group">Group</option>
        </select>
      </div>

      {phase === "group" ? (
        <div className="grid gap-3 md:grid-cols-2">
          <div>
            <label className="mb-1 block text-xs font-bold text-slate-600">Bảng đấu</label>
            <select
              value={selectedGroupName}
              onChange={(event) => {
                setGroupName(event.target.value);
                setTeamAId(0);
                setTeamBId(0);
              }}
              className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none ring-blue-400 focus:ring-2"
              disabled={submitting || tournamentGroups.length === 0}
              required
            >
              {tournamentGroups.length === 0 ? (
                <option value="">Chưa có bảng, hãy tạo bảng trước</option>
              ) : (
                <option value="">Chọn bảng đấu</option>
              )}
              {tournamentGroups.map((group) => (
                <option key={group.id} value={group.code.trim().toUpperCase()}>
                  {group.name}
                </option>
              ))}
            </select>
          </div>

          <div>
            <label className="mb-1 block text-xs font-bold text-slate-600">Match no</label>
            <input
              value={matchNo}
              onChange={(event) => setMatchNo(event.target.value)}
              type="number"
              min={1}
              className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none ring-blue-400 focus:ring-2"
              disabled={submitting}
              required
            />
          </div>
        </div>
      ) : (
        <div className="grid gap-3 md:grid-cols-3">
          <div>
            <label className="mb-1 block text-xs font-bold text-slate-600">Stage</label>
            <input
              value={stage}
              onChange={(event) => setStage(event.target.value)}
              className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none ring-blue-400 focus:ring-2"
              disabled={submitting}
              required
            />
          </div>

          <div>
            <label className="mb-1 block text-xs font-bold text-slate-600">Match key</label>
            <input
              value={matchKey}
              onChange={(event) => setMatchKey(event.target.value)}
              className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none ring-blue-400 focus:ring-2"
              disabled={submitting}
              required
            />
          </div>

          <div>
            <label className="mb-1 block text-xs font-bold text-slate-600">Slot no</label>
            <input
              value={slotNo}
              onChange={(event) => setSlotNo(event.target.value)}
              type="number"
              min={1}
              className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none ring-blue-400 focus:ring-2"
              disabled={submitting}
              required
            />
          </div>
        </div>
      )}

      <div className="grid gap-3 md:grid-cols-2">
        <div>
          <label className="mb-1 block text-xs font-bold text-slate-600">Team 1</label>
          <select
            value={teamAId}
            onChange={(event) => setTeamAId(Number(event.target.value))}
            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none ring-blue-400 focus:ring-2"
            disabled={submitting || (phase === "group" && !selectedGroupName)}
          >
            <option value={0}>Chưa thêm</option>
            {tournamentTeams
              .filter(
                (team) =>
                  phase !== "group" ||
                  (selectedGroupName !== "" && (team.group_name ?? "").trim().toUpperCase() === selectedGroupName),
              )
              .map((team) => (
                <option key={team.id} value={team.id}>
                  {team.name}
                </option>
              ))}
          </select>
        </div>

        <div>
          <label className="mb-1 block text-xs font-bold text-slate-600">Team 2</label>
          <select
            value={teamBId}
            onChange={(event) => setTeamBId(Number(event.target.value))}
            className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none ring-blue-400 focus:ring-2"
            disabled={submitting || (phase === "group" && !selectedGroupName)}
          >
            <option value={0}>Chưa thêm</option>
            {tournamentTeams
              .filter(
                (team) =>
                  phase !== "group" ||
                  (selectedGroupName !== "" && (team.group_name ?? "").trim().toUpperCase() === selectedGroupName),
              )
              .map((team) => (
                <option key={team.id} value={team.id}>
                  {team.name}
                </option>
              ))}
          </select>
        </div>
      </div>

      {error ? <p className="text-xs font-semibold text-red-600">{error}</p> : null}

      <button
        type="submit"
        disabled={
          submitting ||
          tournaments.length === 0 ||
          (phase === "group" && tournamentGroups.length === 0) ||
          (phase === "group" && !selectedGroupName) ||
          (mode === "update" && !selectedMatchId)
        }
        className="rounded-lg bg-blue-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-70"
      >
        {submitting ? "Đang lưu..." : mode === "create" ? "Tạo trận" : "Cập nhật trận"}
      </button>
    </form>
  );
}

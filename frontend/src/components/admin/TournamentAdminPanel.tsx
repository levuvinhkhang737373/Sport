"use client";

import { useEffect, useMemo, useState } from "react";
import { useRouter } from "next/navigation";
import {
  deleteGroup,
  deleteManagedMatch,
  deletePlayer,
  deleteTeam,
  listGroups,
  listMatches,
  listPlayers,
  listTeams,
  listTournaments,
  logout,
  updateGroup,
  updatePlayer,
  updateTeam,
} from "@/lib/api-client";
import type { AuthUser, ManagedMatch, PlayerItem, TeamItem, TournamentGroupItem, TournamentListItem } from "@/types/api";
import TournamentForm from "@/components/admin/TournamentForm";
import GroupForm from "@/components/admin/GroupForm";
import TeamForm from "@/components/admin/TeamForm";
import PlayerForm from "@/components/admin/PlayerForm";
import MatchForm from "@/components/admin/MatchForm";

type TournamentAdminPanelProps = {
  user: AuthUser;
};

export default function TournamentAdminPanel({ user }: TournamentAdminPanelProps) {
  const router = useRouter();
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [refreshing, setRefreshing] = useState(false);
  const [tournaments, setTournaments] = useState<TournamentListItem[]>([]);
  const [groups, setGroups] = useState<TournamentGroupItem[]>([]);
  const [teams, setTeams] = useState<TeamItem[]>([]);
  const [players, setPlayers] = useState<PlayerItem[]>([]);
  const [matches, setMatches] = useState<ManagedMatch[]>([]);
  const [selectedTournamentId, setSelectedTournamentId] = useState<number>(0);
  const [editingGroupId, setEditingGroupId] = useState<number>(0);
  const [groupDraft, setGroupDraft] = useState<{ code: string; name: string }>({
    code: "",
    name: "",
  });
  const [groupActionLoading, setGroupActionLoading] = useState(false);
  const [editingTeamId, setEditingTeamId] = useState<number>(0);
  const [teamDraft, setTeamDraft] = useState<{ group_name: string; code: string; name: string; rating: string }>({
    group_name: "A",
    code: "",
    name: "",
    rating: "5.0",
  });
  const [teamActionLoading, setTeamActionLoading] = useState(false);
  const [editingPlayerId, setEditingPlayerId] = useState<number>(0);
  const [playerDraft, setPlayerDraft] = useState<{ team_id: number; name: string; shirt_number: string; position: string }>({
    team_id: 0,
    name: "",
    shirt_number: "",
    position: "",
  });
  const [playerActionLoading, setPlayerActionLoading] = useState(false);
  const [matchActionLoading, setMatchActionLoading] = useState(false);

  const selectedGroups = useMemo(
    () =>
      groups
        .filter((group) => group.tournament_id === selectedTournamentId)
        .sort((a, b) => a.code.localeCompare(b.code)),
    [groups, selectedTournamentId],
  );

  const selectedTeams = useMemo(
    () => teams.filter((team) => team.tournament_id === selectedTournamentId),
    [teams, selectedTournamentId],
  );

  const selectedPlayers = useMemo(
    () => players.filter((player) => player.tournament_id === selectedTournamentId),
    [players, selectedTournamentId],
  );

  const selectedMatches = useMemo(
    () => matches.filter((match) => match.tournament_id === selectedTournamentId),
    [matches, selectedTournamentId],
  );

  useEffect(() => {
    const timer = window.setTimeout(() => {
      void (async () => {
        setLoading(true);
        setError("");

        try {
          const tournamentList = await listTournaments();
          setTournaments(tournamentList);

          const nextSelectedTournamentId = tournamentList[0]?.id ?? 0;
          setSelectedTournamentId(nextSelectedTournamentId);

          if (nextSelectedTournamentId > 0) {
            const [groupList, teamList, matchList] = await Promise.all([
              listGroups(nextSelectedTournamentId),
              listTeams(nextSelectedTournamentId),
              listMatches(nextSelectedTournamentId),
            ]);

            setGroups(groupList);
            setTeams(teamList);
            setMatches(matchList);

            const playersByTeam = await Promise.all(teamList.map((team) => listPlayers(nextSelectedTournamentId, team.id)));
            setPlayers(playersByTeam.flat());
          } else {
            setGroups([]);
            setTeams([]);
            setPlayers([]);
            setMatches([]);
          }
        } catch (fetchError) {
          if (fetchError instanceof Error && fetchError.message === "UNAUTHENTICATED") {
            router.push("/login");
            return;
          }

          setError(fetchError instanceof Error ? fetchError.message : "Không tải được dữ liệu quản trị");
        } finally {
          setLoading(false);
        }
      })();
    }, 0);

    return () => {
      window.clearTimeout(timer);
    };
  }, [router]);

  async function refreshSelectedTournamentData(tournamentId: number) {
    if (!tournamentId) {
      return;
    }

    setRefreshing(true);
    setError("");

    try {
      const [groupList, teamList, matchList] = await Promise.all([
        listGroups(tournamentId),
        listTeams(tournamentId),
        listMatches(tournamentId),
      ]);
      setGroups(groupList);
      setTeams(teamList);
      setMatches(matchList);
      const playersByTeam = await Promise.all(teamList.map((team) => listPlayers(tournamentId, team.id)));
      setPlayers(playersByTeam.flat());
    } catch (refreshError) {
      setError(refreshError instanceof Error ? refreshError.message : "Không tải lại được dữ liệu");
    } finally {
      setRefreshing(false);
    }
  }

  function beginEditGroup(group: TournamentGroupItem) {
    setEditingGroupId(group.id);
    setGroupDraft({
      code: group.code,
      name: group.name,
    });
  }

  function cancelEditGroup() {
    setEditingGroupId(0);
    setGroupDraft({
      code: "",
      name: "",
    });
  }

  async function handleUpdateGroup() {
    if (!selectedTournamentId || !editingGroupId) {
      return;
    }

    const normalizedCode = groupDraft.code.trim().toUpperCase();
    if (normalizedCode.length !== 1) {
      setError("Mã bảng phải là 1 ký tự");
      return;
    }

    if (!groupDraft.name.trim()) {
      setError("Tên bảng là bắt buộc");
      return;
    }

    setGroupActionLoading(true);
    setError("");

    try {
      await updateGroup(selectedTournamentId, editingGroupId, {
        code: normalizedCode,
        name: groupDraft.name.trim(),
      });
      await refreshSelectedTournamentData(selectedTournamentId);
      cancelEditGroup();
    } catch (updateError) {
      setError(updateError instanceof Error ? updateError.message : "Cập nhật bảng đấu thất bại");
    } finally {
      setGroupActionLoading(false);
    }
  }

  async function handleDeleteGroup(group: TournamentGroupItem) {
    if (!selectedTournamentId) {
      return;
    }

    const accepted = window.confirm(`Xóa bảng ${group.code} - ${group.name}?`);
    if (!accepted) {
      return;
    }

    setGroupActionLoading(true);
    setError("");

    try {
      await deleteGroup(selectedTournamentId, group.id);
      await refreshSelectedTournamentData(selectedTournamentId);

      if (editingGroupId === group.id) {
        cancelEditGroup();
      }
    } catch (deleteError) {
      setError(deleteError instanceof Error ? deleteError.message : "Xóa bảng đấu thất bại");
    } finally {
      setGroupActionLoading(false);
    }
  }

  function beginEditTeam(team: TeamItem) {
    setEditingTeamId(team.id);
    setTeamDraft({
      group_name: team.group_name,
      code: team.code,
      name: team.name,
      rating: String(team.rating),
    });
  }

  function cancelEditTeam() {
    setEditingTeamId(0);
    setTeamDraft({
      group_name: "A",
      code: "",
      name: "",
      rating: "5.0",
    });
  }

  function beginEditPlayer(player: PlayerItem) {
    setEditingPlayerId(player.id);
    setPlayerDraft({
      team_id: player.team_id,
      name: player.name,
      shirt_number: player.shirt_number ?? "",
      position: player.position ?? "",
    });
  }

  function cancelEditPlayer() {
    setEditingPlayerId(0);
    setPlayerDraft({
      team_id: 0,
      name: "",
      shirt_number: "",
      position: "",
    });
  }

  async function handleUpdatePlayer() {
    if (!selectedTournamentId || !editingPlayerId || !playerDraft.team_id) {
      return;
    }

    if (!playerDraft.name.trim()) {
      setError("Tên player là bắt buộc");
      return;
    }

    setPlayerActionLoading(true);
    setError("");

    try {
      await updatePlayer(selectedTournamentId, playerDraft.team_id, editingPlayerId, {
        name: playerDraft.name.trim(),
        shirt_number: playerDraft.shirt_number.trim() || null,
        position: playerDraft.position.trim() || null,
      });

      await refreshSelectedTournamentData(selectedTournamentId);
      cancelEditPlayer();
    } catch (updateError) {
      setError(updateError instanceof Error ? updateError.message : "Cập nhật player thất bại");
    } finally {
      setPlayerActionLoading(false);
    }
  }

  async function handleDeletePlayer(player: PlayerItem) {
    if (!selectedTournamentId) {
      return;
    }

    const teamCode = player.team?.code ? ` (${player.team.code})` : "";
    const accepted = window.confirm(`Xóa player ${player.name}${teamCode}?`);
    if (!accepted) {
      return;
    }

    setPlayerActionLoading(true);
    setError("");

    try {
      await deletePlayer(selectedTournamentId, player.team_id, player.id);
      await refreshSelectedTournamentData(selectedTournamentId);

      if (editingPlayerId === player.id) {
        cancelEditPlayer();
      }
    } catch (deleteError) {
      setError(deleteError instanceof Error ? deleteError.message : "Xóa player thất bại");
    } finally {
      setPlayerActionLoading(false);
    }
  }

  async function handleUpdateTeam() {
    if (!selectedTournamentId || !editingTeamId) {
      return;
    }

    const parsedRating = Number(teamDraft.rating);
    if (Number.isNaN(parsedRating)) {
      setError("Rating không hợp lệ");
      return;
    }

    setTeamActionLoading(true);
    setError("");

    try {
      await updateTeam(selectedTournamentId, editingTeamId, {
        group_name: teamDraft.group_name.trim().toUpperCase(),
        code: teamDraft.code.trim(),
        name: teamDraft.name.trim(),
        rating: parsedRating,
      });

      await refreshSelectedTournamentData(selectedTournamentId);
      cancelEditTeam();
    } catch (updateError) {
      setError(updateError instanceof Error ? updateError.message : "Cập nhật đội thất bại");
    } finally {
      setTeamActionLoading(false);
    }
  }

  async function handleDeleteTeam(team: TeamItem) {
    if (!selectedTournamentId) {
      return;
    }

    const accepted = window.confirm(`Xóa đội [${team.group_name}] ${team.code} - ${team.name}?`);
    if (!accepted) {
      return;
    }

    setTeamActionLoading(true);
    setError("");

    try {
      await deleteTeam(selectedTournamentId, team.id);
      await refreshSelectedTournamentData(selectedTournamentId);

      if (editingTeamId === team.id) {
        cancelEditTeam();
      }
    } catch (deleteError) {
      setError(deleteError instanceof Error ? deleteError.message : "Xóa đội thất bại");
    } finally {
      setTeamActionLoading(false);
    }
  }

  async function handleDeleteMatch(match: ManagedMatch) {
    if (!selectedTournamentId) {
      return;
    }

    const matchLabel =
      match.phase === "group"
        ? `${match.group_name ?? "?"}-${match.match_no ?? "?"}`
        : (match.match_key ?? `KO-${match.id}`);

    const accepted = window.confirm(`Xóa trận #${match.id} (${matchLabel})?`);
    if (!accepted) {
      return;
    }

    setMatchActionLoading(true);
    setError("");

    try {
      await deleteManagedMatch(selectedTournamentId, match.id);
      await refreshSelectedTournamentData(selectedTournamentId);
    } catch (deleteError) {
      setError(deleteError instanceof Error ? deleteError.message : "Xóa trận thất bại");
    } finally {
      setMatchActionLoading(false);
    }
  }

  async function handleLogout() {
    try {
      await logout();
      router.push("/login");
    } catch (logoutError) {
      setError(logoutError instanceof Error ? logoutError.message : "Đăng xuất thất bại");
    }
  }

  if (loading) {
    return (
      <main className="mx-auto flex min-h-screen w-full max-w-6xl items-center justify-center px-4 py-8">
        <p className="rounded-2xl bg-white px-6 py-4 text-sm font-semibold text-slate-600 shadow">Đang tải dữ liệu quản trị...</p>
      </main>
    );
  }

  return (
    <main className="mx-auto w-full max-w-[1400px] px-4 py-6 md:px-6 xl:px-8">
      <header className="mb-5 flex flex-wrap items-center justify-between gap-3 rounded-2xl border-b-4 border-blue-600 bg-white p-5 shadow-sm">
        <div>
          <h1 className="text-xl font-black uppercase tracking-tight text-blue-900">Quản trị giải đấu</h1>
          <p className="mt-1 text-xs font-semibold text-slate-500">
            {user.username} • {user.role.toUpperCase()}
          </p>
        </div>

        <div className="flex flex-wrap items-center gap-2">
          <button
            onClick={() => router.push("/chiadiem")}
            className="rounded-lg border bg-white px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50"
          >
            Danh sách giải
          </button>
          <button
            onClick={handleLogout}
            className="rounded-lg border bg-white px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-50"
          >
            Đăng xuất
          </button>
        </div>
      </header>

      {error ? <div className="mb-4 rounded-xl border border-red-200 bg-red-50 px-4 py-3 text-sm font-semibold text-red-700">{error}</div> : null}

      <section className="mb-5 rounded-xl border bg-white p-4 shadow-sm">
        <div className="flex flex-wrap items-center gap-3">
          <label className="text-xs font-bold text-slate-600">Giải đang xem</label>
          <select
            value={selectedTournamentId}
            onChange={(event) => {
              const tournamentId = Number(event.target.value);
              setSelectedTournamentId(tournamentId);
              cancelEditGroup();
              cancelEditTeam();
              cancelEditPlayer();
              void refreshSelectedTournamentData(tournamentId);
            }}
            className="min-w-[240px] rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none ring-blue-400 focus:ring-2"
          >
            {tournaments.map((tournament) => (
              <option key={tournament.id} value={tournament.id}>
                • {tournament.name} ({tournament.sport_type})
              </option>
            ))}
          </select>

          <button
            onClick={() => void refreshSelectedTournamentData(selectedTournamentId)}
            disabled={refreshing || !selectedTournamentId}
            className="rounded-lg border bg-slate-100 px-3 py-2 text-xs font-bold text-slate-700 hover:bg-slate-200 disabled:opacity-70"
          >
            {refreshing ? "Đang tải lại..." : "Tải lại"}
          </button>
        </div>
      </section>

      <section className="grid grid-cols-1 gap-4 xl:grid-cols-2">
        <TournamentForm
          onCreated={(created) => {
            const nextList: TournamentListItem[] = [
              {
                ...created,
                teams_count: 0,
                players_count: 0,
                matches_count: 0,
              },
              ...tournaments,
            ];
            setTournaments(nextList);
            setSelectedTournamentId(created.id);
            setGroups([]);
            setTeams([]);
            setPlayers([]);
            setMatches([]);
          }}
        />

        <GroupForm
          key={`group-form-${selectedTournamentId}`}
          tournaments={tournaments}
          groups={groups}
          onCreated={(group) => {
            if (group.tournament_id === selectedTournamentId) {
              setGroups((prev) => [...prev, group].sort((a, b) => a.code.localeCompare(b.code)));
            }
          }}
        />

        <TeamForm
          key={`team-form-${selectedTournamentId}`}
          tournaments={tournaments}
          teams={teams}
          groups={groups}
          onCreated={(team) => {
            if (team.tournament_id === selectedTournamentId) {
              setTeams((prev) => [...prev, team]);
            }
          }}
        />

        <PlayerForm
          key={`player-form-${selectedTournamentId}`}
          tournaments={tournaments}
          teams={teams}
          onCreated={(player) => {
            if (player.tournament_id === selectedTournamentId) {
              setPlayers((prev) => [...prev, player]);
            }
          }}
        />

        <MatchForm
          key={`match-form-${selectedTournamentId}`}
          tournaments={tournaments}
          teams={teams}
          groups={groups}
          matches={matches}
          onCreated={(match) => {
            if (match.tournament_id === selectedTournamentId) {
              setMatches((prev) => [...prev, match]);
            }
          }}
          onUpdated={(updated) => {
            if (updated.tournament_id === selectedTournamentId) {
              setMatches((prev) => prev.map((item) => (item.id === updated.id ? updated : item)));
            }
          }}
        />
      </section>

      <section className="mt-6 grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-4">
        <article className="min-h-[420px] rounded-xl border bg-white p-4 shadow-sm">
          <h2 className="mb-2 text-sm font-black uppercase text-blue-700">Bảng đấu ({selectedGroups.length})</h2>

          {selectedGroups.length === 0 ? <p className="text-xs text-slate-500">Chưa có bảng đấu trong giải này.</p> : null}

          <ul className="space-y-2 text-xs text-slate-700">
            {selectedGroups.map((group) => (
              <li key={group.id} className="rounded-lg border border-slate-200 p-2">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <p className="font-semibold text-slate-700">
                    {group.name}
                    <span className="ml-2 font-normal text-slate-500">
                      Đội: {group.teams_count} • Trận: {group.matches_count}
                    </span>
                  </p>

                  <div className="flex items-center gap-2">
                    <button
                      onClick={() => beginEditGroup(group)}
                      disabled={groupActionLoading}
                      className="rounded-md border border-blue-200 bg-blue-50 px-2 py-1 text-[11px] font-bold text-blue-700 hover:bg-blue-100 disabled:opacity-70"
                    >
                      Edit
                    </button>
                    <button
                      onClick={() => void handleDeleteGroup(group)}
                      disabled={groupActionLoading}
                      className="rounded-md border border-red-200 bg-red-50 px-2 py-1 text-[11px] font-bold text-red-700 hover:bg-red-100 disabled:opacity-70"
                    >
                      Delete
                    </button>
                  </div>
                </div>

                {editingGroupId === group.id ? (
                  <div className="mt-3 space-y-2 rounded-lg bg-slate-50 p-2">
                    <div className="grid gap-2 md:grid-cols-2">
                      <input
                        value={groupDraft.code}
                        onChange={(event) => setGroupDraft((prev) => ({ ...prev, code: event.target.value }))}
                        maxLength={1}
                        disabled={groupActionLoading}
                        className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs uppercase outline-none ring-blue-400 focus:ring-2"
                        placeholder="Mã bảng"
                      />
                      <input
                        value={groupDraft.name}
                        onChange={(event) => setGroupDraft((prev) => ({ ...prev, name: event.target.value }))}
                        disabled={groupActionLoading}
                        className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs outline-none ring-blue-400 focus:ring-2"
                        placeholder="Tên bảng"
                      />
                    </div>

                    <div className="flex items-center gap-2">
                      <button
                        onClick={() => void handleUpdateGroup()}
                        disabled={groupActionLoading}
                        className="rounded-md bg-blue-600 px-3 py-1.5 text-[11px] font-bold text-white disabled:opacity-70"
                      >
                        {groupActionLoading ? "Đang lưu..." : "Lưu"}
                      </button>
                      <button
                        onClick={cancelEditGroup}
                        disabled={groupActionLoading}
                        className="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-[11px] font-bold text-slate-700 disabled:opacity-70"
                      >
                        Hủy
                      </button>
                    </div>
                  </div>
                ) : null}
              </li>
            ))}
          </ul>
        </article>

        <article className="min-h-[420px] rounded-xl border bg-white p-4 shadow-sm">
          <h2 className="mb-2 text-sm font-black uppercase text-blue-700">Teams ({selectedTeams.length})</h2>

          {selectedTeams.length === 0 ? <p className="text-xs text-slate-500">Chưa có đội trong giải này.</p> : null}

          <ul className="space-y-2 text-xs text-slate-700">
            {selectedTeams.map((team) => (
              <li key={team.id} className="rounded-lg border border-slate-200 p-2">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <p className="font-semibold text-slate-700">
                    {team.name}
                    <span className="ml-2 font-normal text-slate-500">Rating: {team.rating}</span>
                  </p>

                  <div className="flex items-center gap-2">
                    <button
                      onClick={() => beginEditTeam(team)}
                      disabled={teamActionLoading}
                      className="rounded-md border border-blue-200 bg-blue-50 px-2 py-1 text-[11px] font-bold text-blue-700 hover:bg-blue-100 disabled:opacity-70"
                    >
                      Edit
                    </button>
                    <button
                      onClick={() => void handleDeleteTeam(team)}
                      disabled={teamActionLoading}
                      className="rounded-md border border-red-200 bg-red-50 px-2 py-1 text-[11px] font-bold text-red-700 hover:bg-red-100 disabled:opacity-70"
                    >
                      Delete
                    </button>
                  </div>
                </div>

                {editingTeamId === team.id ? (
                  <div className="mt-3 space-y-2 rounded-lg bg-slate-50 p-2">
                    <div className="grid gap-2 md:grid-cols-4">
                      <input
                        value={teamDraft.group_name}
                        onChange={(event) => setTeamDraft((prev) => ({ ...prev, group_name: event.target.value }))}
                        maxLength={1}
                        disabled={teamActionLoading}
                        className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs outline-none ring-blue-400 focus:ring-2"
                        placeholder="Bảng"
                      />
                      <input
                        value={teamDraft.code}
                        onChange={(event) => setTeamDraft((prev) => ({ ...prev, code: event.target.value }))}
                        disabled={teamActionLoading}
                        className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs outline-none ring-blue-400 focus:ring-2"
                        placeholder="Mã đội"
                      />
                      <input
                        value={teamDraft.name}
                        onChange={(event) => setTeamDraft((prev) => ({ ...prev, name: event.target.value }))}
                        disabled={teamActionLoading}
                        className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs outline-none ring-blue-400 focus:ring-2"
                        placeholder="Tên đội"
                      />
                      <input
                        type="number"
                        min={0}
                        max={9.9}
                        step={0.1}
                        value={teamDraft.rating}
                        onChange={(event) => setTeamDraft((prev) => ({ ...prev, rating: event.target.value }))}
                        disabled={teamActionLoading}
                        className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs outline-none ring-blue-400 focus:ring-2"
                        placeholder="Rating"
                      />
                    </div>

                    <div className="flex items-center gap-2">
                      <button
                        onClick={() => void handleUpdateTeam()}
                        disabled={teamActionLoading}
                        className="rounded-md bg-blue-600 px-3 py-1.5 text-[11px] font-bold text-white disabled:opacity-70"
                      >
                        {teamActionLoading ? "Đang lưu..." : "Lưu"}
                      </button>
                      <button
                        onClick={cancelEditTeam}
                        disabled={teamActionLoading}
                        className="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-[11px] font-bold text-slate-700 disabled:opacity-70"
                      >
                        Hủy
                      </button>
                    </div>
                  </div>
                ) : null}
              </li>
            ))}
          </ul>
        </article>

        <article className="min-h-[420px] rounded-xl border bg-white p-4 shadow-sm">
          <h2 className="mb-2 text-sm font-black uppercase text-blue-700">Players ({selectedPlayers.length})</h2>

          {selectedPlayers.length === 0 ? <p className="text-xs text-slate-500">Chưa có player trong giải này.</p> : null}

          <ul className="space-y-2 text-xs text-slate-700">
            {selectedPlayers.map((player) => (
              <li key={player.id} className="rounded-lg border border-slate-200 p-2">
                <div className="flex flex-wrap items-center justify-between gap-2">
                  <div>
                    <p className="font-semibold text-slate-700">
                      {player.name}
                      {player.team?.code ? ` - Team:(${player.team.name})` : ""}
                    </p>
                    <p className="text-[11px] text-slate-500">
                      Số áo: {player.shirt_number || "-"} • Vị trí: {player.position || "-"}
                    </p>
                  </div>

                  <div className="flex items-center gap-2">
                    <button
                      onClick={() => beginEditPlayer(player)}
                      disabled={playerActionLoading}
                      className="rounded-md border border-blue-200 bg-blue-50 px-2 py-1 text-[11px] font-bold text-blue-700 hover:bg-blue-100 disabled:opacity-70"
                    >
                      Edit
                    </button>
                    <button
                      onClick={() => void handleDeletePlayer(player)}
                      disabled={playerActionLoading}
                      className="rounded-md border border-red-200 bg-red-50 px-2 py-1 text-[11px] font-bold text-red-700 hover:bg-red-100 disabled:opacity-70"
                    >
                      Delete
                    </button>
                  </div>
                </div>

                {editingPlayerId === player.id ? (
                  <div className="mt-3 space-y-2 rounded-lg bg-slate-50 p-2">
                    <div className="grid gap-2 md:grid-cols-3">
                      <input
                        value={playerDraft.name}
                        onChange={(event) => setPlayerDraft((prev) => ({ ...prev, name: event.target.value }))}
                        disabled={playerActionLoading}
                        className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs outline-none ring-blue-400 focus:ring-2"
                        placeholder="Tên player"
                      />
                      <input
                        value={playerDraft.shirt_number}
                        onChange={(event) => setPlayerDraft((prev) => ({ ...prev, shirt_number: event.target.value }))}
                        disabled={playerActionLoading}
                        className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs outline-none ring-blue-400 focus:ring-2"
                        placeholder="Số áo"
                      />
                      <input
                        value={playerDraft.position}
                        onChange={(event) => setPlayerDraft((prev) => ({ ...prev, position: event.target.value }))}
                        disabled={playerActionLoading}
                        className="rounded-lg border border-slate-300 px-2 py-1.5 text-xs outline-none ring-blue-400 focus:ring-2"
                        placeholder="Vị trí"
                      />
                    </div>

                    <div className="flex items-center gap-2">
                      <button
                        onClick={() => void handleUpdatePlayer()}
                        disabled={playerActionLoading}
                        className="rounded-md bg-blue-600 px-3 py-1.5 text-[11px] font-bold text-white disabled:opacity-70"
                      >
                        {playerActionLoading ? "Đang lưu..." : "Lưu"}
                      </button>
                      <button
                        onClick={cancelEditPlayer}
                        disabled={playerActionLoading}
                        className="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-[11px] font-bold text-slate-700 disabled:opacity-70"
                      >
                        Hủy
                      </button>
                    </div>
                  </div>
                ) : null}
              </li>
            ))}
          </ul>
        </article>

        <article className="min-h-[420px] rounded-xl border bg-white p-4 shadow-sm">
          <h2 className="mb-2 text-sm font-black uppercase text-blue-700">Matches ({selectedMatches.length})</h2>

          {selectedMatches.length === 0 ? <p className="text-xs text-slate-500">Chưa có trận trong giải này.</p> : null}

          <ul className="space-y-2 text-xs text-slate-700">
            {selectedMatches.map((match) => {
              const isGroup = match.phase === "group";
              const phaseLabel = isGroup ? "Vòng bảng" : "Knockout";
              const phaseClass = isGroup
                ? "border-blue-200 bg-blue-50 text-blue-700"
                : "border-orange-200 bg-orange-50 text-orange-700";

              const codeLabel = isGroup
                ? `${match.group_name ?? "?"} • Trận ${match.match_no ?? "?"}`
                : `${match.stage?.toUpperCase() ?? "KO"} • ${match.match_key ?? "?"} • Slot ${match.slot_no ?? "?"}`;

              const teamAName = match.team_a?.name ?? "Chưa có đội A";
              const teamBName = match.team_b?.name ?? "Chưa có đội B";

              return (
                <li key={match.id} className="rounded-lg border border-slate-200 p-2">
                  <div className="flex flex-wrap items-start justify-between gap-2">
                    <div className="min-w-0 space-y-1">
                      <div className="flex flex-wrap items-center gap-2">
                        <span className={`rounded-full border px-2 py-0.5 text-[10px] font-bold uppercase ${phaseClass}`}>{phaseLabel}</span>
                        <p className="font-semibold text-slate-700">Bảng • {codeLabel}</p>
                      </div>

                      <p className="truncate text-[11px] font-semibold text-slate-700">{teamAName}</p>
                      <p className="truncate text-[11px] font-semibold text-slate-700">{teamBName}</p>

                      <p className="text-[11px] text-slate-500">
                        Trạng thái: {match.status} • Tỉ số: {match.score_a}-{match.score_b}
                      </p>
                    </div>

                    <button
                      onClick={() => void handleDeleteMatch(match)}
                      disabled={matchActionLoading}
                      className="rounded-md border border-red-200 bg-red-50 px-2 py-1 text-[11px] font-bold text-red-700 hover:bg-red-100 disabled:opacity-70"
                    >
                      Delete
                    </button>
                  </div>
                </li>
              );
            })}
          </ul>
        </article>
      </section>
    </main>
  );
}

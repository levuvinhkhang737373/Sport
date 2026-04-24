"use client";

import { FormEvent, useMemo, useState } from "react";
import { createGroup } from "@/lib/api-client";
import type { TournamentGroupItem, TournamentListItem } from "@/types/api";

type GroupFormProps = {
    tournaments: TournamentListItem[];
    groups: TournamentGroupItem[];
    onCreated: (group: TournamentGroupItem) => void;
};

export default function GroupForm({ tournaments, groups, onCreated }: GroupFormProps) {
    const [tournamentId, setTournamentId] = useState<number>(tournaments[0]?.id ?? 0);
    const [name, setName] = useState("");
    const [submitting, setSubmitting] = useState(false);
    const [error, setError] = useState("");

    const tournamentGroups = useMemo(
        () =>
            groups
                .filter((group) => group.tournament_id === tournamentId)
                .sort((a, b) => a.code.localeCompare(b.code)),
        [groups, tournamentId],
    );

    const autoCode = useMemo(() => {
        const usedCodes = new Set(
            tournamentGroups
                .map((group) => group.code.trim().toUpperCase())
                .filter((groupCode) => groupCode.length === 1),
        );

        const candidates = "ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789";
        for (const candidate of candidates) {
            if (!usedCodes.has(candidate)) {
                return candidate;
            }
        }

        return "";
    }, [tournamentGroups]);

    async function handleSubmit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        if (!tournamentId) {
            setError("Vui lòng chọn giải đấu");
            return;
        }

        if (!name.trim()) {
            setError("Tên bảng đấu là bắt buộc");
            return;
        }

        if (!autoCode) {
            setError("Không thể tự tạo mã bảng mới. Giải đấu đã đạt giới hạn mã tự động.");
            return;
        }

        setSubmitting(true);
        setError("");

        try {
            const created = await createGroup(tournamentId, {
                code: autoCode,
                name: name.trim(),
            });

            setName("");
            onCreated(created);
        } catch (submitError) {
            setError(submitError instanceof Error ? submitError.message : "Tạo bảng đấu thất bại");
        } finally {
            setSubmitting(false);
        }
    }

    return (
        <form onSubmit={handleSubmit} className="space-y-3 rounded-xl border bg-white p-4 shadow-sm">
            <h3 className="text-sm font-black uppercase text-blue-700">Tạo bảng đấu</h3>

            <div>
                <label className="mb-1 block text-xs font-bold text-slate-600">Giải đấu</label>
                <select
                    value={tournamentId}
                    onChange={(event) => setTournamentId(Number(event.target.value))}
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
                <label className="mb-1 block text-xs font-bold text-slate-600">Tên bảng</label>
                <input
                    value={name}
                    onChange={(event) => setName(event.target.value)}
                    className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none ring-blue-400 focus:ring-2"
                    disabled={submitting}
                    required
                />
            </div>



            {error ? <p className="text-xs font-semibold text-red-600">{error}</p> : null}

            <button
                type="submit"
                disabled={submitting || tournaments.length === 0}
                className="rounded-lg bg-blue-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-70"
            >
                {submitting ? "Đang tạo..." : "Tạo bảng đấu"}
            </button>
        </form>
    );
}

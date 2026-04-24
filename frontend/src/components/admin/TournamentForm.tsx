"use client";

import { FormEvent, useState } from "react";
import { createTournament } from "@/lib/api-client";
import type { SportType, TournamentDetail } from "@/types/api";

type TournamentFormProps = {
  onCreated: (tournament: TournamentDetail) => void;
};

export default function TournamentForm({ onCreated }: TournamentFormProps) {
  const [name, setName] = useState("");
  const [sportType, setSportType] = useState<SportType>("pickleball");
  const [knockoutTeamsPerGroup, setKnockoutTeamsPerGroup] = useState("2");
  const [submitting, setSubmitting] = useState(false);
  const [error, setError] = useState("");

  async function handleSubmit(event: FormEvent<HTMLFormElement>) {
    event.preventDefault();
    if (!name.trim()) {
      setError("Tên giải đấu là bắt buộc");
      return;
    }

    const parsedKnockoutTeamsPerGroup = Number(knockoutTeamsPerGroup);
    if (!Number.isInteger(parsedKnockoutTeamsPerGroup) || parsedKnockoutTeamsPerGroup <= 0) {
      setError("Số đội vào nhánh KO mỗi bảng phải là số nguyên dương");
      return;
    }

    setSubmitting(true);
    setError("");

    try {
      const created = await createTournament({
        name: name.trim(),
        sport_type: sportType,
        knockout_teams_per_group: parsedKnockoutTeamsPerGroup,
      });

      setName("");
      setSportType("pickleball");
      setKnockoutTeamsPerGroup("2");
      onCreated(created);
    } catch (submitError) {
      setError(submitError instanceof Error ? submitError.message : "Tạo giải đấu thất bại");
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <form onSubmit={handleSubmit} className="space-y-3 rounded-xl border bg-white p-4 shadow-sm">
      <h3 className="text-sm font-black uppercase text-blue-700">Tạo giải đấu</h3>

      <div>
        <label className="mb-1 block text-xs font-bold text-slate-600">Tên giải</label>
        <input
          value={name}
          onChange={(event) => setName(event.target.value)}
          className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none ring-blue-400 focus:ring-2"
          placeholder="VD: Summer Cup 2026"
          disabled={submitting}
          required
        />
      </div>

      <div>
        <label className="mb-1 block text-xs font-bold text-slate-600">Môn</label>
        <select
          value={sportType}
          onChange={(event) => setSportType(event.target.value as SportType)}
          className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none ring-blue-400 focus:ring-2"
          disabled={submitting}
        >
          <option value="pickleball">Pickleball</option>
          <option value="football">Football</option>
        </select>
      </div>

      <div>
        <label className="mb-1 block text-xs font-bold text-slate-600">Số đội vào KO mỗi bảng</label>
        <input
          value={knockoutTeamsPerGroup}
          onChange={(event) => setKnockoutTeamsPerGroup(event.target.value)}
          type="number"
          min={1}
          max={32}
          className="w-full rounded-lg border border-slate-300 px-3 py-2 text-sm outline-none ring-blue-400 focus:ring-2"
          disabled={submitting}
          required
        />
      </div>

      {error ? <p className="text-xs font-semibold text-red-600">{error}</p> : null}

      <button
        type="submit"
        disabled={submitting}
        className="rounded-lg bg-blue-600 px-4 py-2 text-sm font-bold text-white disabled:opacity-70"
      >
        {submitting ? "Đang tạo..." : "Tạo giải đấu"}
      </button>
    </form>
  );
}

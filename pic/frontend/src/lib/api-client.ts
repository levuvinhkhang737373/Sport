import type { ApiEnvelope, AuthUser, TournamentPayload, TournamentState } from "@/types/api";

const API_BASE = process.env.NEXT_PUBLIC_API_BASE ?? "";

type FetchOptions = RequestInit;

async function request<T>(path: string, options: FetchOptions = {}): Promise<ApiEnvelope<T>> {
  const hasBody = options.body !== undefined && options.body !== null;

  const response = await fetch(`${API_BASE}${path}`, {
    credentials: "include",
    ...options,
    headers: {
      Accept: "application/json",
      ...(hasBody ? { "Content-Type": "application/json" } : {}),
      ...(options.headers ?? {}),
    },
  });

  if (response.status === 401) {
    throw new Error("UNAUTHENTICATED");
  }

  const payload = (await response.json()) as ApiEnvelope<T>;

  if (!response.ok || payload.status === false) {
    throw new Error(payload.message || "Request failed");
  }

  return payload;
}

export async function getCsrfCookie(): Promise<void> {
  await fetch(`${API_BASE}/sanctum/csrf-cookie`, {
    method: "GET",
    credentials: "include",
  });
}

export async function login(username: string, password: string, remember: boolean): Promise<AuthUser> {
  await getCsrfCookie();

  const payload = await request<AuthUser>("/api/v1/auth/login", {
    method: "POST",
    body: JSON.stringify({ username, password, remember }),
  });

  return payload.result;
}

export async function register(name: string, username: string, password: string, passwordConfirmation: string): Promise<AuthUser> {
  await getCsrfCookie();

  const payload = await request<AuthUser>("/api/v1/auth/register", {
    method: "POST",
    body: JSON.stringify({
      name,
      username,
      password,
      password_confirmation: passwordConfirmation,
    }),
  });

  return payload.result;
}

export async function me(): Promise<AuthUser> {
  const payload = await request<AuthUser>("/api/v1/auth/me", { method: "GET" });

  return payload.result;
}

export async function logout(): Promise<void> {
  await getCsrfCookie();
  await request<null>("/api/v1/auth/logout", { method: "POST", body: JSON.stringify({}) });
}

export async function fetchTournamentState(): Promise<TournamentPayload> {
  const payload = await request<TournamentPayload>("/api/v1/tournaments/current", {
    method: "GET",
  });

  return payload.result;
}

export async function fetchTournamentStateById(tournamentId: number): Promise<TournamentPayload> {
  const payload = await request<TournamentPayload>(`/api/v1/tournaments/${tournamentId}/state`, {
    method: "GET",
  });

  return payload.result;
}

export async function scoreMatch(
  tournamentId: number,
  matchId: number,
  team: "a" | "b",
  operation: "increment" | "decrement",
  reason?: string,
): Promise<TournamentState> {
  await getCsrfCookie();

  const payload = await request<TournamentState>(`/api/v1/tournaments/${tournamentId}/matches/${matchId}/score`, {
    method: "POST",
    body: JSON.stringify({ team, operation, reason }),
  });

  return payload.result;
}

export async function resetMatch(tournamentId: number, matchId: number, reason: string): Promise<TournamentState> {
  await getCsrfCookie();

  const payload = await request<TournamentState>(`/api/v1/tournaments/${tournamentId}/matches/${matchId}/reset`, {
    method: "POST",
    body: JSON.stringify({ reason }),
  });

  return payload.result;
}

export async function undoMatch(tournamentId: number, matchId: number, reason?: string): Promise<TournamentState> {
  await getCsrfCookie();

  const payload = await request<TournamentState>(`/api/v1/tournaments/${tournamentId}/matches/${matchId}/undo`, {
    method: "POST",
    body: JSON.stringify({ reason }),
  });

  return payload.result;
}

export async function updateMatchStatus(
  tournamentId: number,
  matchId: number,
  status: "pending" | "playing" | "finished",
): Promise<TournamentState> {
  await getCsrfCookie();

  const payload = await request<TournamentState>(`/api/v1/tournaments/${tournamentId}/matches/${matchId}/status`, {
    method: "PATCH",
    body: JSON.stringify({ status }),
  });

  return payload.result;
}

export async function lockKnockout(tournamentId: number): Promise<TournamentState> {
  await getCsrfCookie();

  const payload = await request<TournamentState>(`/api/v1/tournaments/${tournamentId}/knockout/lock`, {
    method: "POST",
    body: JSON.stringify({}),
  });

  return payload.result;
}

export async function resetTournament(tournamentId: number): Promise<TournamentState> {
  await getCsrfCookie();

  const payload = await request<TournamentState>(`/api/v1/tournaments/${tournamentId}/reset`, {
    method: "POST",
    body: JSON.stringify({}),
  });

  return payload.result;
}

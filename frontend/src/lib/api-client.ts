import type {
  ApiEnvelope,
  AuthSession,
  AuthUser,
  CreateMatchPayload,
  CreatePlayerPayload,
  CreateTeamPayload,
  CreateTournamentGroupPayload,
  CreateTournamentPayload,
  ManagedMatch,
  PlayerItem,
  TeamItem,
  TournamentDetail,
  TournamentGroupItem,
  TournamentListItem,
  TournamentPayload,
  TournamentState,
  UpdateMatchPayload,
  UpdatePlayerPayload,
  UpdateTeamPayload,
  UpdateTournamentGroupPayload,
} from "@/types/api";

const API_BASE_RAW = process.env.NEXT_PUBLIC_API_BASE ?? "";

// Browser cannot resolve Docker service DNS (e.g. http://app:8000).
// Force same-origin API calls through Next rewrites when misconfigured.
const API_BASE = API_BASE_RAW.includes("app:8000") ? "" : API_BASE_RAW;

type FetchOptions = RequestInit;

const AUTH_SESSION_STORAGE_KEY = "pic.auth.session";

function isBrowser(): boolean {
  return typeof window !== "undefined";
}

function readStoredSession(): AuthSession | null {
  if (!isBrowser()) {
    return null;
  }

  const raw = window.localStorage.getItem(AUTH_SESSION_STORAGE_KEY);
  if (!raw) {
    return null;
  }

  try {
    const parsed = JSON.parse(raw) as AuthSession;

    if (!parsed?.access_token || !parsed?.user) {
      return null;
    }

    return parsed;
  } catch {
    return null;
  }
}

function persistSession(session: AuthSession): void {
  if (!isBrowser()) {
    return;
  }

  window.localStorage.setItem(AUTH_SESSION_STORAGE_KEY, JSON.stringify(session));
}

function getAccessToken(): string | null {
  return readStoredSession()?.access_token ?? null;
}

export function getStoredAuthUser(): AuthUser | null {
  return readStoredSession()?.user ?? null;
}

export function clearAuthSession(): void {
  if (!isBrowser()) {
    return;
  }

  window.localStorage.removeItem(AUTH_SESSION_STORAGE_KEY);
}

async function request<T>(path: string, options: FetchOptions = {}): Promise<ApiEnvelope<T>> {
  const hasBody = options.body !== undefined && options.body !== null;
  const token = getAccessToken();

  const requestOptions: FetchOptions = {
    ...options,
    headers: {
      Accept: "application/json",
      ...(hasBody ? { "Content-Type": "application/json" } : {}),
      ...(token ? { Authorization: `Bearer ${token}` } : {}),
      ...(options.headers ?? {}),
    },
  };

  let response: Response;

  try {
    response = await fetch(`${API_BASE}${path}`, requestOptions);
  } catch (error) {
    // Fallback for browser when env accidentally points to Docker-only host (e.g. app:8000)
    if (isBrowser() && API_BASE) {
      response = await fetch(path, requestOptions);
    } else {
      throw error;
    }
  }

  if (response.status === 401) {
    clearAuthSession();
    throw new Error("UNAUTHENTICATED");
  }

  let payload: ApiEnvelope<T>;

  try {
    payload = (await response.json()) as ApiEnvelope<T>;
  } catch {
    throw new Error("Request failed");
  }

  if (!response.ok || payload.status === false) {
    throw new Error(payload.message || "Request failed");
  }

  return payload;
}

export async function login(username: string, password: string, remember: boolean): Promise<AuthUser> {
  const payload = await request<AuthSession>("/api/v1/auth/login", {
    method: "POST",
    body: JSON.stringify({ username, password, remember }),
  });

  persistSession(payload.result);

  return payload.result.user;
}

export async function register(name: string, username: string, password: string, passwordConfirmation: string): Promise<AuthUser> {
  const payload = await request<AuthSession>("/api/v1/auth/register", {
    method: "POST",
    body: JSON.stringify({
      name,
      username,
      password,
      password_confirmation: passwordConfirmation,
    }),
  });

  persistSession(payload.result);

  return payload.result.user;
}

export async function me(): Promise<AuthUser> {
  const payload = await request<AuthUser>("/api/v1/auth/me", { method: "GET" });
  const session = readStoredSession();

  if (session) {
    persistSession({
      ...session,
      user: payload.result,
    });
  }

  return payload.result;
}

export async function logout(): Promise<void> {
  try {
    await request<null>("/api/v1/auth/logout", { method: "POST", body: JSON.stringify({}) });
  } finally {
    clearAuthSession();
  }
}

export async function fetchTournamentState(): Promise<TournamentPayload> {
  const payload = await request<TournamentPayload>("/api/v1/tournaments/current", {
    method: "GET",
  });

  return payload.result;
}

export async function fetchTournamentStateById(tournamentId: number): Promise<TournamentPayload> {
  const payload = await request<TournamentPayload>(`/api/v1/tournaments/${tournamentId}/state?_ts=${Date.now()}`, {
    method: "GET",
    cache: "no-store",
  });

  return payload.result;
}

export async function listTournaments(): Promise<TournamentListItem[]> {
  const payload = await request<TournamentListItem[]>("/api/v1/tournaments", {
    method: "GET",
  });

  return payload.result;
}

export async function createTournament(data: CreateTournamentPayload): Promise<TournamentDetail> {
  const payload = await request<TournamentDetail>("/api/v1/tournaments", {
    method: "POST",
    body: JSON.stringify(data),
  });

  return payload.result;
}

export async function getTournament(tournamentId: number): Promise<TournamentDetail> {
  const payload = await request<TournamentDetail>(`/api/v1/tournaments/${tournamentId}`, {
    method: "GET",
  });

  return payload.result;
}

export async function listGroups(tournamentId: number): Promise<TournamentGroupItem[]> {
  const payload = await request<TournamentGroupItem[]>(`/api/v1/tournaments/${tournamentId}/groups`, {
    method: "GET",
  });

  return payload.result;
}

export async function createGroup(tournamentId: number, data: CreateTournamentGroupPayload): Promise<TournamentGroupItem> {
  const payload = await request<TournamentGroupItem>(`/api/v1/tournaments/${tournamentId}/groups`, {
    method: "POST",
    body: JSON.stringify(data),
  });

  return payload.result;
}

export async function updateGroup(
  tournamentId: number,
  groupId: number,
  data: UpdateTournamentGroupPayload,
): Promise<TournamentGroupItem> {
  const payload = await request<TournamentGroupItem>(`/api/v1/tournaments/${tournamentId}/groups/${groupId}`, {
    method: "PATCH",
    body: JSON.stringify(data),
  });

  return payload.result;
}

export async function deleteGroup(tournamentId: number, groupId: number): Promise<void> {
  await request<null>(`/api/v1/tournaments/${tournamentId}/groups/${groupId}`, {
    method: "DELETE",
  });
}

export async function listTeams(tournamentId: number): Promise<TeamItem[]> {
  const payload = await request<TeamItem[]>(`/api/v1/tournaments/${tournamentId}/teams`, {
    method: "GET",
  });

  return payload.result;
}

export async function createTeam(tournamentId: number, data: CreateTeamPayload): Promise<TeamItem> {
  const payload = await request<TeamItem>(`/api/v1/tournaments/${tournamentId}/teams`, {
    method: "POST",
    body: JSON.stringify(data),
  });

  return payload.result;
}

export async function updateTeam(tournamentId: number, teamId: number, data: UpdateTeamPayload): Promise<TeamItem> {
  const payload = await request<TeamItem>(`/api/v1/tournaments/${tournamentId}/teams/${teamId}`, {
    method: "PATCH",
    body: JSON.stringify(data),
  });

  return payload.result;
}

export async function deleteTeam(tournamentId: number, teamId: number): Promise<void> {
  await request<null>(`/api/v1/tournaments/${tournamentId}/teams/${teamId}`, {
    method: "DELETE",
  });
}

export async function listPlayers(tournamentId: number, teamId: number): Promise<PlayerItem[]> {
  const payload = await request<PlayerItem[]>(`/api/v1/tournaments/${tournamentId}/teams/${teamId}/players`, {
    method: "GET",
  });

  return payload.result;
}

export async function createPlayer(tournamentId: number, teamId: number, data: CreatePlayerPayload): Promise<PlayerItem> {
  const payload = await request<PlayerItem>(`/api/v1/tournaments/${tournamentId}/teams/${teamId}/players`, {
    method: "POST",
    body: JSON.stringify(data),
  });

  return payload.result;
}

export async function getPlayer(tournamentId: number, teamId: number, playerId: number): Promise<PlayerItem> {
  const payload = await request<PlayerItem>(`/api/v1/tournaments/${tournamentId}/teams/${teamId}/players/${playerId}`, {
    method: "GET",
  });

  return payload.result;
}

export async function updatePlayer(
  tournamentId: number,
  teamId: number,
  playerId: number,
  data: UpdatePlayerPayload,
): Promise<PlayerItem> {
  const payload = await request<PlayerItem>(`/api/v1/tournaments/${tournamentId}/teams/${teamId}/players/${playerId}`, {
    method: "PATCH",
    body: JSON.stringify(data),
  });

  return payload.result;
}

export async function deletePlayer(tournamentId: number, teamId: number, playerId: number): Promise<void> {
  await request<null>(`/api/v1/tournaments/${tournamentId}/teams/${teamId}/players/${playerId}`, {
    method: "DELETE",
  });
}

export async function listMatches(tournamentId: number): Promise<ManagedMatch[]> {
  const payload = await request<ManagedMatch[]>(`/api/v1/tournaments/${tournamentId}/matches`, {
    method: "GET",
  });

  return payload.result;
}

export async function createManagedMatch(tournamentId: number, data: CreateMatchPayload): Promise<ManagedMatch> {
  const payload = await request<ManagedMatch>(`/api/v1/tournaments/${tournamentId}/matches`, {
    method: "POST",
    body: JSON.stringify(data),
  });

  return payload.result;
}

export async function updateManagedMatch(tournamentId: number, matchId: number, data: UpdateMatchPayload): Promise<ManagedMatch> {
  const payload = await request<ManagedMatch>(`/api/v1/tournaments/${tournamentId}/matches/${matchId}`, {
    method: "PATCH",
    body: JSON.stringify(data),
  });

  return payload.result;
}

export async function deleteManagedMatch(tournamentId: number, matchId: number): Promise<void> {
  await request<null>(`/api/v1/tournaments/${tournamentId}/matches/${matchId}`, {
    method: "DELETE",
  });
}

export async function scoreMatch(
  tournamentId: number,
  matchId: number,
  team: "a" | "b" = "a",
  operation?: "increment" | "decrement",
  reason?: string,
  scoreA?: number,
  scoreB?: number,
): Promise<TournamentState> {
  const payload = await request<TournamentState>(`/api/v1/tournaments/${tournamentId}/matches/${matchId}/score`, {
    method: "POST",
    body: JSON.stringify({
      ...(operation ? { team, operation } : {}),
      ...(scoreA !== undefined && scoreB !== undefined ? { score_a: scoreA, score_b: scoreB } : {}),
      ...(reason ? { reason } : {}),
    }),
  });

  return payload.result;
}

export async function resetMatch(tournamentId: number, matchId: number, reason: string): Promise<TournamentState> {
  const payload = await request<TournamentState>(`/api/v1/tournaments/${tournamentId}/matches/${matchId}/reset`, {
    method: "POST",
    body: JSON.stringify({ reason }),
  });

  return payload.result;
}

export async function undoMatch(tournamentId: number, matchId: number, reason?: string): Promise<TournamentState> {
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
  const payload = await request<TournamentState>(`/api/v1/tournaments/${tournamentId}/matches/${matchId}/status`, {
    method: "PATCH",
    body: JSON.stringify({ status }),
  });

  return payload.result;
}

export async function lockKnockout(tournamentId: number): Promise<TournamentState> {
  const payload = await request<TournamentState>(`/api/v1/tournaments/${tournamentId}/knockout/lock`, {
    method: "POST",
    body: JSON.stringify({}),
  });

  return payload.result;
}

export async function resetTournament(tournamentId: number): Promise<TournamentState> {
  const payload = await request<TournamentState>(`/api/v1/tournaments/${tournamentId}/reset`, {
    method: "POST",
    body: JSON.stringify({}),
  });

  return payload.result;
}

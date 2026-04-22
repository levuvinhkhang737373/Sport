export type ApiEnvelope<T> = {
  status: boolean;
  message: string;
  errorCode: number;
  result: T;
};

export type AuthUser = {
  id: number;
  name: string;
  username: string;
  role: string;
};

export type MatchTimelineEvent = {
  event_id: number;
  event_type: string;
  match_period: string | null;
  base_minute: number | null;
  stoppage_minute: number | null;
  team_id: number | null;
  player_id: number | null;
  decision_status: string | null;
  metadata: Record<string, unknown> | null;
};

export type MatchState = {
  id?: string;
  match_id: number;
  match_no?: number;
  phase?: "group" | "knockout";
  p1?: { id: string; n: string; r: number } | null;
  p2?: { id: string; n: string; r: number } | null;
  s1: number | string;
  s2: number | string;
  status?: "pending" | "playing" | "finished" | string;
  result_type?: string | null;
  winner_team_id?: number | null;
  et_s1?: number | null;
  et_s2?: number | null;
  pen_s1?: number | null;
  pen_s2?: number | null;
  version?: number;
  timeline?: MatchTimelineEvent[];
  t1?: string;
  t2?: string;
  score_details?: {
    sets: Array<{ a: number; b: number }>;
    current_set: { a: number; b: number };
  } | null;
};

export type TournamentStanding = {
  id: string;
  db_id: number;
  n: string;
  r: number;
  fullName: string;
  wins: number;
  draws: number;
  losses: number;
  points: number;
  pPlus: number;
  pMinus: number;
  diff: number;
  played: number;
  ratio: number;
  gf: number;
  ga: number;
  gd: number;
  rank: number;
  sport: string;
};

export type TournamentState = {
  tournament: {
    id: number;
    name: string;
    slug: string;
    sport_type?: string;
    status?: string;
  };
  groups: Record<string, Array<{ id: string; db_id: number; n: string; r: number }>>;
  schedule: Record<string, Array<MatchState>>;
  scores: Record<string, { match_id: number; s1: number | string; s2: number | string; status?: string; version?: number }>;
  standings: Record<string, TournamentStanding[]>;
  ko: {
    locked: boolean;
    qf: Record<string, MatchState | null>;
    sf: Record<string, MatchState | null>;
    f: Record<string, MatchState | null>;
  };
};

export type TournamentPayload = {
  state: TournamentState;
  user: AuthUser;
  can_manage_tournament: boolean;
};

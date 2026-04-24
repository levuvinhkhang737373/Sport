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

export type AuthSession = {
  access_token: string;
  token_type: string;
  expires_at: string | null;
  user: AuthUser;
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
    manual_score?: { a: number; b: number };
    mode?: string;
  } | null;
  stage?: string | null;
  match_key?: string | null;
  slot_no?: number | null;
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
    knockout_teams_per_group?: number;
  };
  groups: Record<string, Array<{ id: string; db_id: number; n: string; r: number }>>;
  schedule: Record<string, Array<MatchState>>;
  scores: Record<string, { match_id: number; s1: number | string; s2: number | string; status?: string; version?: number }>;
  standings: Record<string, TournamentStanding[]>;
  ko: {
    locked: boolean;
    teams_per_group?: number;
    bracket_size?: number;
    rounds?: Array<{
      stage: string;
      label: string;
      size: number;
      matches: MatchState[];
    }>;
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

export type TournamentStatus = "draft" | "ongoing" | "completed";
export type SportType = "pickleball" | "football";

export type TournamentListItem = {
  id: number;
  name: string;
  slug: string;
  sport_type: SportType;
  status: TournamentStatus;
  knockout_locked_at: string | null;
  knockout_teams_per_group: number;
  teams_count?: number;
  matches_count?: number;
  players_count?: number;
  created_at: string;
  updated_at: string;
};

export type TournamentDetail = {
  id: number;
  name: string;
  slug: string;
  sport_type: SportType;
  status: TournamentStatus;
  knockout_locked_at: string | null;
  knockout_teams_per_group: number;
  created_at: string;
  updated_at: string;
};

export type TournamentGroupItem = {
  id: number;
  tournament_id: number;
  code: string;
  name: string;
  teams_count: number;
  matches_count: number;
  teams?: TeamItem[];
  created_at: string;
  updated_at: string;
};

export type TeamItem = {
  id: number;
  tournament_id: number;
  group_name: string;
  code: string;
  name: string;
  rating: number;
  players_count?: number;
  created_at: string;
  updated_at: string;
};

export type PlayerItem = {
  id: number;
  tournament_id: number;
  team_id: number;
  name: string;
  shirt_number: string | null;
  position: string | null;
  team?: {
    id: number | null;
    code: string | null;
    name: string | null;
    group_name: string | null;
  };
  created_at: string;
  updated_at: string;
};

export type ManagedMatch = {
  id: number;
  tournament_id: number;
  phase: "group" | "knockout";
  group_name: string | null;
  match_no: number | null;
  stage: string | null;
  match_key: string | null;
  slot_no: number | null;
  team_a_id: number | null;
  team_b_id: number | null;
  status: "pending" | "playing" | "finished";
  score_a: number;
  score_b: number;
  score_details: {
    sets: Array<{ a: number; b: number }>;
    current_set: { a: number; b: number };
  } | null;
  winner_team_id: number | null;
  lock_version: number;
  team_a?: {
    id: number | null;
    code: string | null;
    name: string | null;
    group_name: string | null;
  };
  team_b?: {
    id: number | null;
    code: string | null;
    name: string | null;
    group_name: string | null;
  };
  winner_team?: {
    id: number | null;
    code: string | null;
    name: string | null;
    group_name: string | null;
  };
  created_at: string;
  updated_at: string;
};

export type CreateTournamentPayload = {
  name: string;
  slug?: string;
  sport_type: SportType;
  status?: TournamentStatus;
  knockout_teams_per_group?: number;
};

export type CreateTournamentGroupPayload = {
  code: string;
  name: string;
};

export type UpdateTournamentGroupPayload = Partial<CreateTournamentGroupPayload>;

export type CreateTeamPayload = {
  group_name: string;
  code: string;
  name: string;
  rating: number;
};

export type UpdateTeamPayload = Partial<CreateTeamPayload>;

export type CreatePlayerPayload = {
  name: string;
  shirt_number?: string;
  position?: string;
};

export type UpdatePlayerPayload = {
  name?: string;
  shirt_number?: string | null;
  position?: string | null;
};

export type CreateMatchPayload = {
  phase: "group" | "knockout";
  group_name?: string;
  match_no?: number;
  stage?: string;
  match_key?: string;
  slot_no?: number;
  team_a_id?: number;
  team_b_id?: number;
  status?: "pending" | "playing" | "finished";
};

export type UpdateMatchPayload = Partial<CreateMatchPayload>;

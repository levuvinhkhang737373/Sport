# MISSION PROMPT: ADVANCED SPORTS TOURNAMENT & LIVE SCORING PLATFORM

## 1. PROJECT OVERVIEW
Act as an Expert Full-Stack Software Architect and Lead Developer. Your task is to design and implement a highly scalable, real-time Web Application for managing sports tournaments and live scoring. The system must support deep, sport-specific logic for Football (Soccer) and Pickleball, built on an extendable architecture (e.g., Polymorphic relations, Strategy/State patterns).

## 3. CORE ARCHITECTURE & EVENT SOURCING
Do not simply use a `score_team_a` integer column. You MUST implement an **Event Sourcing** approach for matches.
- Create an `event_logs` or `match_events` table (recording who, what, when, and specific metadata).
- The current score must be a derived state from these events, allowing referees to "Undo" actions safely without corrupting data.

## 4. SPORT-SPECIFIC LOGIC & EDGE CASES (CRITICAL)

### A. FOOTBALL (SOCCER)
Design the database and business logic to handle the following:
1. **Complex Time Tracking:** Do not use a simple integer for minutes. Use a composite structure: `base_minute` (e.g., 45, 90, 120) and `stoppage_minute` (e.g., +2, +5). Track the `match_period` using an ENUM (`first_half`, `second_half`, `extra_time_1`, `extra_time_2`, `penalty_shootout`).
2. **VAR Interventions:** A goal event must have a `status` (e.g., `confirmed`, `under_review`, `disallowed`). If disallowed, the score must automatically recalculate.
3. **Penalty Shootouts:** Needs a distinct logic flow separate from regular goals. Track the sequence of takers, successful/missed kicks, and sudden death logic.
4. **Cards & Limits:** Track Yellow/Red cards. Two Yellows in one match for the same player must automatically trigger a Red card event.

### B. PICKLEBALL
Pickleball scoring is notoriously complex. Design the system to handle:
1. **Dynamic Formats:** Support 1-game to 11/15/21, Best of 3, or Best of 5.
2. **The "Win by 2" Rule:** A team reaching the target score (e.g., 11) does not win unless they lead by at least 2 points (e.g., 12-10). The state must remain "In Progress" until this condition is met.
3. **Server Tracking (Crucial):** In Doubles Pickleball, track `Server 1` and `Server 2`. The score announcement (e.g., "0-0-2") relies on knowing who is serving.
4. **Scoring Systems:** Support both "Side-out Scoring" (points only won on serve) and "Rally Scoring" (points won regardless of serve).
5. **Timeouts:** Track standard and medical timeouts per team per game.

### C. TOURNAMENT ENGINE & GENERAL EDGE CASES
1. **Tie-Breakers in League/Group Stages:** Multi-tier tie-breakers (Head-to-head -> Goal/Point Difference -> Total Goals/Points).
2. **Walkovers/Forfeits:** Admin can mark a walkover. System allocates standard winning score (e.g., 3-0 for football) automatically.
3. **Concurrency/Race Conditions:** Prevent data overwriting if multiple referees update the score simultaneously. Use DB Transactions and Optimistic Locking.
4. **Match Status Lifecycle:** `Scheduled`, `Warmup`, `In Progress`, `Paused` (weather/injury), `Completed`, `Abandoned`.
## 5. EXECUTION STEPS
Do not generate the entire application at once. Execute strictly step-by-step, pausing for my approval after each step:
- **STEP 1: Database Schema & Architecture.** Output the schema (ERD or migration files) focusing on Polymorphic relationships, the `match_events` structure, and sport-specific metadata JSON columns.
- **STEP 2: Backend Logic.** Implement the `ScoringStrategy` pattern in Laravel, specifically the logic for validating a Pickleball "Win by 2" and Football "VAR Goal Reversal".
- **STEP 3: API & WebSockets.** Define the REST endpoints and WebSocket payload structure for live real-time updates.
- **STEP 4: Frontend Implementation.** Provide the Next.js components for the Referee Dashboard (to input events) and the Public Live Scoreboard.


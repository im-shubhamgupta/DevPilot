# 4. Implementation Plan

We build in phases. **Finish and verify one phase before starting the next.** Each phase ends with working, tested code — never a half-built screen.

Status legend: ⬜ Not started · 🟨 In progress · ✅ Done

| Phase | Name | Delivers features | Status |
|---|---|---|---|
| 1 | Foundation | F1, F2 (basic) | 🟨 (code done; tests need the database) |
| 2 | Request Builder & Response Viewer | F3, F4 | ⬜ |
| 3 | Collections & History | F2, F5, F6 | ⬜ |
| 4 | Environments | F7 | ⬜ |
| 5 | Assertions | F8 | ⬜ |
| 6 | Team use & stabilization | — | ⬜ |
| 7 | Database & code tools | Backlog | Later |
| 8 | AI + RAG | Backlog | Later |
| L1 | Logbook Phase 1: vault, editor, links, backlinks, tags, search | L1 | 🟨 (code done; feature tests + browser check need the database) |
| L2 | Logbook Phase 2: Kanban, sprints, Mermaid, daily notes, graph, attachments | L1 | ⬜ |
| L3 | Logbook Phase 3: team use, live editing, Claude MCP | L1 | ⬜ |

> **Order change (2026-12-19):** the project owner asked to build the Logbook first. Logbook Phase 1 needs the Foundation (login, projects, layout), so Phase 1 and L1 were built together. Phases 2–6 of the API Workbench follow afterwards.

---

## Phase 1 — Foundation

**Goal:** A user can log in, open the dashboard, and the frontend talks securely to the backend.

| # | Task | Output |
|---|---|---|
| 1.1 | Create repository skeleton: `backend/`, `frontend/`, `docker/`, `docs/`, root README, `.env.example`, `.gitignore`, `.editorconfig` | Project structure |
| 1.2 | Create Laravel 13 app in `backend/`, configure MariaDB connection via `.env` | Backend boots |
| 1.3 | Install Sanctum (SPA cookie mode), database sessions | Auth foundation |
| 1.4 | `/api/v1/health` (public) and auth endpoints: login, logout, me (rate-limited) | Working auth API |
| 1.5 | `devpilot:create-user` console command (interactive password, `--admin` flag) | Users can be created safely |
| 1.6 | Projects: migration, model, policy, basic list/create endpoints | Project selection possible |
| 1.7 | Create Next.js 16 + TypeScript + Tailwind 4 app in `frontend/` | Frontend boots |
| 1.8 | `lib/api-client.ts` (cookies, CSRF, error shape) + `/api` rewrites to Laravel | One way to call the backend |
| 1.9 | Login page, route protection, logout | Auth works in the UI |
| 1.10 | App layout: sidebar (Dashboard, API Workbench, Collections, Environments, History, Settings), top bar with project selector and user menu | Dashboard shell |
| 1.11 | Docker Compose: `mariadb`, `backend`, `frontend` with volumes and health checks | One-command start |
| 1.12 | Tests: auth feature tests, health test, project policy tests; lint/format setup for both apps | Verified foundation |
| 1.13 | README quick start + update docs | Anyone can run it |

**Done when:** `docker compose up` starts everything, an admin-created user logs in, sees the dashboard with their name and "Backend: OK", and all tests and linters pass.

---

## Phase 2 — Request Builder & Response Viewer

**Goal:** A developer can send and inspect real requests against an approved test API.

| # | Task |
|---|---|
| 2.1 | `Contracts\RequestRunner` + `HttpRequestRunner` with timeouts and response size limit |
| 2.2 | `UrlGuard`: scheme check, DNS resolution, private/loopback/metadata IP blocking, per-project allowlist, redirect re-check |
| 2.3 | `project_allowed_hosts` table + admin settings screen |
| 2.4 | `ExecuteRequest` action + `POST /api/v1/projects/{project}/execute` |
| 2.5 | Request builder UI: method, URL, params, headers (toggleable), auth, JSON body |
| 2.6 | Response viewer UI: status, duration, size, headers, pretty/raw body, error messages |
| 2.7 | Tests: UrlGuard (blocked ranges, allowlist, redirects), runner (timeouts, size limit), execute endpoint |

**Done when:** A developer sends GET and POST requests to an allowed test API and sees the full response; blocked targets and timeouts show clear messages; security tests pass.

---

## Phase 3 — Collections & History

| # | Task |
|---|---|
| 3.1 | Collections CRUD (API + UI) |
| 3.2 | Saved requests: save, edit, duplicate, delete, reopen, run |
| 3.3 | `Redactor` + history recording on every execution |
| 3.4 | History list UI + reopen into builder |
| 3.5 | Tests for CRUD, policies and redaction |

**Done when:** A saved request can be reopened and executed again, and history never shows secrets.

---

## Phase 4 — Environments

| # | Task |
|---|---|
| 4.1 | Environments + variables CRUD, secret flag, encrypted values |
| 4.2 | `VariableResolver` for URL, params, headers, auth, body |
| 4.3 | Environment switcher in top bar with colour badge |
| 4.4 | Tests for substitution, missing variables and encryption |

**Done when:** The same saved request runs against two environments just by switching.

---

## Phase 5 — Assertions

| # | Task |
|---|---|
| 5.1 | Assertion types: status equals, JSON path equals/exists, response time below |
| 5.2 | Assertion editor on saved requests; results panel in response viewer |
| 5.3 | Tests for each assertion type |

**Done when:** A saved request runs its assertions and shows a clear pass/fail result.

---

## Phase 6 — Team Use & Stabilization

| # | Task |
|---|---|
| 6.1 | A teammate runs the full workflow; collect feedback |
| 6.2 | Fix usability issues |
| 6.3 | Production compose + Nginx + TLS setup; deployment guide |
| 6.4 | Backup script and restore test |
| 6.5 | Short demo and final README |

**Done when:** A teammate completes a basic API-testing workflow without step-by-step help, and the [Version 1 Definition of Done](01-requirements.md#18-definition-of-done--version-1) is fully checked.

---

## Working rules

1. One phase at a time. New ideas go to the [Future Backlog](02-features.md#future-backlog).
2. Each work session ends with working code, a test, or a written blocker.
3. Update the status in this file and in [Features](02-features.md) when a phase is done.
4. Show the tool to a teammate as soon as Phase 2 works.

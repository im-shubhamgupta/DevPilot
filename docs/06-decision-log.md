# 6. Decision Log

Short records of important decisions. Add a new entry whenever the stack or a core rule changes. Never delete old entries; mark them *Superseded* instead.

**Format:** Date · Decision · Reason · Status

---

### D-001 · 2026-12-06 · Use MariaDB instead of MySQL
- **Reason:** Team preference. MariaDB is MySQL-compatible, open source, and fully supported by Laravel (`mariadb` driver).
- **Version:** MariaDB 11.4 LTS (long-term support).
- **Status:** Accepted. Replaces "MySQL" in the original roadmap.

### D-002 · 2026-12-06 · Use Laravel 13 instead of Laravel 12
- **Reason:** Laravel 13 is the current major release. Laravel 12 receives security fixes only until about February 2027, which is too short for a long-term internal tool. Structure and concepts are the same as Laravel 12.
- **Status:** Accepted (confirmed 2026-12-19).

### D-003 · 2026-12-06 · Single domain with reverse proxy (no CORS)
- **Reason:** Browser calls `/api` on the same origin as the frontend. Session cookies and CSRF work without CORS setup, and deployment is simpler. Development uses Next.js rewrites; production uses Nginx.
- **Status:** Accepted.

### D-004 · 2026-12-06 · Sanctum SPA cookie authentication
- **Reason:** No tokens stored in browser storage; HTTP-only cookies with CSRF protection. Recommended by Laravel for first-party SPAs.
- **Status:** Accepted.

### D-005 · 2026-12-06 · No public registration
- **Reason:** Internal tool. Admins create accounts with `php artisan devpilot:create-user`.
- **Status:** Accepted.

### D-006 · 2026-12-06 · No extra frontend libraries in Version 1
- **Reason:** Keep dependencies minimal. Use built-in `fetch` (wrapped in `api-client.ts`), React state and Tailwind. Libraries such as a data-fetching or form library may be proposed later with a new entry.
- **Status:** Accepted.

### D-007 · 2026-12-06 · Laravel HTTP Client for request execution (no Python in V1)
- **Reason:** As agreed in the roadmap. Hidden behind `Contracts\RequestRunner` so a separate worker can replace it later without changing callers.
- **Status:** Accepted.

### D-008 · 2026-12-19 · DevPilot becomes the master platform for all internal tools
- **Reason:** Instead of separate apps, every tool (API Workbench, Logbook, PDF/image/text tools, …) is a **module** of DevPilot. Modules share one login, one project list, one file storage and (later) one Claude connection.
- **How:** Each module is a `features/<module>` folder in the frontend and its own Actions/Controllers/Models in the backend (architecture §3.12). No module imports another module's internals.
- **Status:** Accepted.

### D-009 · 2026-12-19 · Notes module is called "Logbook"
- **Reason:** A neutral name that fits the DevPilot theme (a pilot's logbook) and avoids the third-party name "Obsidian".
- **Status:** Accepted.

### D-010 · 2026-12-19 · Logbook notes are plain Markdown files; MariaDB is only an index
- **Reason:** Notes stay readable and portable without DevPilot (an existing Obsidian vault can be copied in). MariaDB stores a rebuildable index (titles, links, tags, FULLTEXT search), so search and backlinks stay fast for large vaults.
- **How:** Files live on the `logbook` filesystem disk (`LOGBOOK_ROOT`), one folder per project. `php artisan logbook:reindex` re-syncs the index after files are edited outside DevPilot.
- **Status:** Accepted.

### D-011 · 2026-12-19 · Approved frontend libraries for the Logbook
- **Libraries:** CodeMirror 6 (`@codemirror/state`, `view`, `commands`, `language`, `lang-markdown`, `search`) for the editor; `markdown-it` for Markdown rendering; `DOMPurify` for HTML sanitising.
- **Reason:** A fast, accessible editor for large notes and safe Markdown rendering cannot reasonably be hand-written. Approved by the project owner on 2026-12-19.
- **Status:** Accepted. Partly supersedes D-006 (D-006 still applies to everything else).
- **Approved for later modules (not installed yet):** `mermaid` (diagrams), `@dnd-kit` (Kanban drag and drop), `pdf.js` / `pdf-lib` (PDF tools). Each is installed only when its module is built.

### D-012 · 2026-12-19 · Claude instead of OpenAI for AI features
- **Reason:** Project owner preference. DevPilot will expose project data to Claude through an MCP server (Laravel stays the authorization boundary).
- **Status:** Proposed — applies when the AI phase starts; replaces "OpenAI API" in the original roadmap.

### D-013 · 2026-12-19 · Local MariaDB host port 3316
- **Reason:** Ports 3306, 3307, 3308 and 3310 are already used by other databases on the development machine. Configurable through `MARIADB_PORT` in the root `.env`.
- **Status:** Accepted. Updates the port in the Development Guide.

### D-014 · 2026-12-19 · Voice typing uses the browser's Web Speech API (for now)
- **Compared:** browser Web Speech API vs self-hosted Whisper (OpenAI's open-source model, run on our server).
- **Chosen:** Web Speech API. No new library and no new server (D-006, D-007). Text appears live while speaking. Free. Supports Hindi (`hi-IN`) and Indian English (`en-IN`).
- **Trade-offs accepted:** works in Chrome and Edge only (not Firefox); needs HTTPS or localhost; Chrome/Edge send the audio to Google/Microsoft for recognition, so do not dictate passwords or secrets.
- **Later:** if audio must stay on our server, or Firefox support or better Hinglish accuracy is needed, replace `features/voice/useVoiceTyping.ts` with a Whisper-backed version. Callers do not change.
- **Status:** Accepted.

### D-015 · 2026-12-19 · Login log with session duration
- **What:** table `login_logs` — one row per login attempt (success or failed) with user, email, IP, browser, login time, last activity and logout time. Duration = logout time (or last activity if the session expired) minus login time.
- **How:** written by `Services\Auth\LoginLogger`; last activity is updated by the `TrackLoginActivity` middleware at most once a minute. Admins read it from `GET /api/v1/admin/login-logs`.
- **Privacy:** passwords are never stored. Rows are kept when a user is deleted (`user_id` becomes null). A retention period is not decided yet.
- **Status:** Accepted.

### D-016 · 2026-12-20 · Shared MariaDB server is allowed instead of the bundled container
- **Reason:** Developer PCs often already run one MariaDB server with a separate database per project. Running a second server only for DevPilot wastes resources.
- **How:** The bundled `mariadb` service starts only with `COMPOSE_PROFILES=bundled-db`. Without it, the backend container uses `DB_HOST` / `DB_PORT` / `DB_USERNAME` from the root `.env` (for example `host.docker.internal:3307`). DevPilot still gets its own `devpilot` and `devpilot_test` databases and its own `devpilot` user with access to only those two, never `root`.
- **Status:** Accepted. Extends D-013 (port 3316 applies only to the bundled server).

### D-017 · 2026-12-25 · Git Review is an isolated module that can move out later
- **What:** Git Review lives in `backend/modules/GitReview/` (namespace `Modules\GitReview`) and `frontend/src/modules/git-review/`, with its own routes (`/api/git-review/v1`), tables (`gr_*`), config (`GIT_REVIEW_*`) and tests. It does not import DevPilot code, and DevPilot does not import it.
- **Reason:** The project owner may deploy it as a separate project later.
- **Also decided:** repositories are read from this PC through a read-only mount; the diff view is hand-written (no library). Plan: [Git Review plan](modules/git-review/plan.md).
- **Status:** Accepted.

### D-018 · 2026-12-26 · Logbook drag and drop uses the browser's built-in drag and drop
- **Reason:** moving notes between folders needs only drag, highlight and drop. The browser API does this with no new package, so nothing has to be installed. Keyboard users move notes with Rename (a new path such as `folder/Note`).
- **Status:** Accepted. `@dnd-kit` stays approved (D-011) for the Kanban board, where cards are reordered within a list and the browser API is not enough.


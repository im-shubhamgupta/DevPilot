# 2. Features

Each feature lists **what the user can do** and the **acceptance criteria** (how we check it works). The phase number links to the [Implementation Plan](04-implementation-plan.md).

Status legend: ⬜ Not started · 🟨 In progress · ✅ Done

---

## F1. Authentication & Dashboard — Phase 1 ⬜

**What the user can do**
- Log in with email and password; log out.
- See a dashboard with navigation: Dashboard, API Workbench, Collections, Environments, History, Settings.

**Rules**
- No public registration. Admin creates users with a console command.
- Session-based login (secure HTTP-only cookie + CSRF), rate-limited.

**Acceptance criteria**
- [ ] Valid credentials → dashboard. Invalid credentials → clear error, no hint about which field was wrong.
- [ ] Unauthenticated user opening any app page is sent to the login page.
- [ ] Dashboard shows the logged-in user's name and backend health status.
- [ ] Logout ends the session; protected pages are no longer accessible.

---

## F2. Projects (Workspaces) — Phase 1 (basic) / Phase 3 ⬜

**What the user can do**
- Create, rename and select a project. Collections, environments and history belong to a project.
- (Admin) Manage the project's **allowed hosts** list for internal development APIs.

**Acceptance criteria**
- [ ] The selected project is remembered and visible in the top bar.
- [ ] Data from one project never appears in another.

---

## F3. Request Builder — Phase 2 ⬜

**What the user can do**
- Choose method: GET, POST, PUT, PATCH, DELETE.
- Enter a URL.
- Edit query params and headers as key/value rows, each with an enable/disable toggle.
- Choose auth: None, Bearer token, Basic auth, API key (in header or query).
- Choose body: None, JSON (form-data and URL-encoded if simple to add).
- Click **Send**.

**Acceptance criteria**
- [ ] Editing params updates the URL and editing the URL updates params.
- [ ] Disabled rows are not sent.
- [ ] Invalid JSON body is flagged before sending.
- [ ] The request is executed by the backend, not the browser.
- [ ] A blocked target (not allowed by security rules) returns a clear explanation.

---

## F4. Response Viewer — Phase 2 ⬜

**What the user can do**
- See status code + status text, duration (ms), response size, response headers.
- View body as pretty JSON or raw text.

**Acceptance criteria**
- [ ] JSON responses are pretty-printed; non-JSON shows as raw text.
- [ ] Timeout, DNS failure, connection refused and blocked target each show a distinct, readable message.
- [ ] Responses over the size limit are cut off with a visible "truncated" notice.

---

## F5. Collections & Saved Requests — Phase 3 ⬜

**What the user can do**
- Create, rename and delete collections inside a project.
- Save the current request with a name and description into a collection.
- Open, edit, duplicate, delete and re-run saved requests.

**Acceptance criteria**
- [ ] A saved request reopens exactly as it was saved.
- [ ] Deleting a collection asks for confirmation.
- [ ] Secrets typed directly into a saved request are stored encrypted.

---

## F6. Request History — Phase 3 ⬜

**What the user can do**
- See recent executions: method, URL, status, duration, time, environment.
- Reopen a history entry into the request builder.

**Acceptance criteria**
- [ ] Authorization headers, cookies, tokens, passwords and secret variables are shown as `••••••` in history.
- [ ] History stores request metadata and result summary only — not the full response body.
- [ ] A user sees only history of projects they can access.

---

## F7. Environments & Variables — Phase 4 ⬜

**What the user can do**
- Create environments per project (for example Local, Development, Staging).
- Add variables like `base_url`, `api_token`, `tenant_id`; mark a variable as **secret**.
- Use `{{variable}}` in URL, params, headers, auth and body.
- Switch the active environment from the top bar.

**Acceptance criteria**
- [ ] The same saved request runs against two environments by only switching the environment.
- [ ] Secret values are encrypted at rest and masked in the UI.
- [ ] An undefined variable is reported clearly before sending.
- [ ] The active environment is always visible (name + colour badge).

---

## F8. Basic Assertions — Phase 5 ⬜

**What the user can do**
- Add assertions to a saved request:
  - Status code equals X.
  - JSON field (path like `data.items.0.id`) equals / exists.
  - Response time below N ms.
- See a pass/fail result for each assertion after sending.

**Acceptance criteria**
- [ ] Assertions are saved with the request and run automatically on send.
- [ ] Each assertion shows pass/fail with expected vs actual value.

---

## L1. Logbook (notes) — Logbook Phase 1 🟨

A module for personal and team notes, inspired by Obsidian. Notes are plain Markdown (`.md`) files.

**What the user can do**
- Browse the project's vault as a folder tree; create, rename, move and delete notes and folders.
- Write in a Markdown editor with autosave; switch between Edit, Split and Preview.
- Link notes with `[[Note name]]`, `[[folder/Note]]`, `[[Note|label]]` and `[[Note#Heading]]`; click a link to open it, or create the note if it does not exist.
- See **backlinks**: every note that links to the open note.
- Tag notes with `#tag` (also `#nested/tag` and `tags:` in YAML frontmatter); browse all tags with counts.
- Search all notes (titles and content) and filter by tag.
- Jump to any note with **Ctrl/Cmd + O** (quick switcher).

**Rules**
- Only `.md` files; names cannot contain `< > : " | ? *`, control characters, or start with a dot. `..` is rejected (no access outside the vault).
- Max note size 2 MB (configurable).
- If a note changed elsewhere since it was opened, saving is refused and the user chooses which version to keep.
- Renaming a note does not rewrite links in other notes yet (Phase 2).

**Acceptance criteria**
- [x] Creating a note writes a real `.md` file in the project's vault folder.
- [x] Links and tags inside code blocks are ignored.
- [x] Backlinks match by title and by full path.
- [x] Search uses the MariaDB FULLTEXT index (prefix match); user input cannot inject search operators.
- [x] Path traversal and hidden files are rejected (covered by tests).
- [x] Concurrent edits are detected (conflict instead of silent overwrite).
- [ ] Verified end to end in the browser against a running backend (pending database access).

### Logbook Phase 2 — planned
Kanban boards stored as Markdown (`## Column` + `- [ ] card`), sprint planning views from note frontmatter (`status`, `assignee`, `sprint`, `points`), Mermaid diagrams, daily notes and templates, graph view, link rewriting on rename, attachments (PDF/images/Office files kept as originals).

### Logbook Phase 3 — planned
Team use: live updates, collaborative editing, MCP server so Claude can read and search the vault.

---

## U1–U5. User-friendliness — 🟨 built 2026-12-26, browser check after login pending

Requested by the project owner on 2026-12-19. Goal: DevPilot should be completely user friendly. Phase not assigned yet.

### U1. Drag and drop for notes — 🟨
**What the user can do**
- Drag a note or folder in the Logbook tree and drop it into another folder to move it.
- Drop on the dashed "top level" box to move out of all folders. Hovering a closed folder while dragging opens it.
- Turn dragging off in Settings.
- Not included: manual ordering (the tree stays sorted by name, like the files on disk) and dropping files from the computer (comes with Phase 2 attachments).

**Acceptance criteria**
- [x] Moving by drag and drop gives the same result as the Move action (same backend move, name rules and conflict checks).
- [x] A clear drop target highlight is shown while dragging; Esc cancels. A folder cannot be dropped into itself.
- [x] Keyboard: Rename (✎) accepts a new path such as `folder/Note`, so every move also works without a mouse.

**Note:** built with the browser's own drag and drop, so no new package (D-018).

### U2. Dark / light mode toggle — 🟨
**What the user can do**
- Switch between dark (black background) and light (white background) with a toggle in the top bar.
- Option "Follow system" (uses the operating system setting).

**Acceptance criteria**
- [x] The choice is remembered after reload and logout (browser `localStorage`, key `devpilot.theme`).
- [ ] Every screen, including the editor and Markdown preview, is readable in both modes (check after login).
- [x] No white flash when a dark-mode page loads (inline script in `<head>`, per the Next.js guide).

Top-bar button cycles System → Light → Dark; Settings has the same choice. Code: `frontend/src/features/theme/`.

### U3. Microphone (voice typing) — 🟨 built, browser check pending
**What the user can do**
- Click a mic button and speak; the words are typed into the note at the cursor.
- Choose the language (for example English (India), Hindi).
- See clearly when the mic is on, and stop it with one click.

**Acceptance criteria**
- [ ] The browser asks for mic permission only when the mic button is first clicked.
- [ ] If the browser does not support voice typing or permission is denied, a clear message is shown instead of an error.
- [ ] Works in any text field where typing makes sense (notes first).

**Decision:** browser Web Speech API (D-014). Mic button and language picker are in the note editor toolbar; spoken text is inserted at the cursor and autosaved.

### U4. Settings page — 🟨
**What the user can do**
- Open **Settings** from the navigation (gear icon).
- Turn features on or off (for example dark mode, voice typing, autosave, drag and drop).
- See paths and locations: Logbook vault folder, storage folders, log file location.
- See **About this software**: DevPilot version, frontend (Next.js + version), backend (Laravel + PHP versions), database (MariaDB + version), environment (local / production), backend health.

- See **confidential values** (database host/port/name/user, API keys, secret variables, server paths) after confirming their password.

**Rules**
- Confidential values are hidden as `••••••` by default.
- To reveal them, the user clicks **Show** and re-enters their login password. The unlock lasts 5 minutes (configurable), then the values hide again. Leaving the page or logging out also hides them.
- Only admins can unlock. A normal user does not see the confidential section at all.
- Password checks are rate-limited (for example 5 wrong tries, then a 15-minute lock).
- Every unlock (success or failure) is written to an audit log: who, when, from which IP.
- Revealed values are fetched from the backend only after unlock. They are never in the page before that, never stored in the browser, and never written to logs.
- Each value has a **Copy** button so it does not need to be selected by hand.

**Acceptance criteria**
- [x] Changing a setting takes effect without a page reload and is remembered.
- [x] Version numbers are read live from the running system, not typed by hand.
- [x] A normal user cannot see server paths, system details or the confidential section (403, tested).
- [x] Without a correct password, the backend returns no confidential values (`SETTINGS_LOCKED`, tested).
- [x] After the unlock time ends, values hide again and need the password again (tested).
- [x] A wrong password shows a clear error; 5 wrong tries block unlocking for 15 minutes (tested).

**As built:** switches for autosave, voice typing and drag and drop (saved per browser). Confidential values = database host, port, name, user and server paths. Passwords and keys (`DB_PASSWORD`, `APP_KEY`) are never returned, even when unlocked. Audit log: `backend/storage/logs/audit-YYYY-MM-DD.log` (90 days, `AUDIT_LOG_DAYS`). Unlock time: `SETTINGS_UNLOCK_MINUTES` (default 5). API: `GET /api/v1/admin/settings`, `POST .../settings/unlock`, `GET .../settings/confidential`, `POST .../settings/lock`.

### U5. Login log and session time — 🟨
**What the user can do**
- (Admin) See every login attempt: who, success or failed, when, IP address, browser.
- (Admin) See how long each session lasted (login → logout, or → last activity if the browser was just closed).

**Acceptance criteria**
- [x] Each successful and failed login creates a row in `login_logs`; passwords are never stored.
- [x] Activity updates "last activity" at most once a minute; logout sets the logout time.
- [x] `GET /api/v1/admin/login-logs` is admin-only, newest first, 50 per page, filters `user_id` and `status`.
- [x] Admin screen to view the log: Settings → Login log (filter by result, pages of 50).

---

## Future Backlog

Ideas are parked here and are **not** built in Version 1. Pick from here only after Version 1 is done.

| Idea | Planned phase |
|---|---|
| Database Query Analyzer | 7 |
| Database Schema Visualizer | 7 |
| Git Change Impact Analyzer | 7 |
| Semgrep / Composer Audit integration | 7 |
| Smart Debugging Assistant | 7 |
| Auto Documentation Generator | 7 |
| Environment Configuration Checker | 7 |
| Smart Mock Data Generator | 7 |
| AI + RAG Project Intelligence (Python, FastAPI, embeddings, ChromaDB, Tree-sitter) | 8 |
| AI-generated API test cases | 8 |
| Team workspaces and per-project permissions | After V1 |
| Scheduled test runs and reports | After V1 |
| Postman collection import | After V1 |

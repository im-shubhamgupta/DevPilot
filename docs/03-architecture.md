# 3. Architecture

## 3.1 Principles

1. **Standard first.** Use each framework the way its official docs describe. No custom mini-frameworks.
2. **One place for each thing.** Routes, validation, business logic, data access and UI each have a fixed folder.
3. **Loose coupling.** Frontend and backend are separate apps that talk only through a versioned REST API. Inside the backend, controllers do not contain business logic, and swappable parts (like the HTTP runner) sit behind an interface.
4. **Configuration through environment variables.** The same code runs locally and on a server; only `.env` values change.
5. **Simple until proven otherwise.** No microservices, queues or caches until a real need appears.

## 3.2 Technology stack

| Layer | Technology | Version | Purpose |
|---|---|---|---|
| Frontend | Next.js (App Router) + TypeScript (strict) | 16.x | Web UI, API Workbench screens |
| Styling | Tailwind CSS | 4.x | UI styling |
| Backend | Laravel | 13.x | REST API, auth, business logic |
| Backend runtime | PHP | 8.4 | |
| Auth | Laravel Sanctum (SPA cookie mode) | 4.x | Session login with CSRF protection |
| Database | **MariaDB** | 11.4 LTS | All application data |
| Outbound HTTP | Laravel HTTP Client (Guzzle) | bundled | Executes user API requests |
| Web server (prod) | Nginx | stable | Reverse proxy, TLS, serves PHP via PHP-FPM |
| Containers | Docker + Docker Compose | current | Same environment everywhere |
| Source control | Git + GitHub | — | Version control |
| Logbook editor | CodeMirror 6 | 6.x | Markdown editor (D-011) |
| Logbook rendering | markdown-it + DOMPurify | 15.x / 3.x | Markdown → sanitised HTML (D-011) |

No other third-party libraries are used unless approved and recorded in the [Decision Log](06-decision-log.md).

## 3.3 System overview

```text
                     Browser (team member)
                              |
                         https://devpilot.<domain>
                              |
                    +---------+---------+
                    |       Nginx       |   one domain, one entry point
                    +----+---------+----+
             /  (pages)  |         |  /api/*, /sanctum/*
                         v         v
                 +-----------+  +-------------------+
                 |  Next.js  |  |   Laravel API     |
                 | frontend  |  | (PHP-FPM)         |
                 +-----------+  +----+---------+----+
                                     |         |
                                     v         v
                               +---------+  +-------------------+
                               | MariaDB |  | Request Runner    |
                               +---------+  | (HTTP client +    |
                                            |  URL guard)       |
                                            +---------+---------+
                                                      |
                                                      v
                                        Approved target APIs
                                        (Local / Dev / Staging)
```

**Why one domain?** The browser always talks to the same origin (`/` for pages, `/api` for data). This means:
- no CORS configuration,
- the session cookie and CSRF protection work out of the box,
- deployment is only "point Nginx at two containers".

In local development, Next.js forwards `/api/*` and `/sanctum/*` to Laravel using a `rewrites` rule, so development behaves the same as production.

## 3.4 Repository structure

```text
DevPilot/
├── backend/                 # Laravel API (independent app)
├── frontend/                # Next.js app (independent app)
├── docker/                  # Dockerfiles and Nginx config
│   ├── backend/Dockerfile
│   ├── frontend/Dockerfile
│   └── nginx/default.conf
├── docs/                    # This documentation
├── compose.yaml             # Local development stack
├── compose.prod.yaml        # Production overrides
├── .env.example             # Compose-level variables (placeholders only)
└── README.md                # Quick start
```

`backend/` and `frontend/` each have their own dependencies, tests and `.env`. Either one can be developed, tested or deployed without touching the other.

## 3.5 Backend architecture (Laravel)

### Request flow

```text
HTTP request
   → routes/api.php                (URL → controller, middleware)
   → Middleware                    (auth:sanctum, throttle)
   → Form Request                  (validation + authorization check)
   → Controller                    (thin: calls an Action, returns a Resource)
   → Action / Service              (business logic, one job per class)
   → Model (Eloquent)              (database access)
   → API Resource                  (consistent JSON output)
```

### Folder layout

Standard Laravel folders, grouped by feature inside each folder:

```text
backend/app/
├── Actions/                     # Business logic, one class per use case
│   ├── Collections/CreateCollection.php
│   └── Requests/ExecuteRequest.php
├── Contracts/                   # Interfaces for swappable parts
│   └── RequestRunner.php
├── Http/
│   ├── Controllers/Api/V1/      # Thin controllers, grouped by feature
│   ├── Requests/V1/             # Form Requests (validation)
│   └── Resources/V1/            # API Resources (JSON shape)
├── Models/                      # Eloquent models
├── Policies/                    # Who may do what (per model)
├── Services/
│   └── RequestRunner/           # Outbound HTTP execution
│       ├── HttpRequestRunner.php    # implements Contracts\RequestRunner
│       ├── UrlGuard.php             # SSRF checks (scheme, DNS, IP ranges, allowlist)
│       ├── VariableResolver.php     # {{variable}} substitution
│       └── Redactor.php             # removes secrets before saving history
└── Providers/                   # Binds Contracts → implementations
```

### Rules

| Rule | Why |
|---|---|
| Controllers only receive, delegate and respond. | Logic stays testable and reusable. |
| One Action = one use case (e.g. `ExecuteRequest`). | Easy to find, easy to test. |
| Validation lives in Form Requests. | Controllers stay clean; rules are in one place. |
| Authorization lives in Policies. | Access rules are central and auditable. |
| Responses always go through API Resources. | Stable JSON contract for the frontend. |
| External or swappable parts sit behind `Contracts/`. | We can later move execution to a separate worker without changing callers. |
| Multi-table writes use `DB::transaction()`. | No half-saved data. |

### API conventions

- Base path: `/api/v1/...` — versioned so future changes don't break the frontend.
- JSON only. Resource names are plural nouns: `/api/v1/projects/{project}/collections`.
- Success: `{ "data": ... }`. Lists add `meta` and `links` for pagination.
- Errors use one shape:

  ```json
  { "message": "Human readable message", "code": "TARGET_BLOCKED", "errors": { "field": ["..."] } }
  ```

- HTTP status codes follow the standard: 200/201/204, 401, 403, 404, 422, 429, 500.

## 3.6 Frontend architecture (Next.js)

### Folder layout

```text
frontend/src/
├── app/                         # Routes only (pages + layouts), no business logic
│   ├── (auth)/login/page.tsx
│   └── (app)/                   # Authenticated area with shared layout + sidebar
│       ├── dashboard/page.tsx
│       ├── workbench/page.tsx
│       ├── collections/page.tsx
│       ├── environments/page.tsx
│       ├── history/page.tsx
│       └── settings/page.tsx
├── features/                    # One folder per feature, self-contained
│   ├── auth/
│   │   ├── api.ts               # calls to the backend for this feature
│   │   ├── components/          # UI used only by this feature
│   │   ├── hooks.ts
│   │   └── types.ts
│   ├── workbench/
│   ├── collections/
│   ├── environments/
│   └── history/
├── components/ui/               # Shared, generic UI (Button, Input, Table, Modal)
├── lib/
│   ├── api-client.ts            # The ONLY place that calls fetch (credentials, CSRF, errors)
│   └── utils.ts
└── types/                       # Shared types (API error shape, pagination)
```

### Rules

| Rule | Why |
|---|---|
| `app/` holds routes only; pages compose components from `features/`. | Routing and logic don't mix. |
| A feature never imports another feature's internals. Shared things move to `components/ui` or `lib`. | Features stay independent and removable. |
| All backend calls go through `lib/api-client.ts`. | One place for auth cookies, CSRF, base URL and error handling. |
| Types for API data live next to the feature (`features/*/types.ts`). | Easy to find and change together. |
| Route protection is done centrally (Next.js proxy + layout check). | No page can forget it. |

## 3.7 Authentication flow

```text
1. Browser  GET  /sanctum/csrf-cookie     → Laravel sets XSRF-TOKEN cookie
2. Browser  POST /api/v1/auth/login       → Laravel verifies, starts session (HTTP-only cookie)
3. Browser  GET  /api/v1/auth/me          → returns the current user
4. All later calls send the session cookie + X-XSRF-TOKEN header automatically (api-client.ts)
5. Browser  POST /api/v1/auth/logout      → session destroyed
```

Users are created by an admin with `php artisan devpilot:create-user`. The password is typed interactively — never placed in code or config.

## 3.8 Request execution flow (core of the product)

```text
Workbench "Send"
  → POST /api/v1/projects/{project}/execute
  → ExecuteRequest action
       1. VariableResolver  — replace {{vars}} from the active environment
       2. UrlGuard          — scheme check, DNS resolve, block private/metadata IPs
                              unless host is in the project allowlist
       3. RequestRunner     — send with timeouts, size limit, redirects re-checked by UrlGuard,
                              no DevPilot cookies forwarded
       4. Redactor          — strip secrets
       5. Save history row  — metadata + result summary (audit)
  → Response: status, headers, body, duration, size (or a clear error code)
```

## 3.9 Data model

```text
users ──< project_user >── projects
                              │
          ┌───────────────────┼─────────────────────┬────────────────────┐
          ▼                   ▼                     ▼                    ▼
   project_allowed_hosts  api_collections     api_environments   api_request_history
                              │                     │
                              ▼                     ▼
                         api_requests      api_environment_variables
```

| Table | Main columns | Notes |
|---|---|---|
| `users` | id, name, email, password, is_admin | Laravel default + admin flag |
| `projects` | id, name, description, created_by | A workspace |
| `project_user` | project_id, user_id | Who can access a project (all members equal in V1) |
| `project_allowed_hosts` | id, project_id, host | Internal hosts allowed for this project |
| `api_collections` | id, project_id, name, description, created_by | |
| `api_requests` | id, collection_id, name, description, method, url, params (JSON), headers (JSON), auth (encrypted JSON), body_type, body, assertions (JSON) | Saved request |
| `api_environments` | id, project_id, name, color | |
| `api_environment_variables` | id, environment_id, key, value (encrypted if secret), is_secret | |
| `api_request_history` | id, project_id, user_id, request_id (nullable), environment_id (nullable), method, url (redacted), request_snapshot (redacted JSON), status, duration_ms, size_bytes, error_code, created_at | Audit + history; no response body |
| `logbook_notes` | id, project_id, path, title, title_key, path_key, content, content_hash, size_bytes | Index of one `.md` file; FULLTEXT(title, content). Rebuildable from disk |
| `logbook_links` | id, note_id, project_id, target_key | Outgoing `[[links]]` (lower-case target) |
| `logbook_tags` | id, note_id, project_id, tag | Tags per note |
| `sessions`, `cache`, `jobs` | Laravel defaults | Sessions stored in the database |

All tables use foreign keys and indexes on foreign keys and on `api_request_history (project_id, created_at)`. Charset `utf8mb4`.

## 3.10 Configuration

Every environment-specific value is an environment variable. Nothing is hardcoded.

**Backend (`backend/.env`)** — key variables:

| Variable | Example | Meaning |
|---|---|---|
| `APP_ENV` / `APP_DEBUG` | `local` / `true` | `production` / `false` on servers |
| `APP_URL` | `http://localhost:3000` | Public URL (the single domain) |
| `APP_KEY` | generated | Encryption key — **never share or commit** |
| `DB_CONNECTION` | `mariadb` | |
| `DB_HOST` / `DB_PORT` / `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | `mariadb` / `3306` / `devpilot` / … | Database |
| `SESSION_DRIVER` / `SESSION_SECURE_COOKIE` | `database` / `true` in prod | |
| `SANCTUM_STATEFUL_DOMAINS` | `localhost:3000` | Domain(s) the frontend runs on |
| `RUNNER_CONNECT_TIMEOUT` / `RUNNER_TIMEOUT` | `5` / `30` | Seconds |
| `RUNNER_MAX_RESPONSE_BYTES` | `5242880` | 5 MB |
| `RUNNER_MAX_REDIRECTS` | `5` | |
| `LOGBOOK_ROOT` | empty = `storage/app/logbook` | Folder holding the vaults (one sub-folder per project) |
| `LOGBOOK_MAX_NOTE_BYTES` | `2097152` | Max note size (2 MB) |
| `SESSION_COOKIE` | `devpilot_session` | Must match `SESSION_COOKIE` in `frontend/src/proxy.ts` |

**Frontend (`frontend/.env`)**:

| Variable | Example | Meaning |
|---|---|---|
| `BACKEND_INTERNAL_URL` | `http://backend:8000` | Where Next.js forwards `/api` in development |

Every app has a committed `.env.example` with placeholders and comments. Real `.env` files are git-ignored.

## 3.11 Environments and deployment

| Environment | How it runs |
|---|---|
| Local | `docker compose up` — MariaDB, Laravel, Next.js (hot reload). Optional: run Laravel/Next.js natively and only MariaDB in Docker. |
| Server (staging/production of DevPilot itself) | `docker compose -f compose.yaml -f compose.prod.yaml up -d` — Nginx (TLS) + PHP-FPM + Next.js standalone build + MariaDB with a persistent volume. |

Deploying to a new server:
1. Install Docker.
2. Copy the repository and create `.env` files from the `.env.example` files.
3. Run the production compose command.
4. Run migrations: `docker compose exec backend php artisan migrate --force`.
5. Create the first admin: `docker compose exec backend php artisan devpilot:create-user --admin`.

Backups: a daily `mariadb-dump` of the database volume (documented in Phase 6).

## 3.12 Logbook module (notes)

```text
Browser (CodeMirror editor, markdown-it preview)
   │  /api/v1/projects/{project}/logbook/...   (auth:sanctum + can:view,project)
   ▼
Controllers (thin) → Actions/Logbook/*  ──►  Services/Logbook/Vault       → .md files on the "logbook" disk
                                        └─►  Services/Logbook/NoteIndexer → logbook_notes / _links / _tags
                                             (MarkdownParser extracts links + tags; VaultPath validates every path)
```

| Rule | Why |
|---|---|
| Files are the source of truth; the database is an index. | Notes stay portable; `logbook:reindex` repairs the index at any time. |
| Every path goes through `VaultPath`. | One place guards against `..`, absolute paths, hidden files and bad characters. |
| Files are written atomically (temp file + rename). | A crash never leaves a half-written note. |
| Index updates run in one transaction; folder moves/deletes change the index first and the disk last inside the transaction. | A failed disk operation rolls the index back. |
| Saves carry the hash the editor started from (`base_hash`). | Changes made elsewhere are never overwritten silently (409 `NOTE_CONFLICT`). |
| The tree endpoint returns flat lists; the client builds the tree and filters titles for the quick switcher. | One request per vault load; instant switching without extra calls. |
| Markdown is rendered with raw HTML disabled and sanitised again with DOMPurify. | Notes can never run scripts in the browser. |

Endpoints (all under `/api/v1/projects/{project}/logbook`): `GET tree`, `GET search?q=&tag=`, `GET tags`, `GET resolve?target=`, `POST notes`, `GET|PUT|DELETE notes/{note}`, `PATCH notes/{note}/move`, `GET notes/{note}/backlinks`, `POST folders`, `PATCH folders/move`, `DELETE folders`.

## 3.13 How the architecture grows later

| Future need | How it fits without rewriting |
|---|---|
| New module (e.g. Schema Visualizer) | New `features/<module>` folder in frontend; new controllers/actions/models in backend under the same structure. |
| Separate execution worker | New class implementing `Contracts\RequestRunner`; change one binding in a service provider. |
| AI / RAG (Phase 8) | Separate Python FastAPI service behind Laravel. Laravel stays the only auth boundary; frontend never calls it directly. |
| Background jobs | Laravel queues with the `database` driver first; Redis only if needed. |

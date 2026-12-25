# 5. Development Guide

How to set up the project, write code the "DevPilot way", test it, and add new features.

> Some commands below become available during Phase 1. This guide is updated as the project grows.

## 5.1 Prerequisites

| Tool | Version | Needed for |
|---|---|---|
| Docker + Docker Compose | current | Running the full stack (recommended) |
| PHP | 8.4 | Only if running the backend without Docker |
| Composer | 2.x | Only if running the backend without Docker |
| Node.js + npm | 20 LTS or newer | Only if running the frontend without Docker |

## 5.2 First-time setup (Docker — recommended)

```bash
cp .env.example .env
cp backend/.env.example backend/.env
cp frontend/.env.example frontend/.env
docker compose up -d
docker compose exec backend php artisan key:generate
docker compose exec backend php artisan migrate
docker compose exec backend php artisan devpilot:create-user --admin
```

Open http://localhost:3000 and log in.

| Service | URL / port |
|---|---|
| Frontend | http://localhost:3000 |
| Backend API (direct) | http://localhost:8000/api/v1/health |
| MariaDB | `localhost:3316` (host) → `mariadb:3306` (inside Docker) |

MariaDB is published on **3316** on the host so it does not clash with other databases already running on this machine (D-013).

**Already have a MariaDB server for all your projects?** Use it instead of the bundled one (D-016):

1. On that server, create the databases and a user that can only reach them (choose your own password):

   ```sql
   CREATE DATABASE IF NOT EXISTS devpilot CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE DATABASE IF NOT EXISTS devpilot_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
   CREATE USER 'devpilot'@'%' IDENTIFIED BY '<password>';
   GRANT ALL PRIVILEGES ON devpilot.* TO 'devpilot'@'%';
   GRANT ALL PRIVILEGES ON devpilot_test.* TO 'devpilot'@'%';
   ```

2. In the root `.env`, remove `COMPOSE_PROFILES` and set `DB_HOST=host.docker.internal`, `DB_PORT` (the server's host port), `DB_USERNAME=devpilot` and `DB_PASSWORD`.
3. In `backend/.env`, set `DB_HOST=127.0.0.1` and the same port, user and password (used when running `php artisan` outside Docker).

## 5.3 Daily commands

| Task | Command |
|---|---|
| Start / stop | `docker compose up -d` / `docker compose down` |
| Backend logs | `docker compose logs -f backend` |
| Run migrations | `docker compose exec backend php artisan migrate` |
| Backend tests | `docker compose exec backend php artisan test` |
| Backend format | `docker compose exec backend ./vendor/bin/pint` |
| Frontend lint | `docker compose exec frontend npm run lint` |
| Frontend type check | `docker compose exec frontend npm run typecheck` |
| Frontend build | `docker compose exec frontend npm run build` |
| Re-sync Logbook index after editing `.md` files outside DevPilot | `docker compose exec backend php artisan logbook:reindex` |

## 5.4 Coding standards

Short version. The full rules (change rules, security, bug fixes, definition of done) are in [Engineering Standards](12-engineering-standards.md).

### General
- Follow the folder rules in [Architecture](03-architecture.md). If you are unsure where something goes, it probably belongs in the feature's own folder.
- Small, focused files and functions. Clear names over comments; comment the *why*, not the *what*.
- No secrets in code, tests, logs or commits. Use `.env` and test fakes.
- No new third-party package without team approval and a [Decision Log](06-decision-log.md) entry.

### Backend (PHP / Laravel)
- Style: **PSR-12** enforced by **Laravel Pint** (`pint`), Laravel preset.
- `declare(strict_types=1);` and typed parameters/returns everywhere.
- Naming:
  - Controllers: `CollectionController` (resource methods `index/store/show/update/destroy`).
  - Actions: verb + noun — `CreateCollection`, `ExecuteRequest`, with one public `handle()` method.
  - Form Requests: `StoreCollectionRequest`, `UpdateCollectionRequest`.
  - Resources: `CollectionResource`.
  - Tables: plural snake_case (`api_collections`); models singular (`ApiCollection`).
- Public methods document inputs, outputs, exceptions and edge cases in a short docblock.
- Multi-table writes inside `DB::transaction()`.
- Never call `Http::` directly outside `Services/RequestRunner`.

### Frontend (TypeScript / Next.js)
- TypeScript `strict: true`. No `any` without a comment explaining why.
- Lint with ESLint (Next.js config). Format with the project's ESLint rules.
- Naming: components `PascalCase.tsx`, hooks `useSomething`, other files `kebab-case.ts`.
- Server Components by default; add `"use client"` only for interactive components.
- Never call `fetch` directly for backend data — use `lib/api-client.ts`.
- Tailwind utility classes in components; shared visual pieces go to `components/ui`.

## 5.5 Testing

| Layer | Tool | What to test |
|---|---|---|
| Backend | PHPUnit (`php artisan test`) | Feature tests for every endpoint (happy path, validation, auth, authorization); unit tests for Actions and RequestRunner services |
| Backend DB | Separate test database (`devpilot_test`) | Never run tests against your dev data |
| Frontend | ESLint + `tsc --noEmit` + `next build` | Type safety and build health |

Rules:
- Every feature or bug fix comes with tests.
- Security rules (URL guard, redaction, timeouts, size limit) must always have tests.
- Tests must not call the real internet — use `Http::fake()` and local fakes.

## 5.6 Adding a new feature (checklist)

Example: adding "Collections".

**Backend**
1. Migration: `php artisan make:migration create_api_collections_table`
2. Model: `app/Models/ApiCollection.php`
3. Policy: `app/Policies/ApiCollectionPolicy.php`
4. Form Requests: `app/Http/Requests/V1/Collections/…`
5. Actions: `app/Actions/Collections/…`
6. Resource: `app/Http/Resources/V1/CollectionResource.php`
7. Controller: `app/Http/Controllers/Api/V1/CollectionController.php`
8. Route in `routes/api.php` under the `v1` group
9. Feature tests in `tests/Feature/Api/V1/CollectionTest.php`

**Frontend**
1. `src/features/collections/types.ts` — API types
2. `src/features/collections/api.ts` — calls via `api-client`
3. `src/features/collections/components/…` — UI
4. `src/app/(app)/collections/page.tsx` — route that composes the components

**Docs**
- Update the feature status in [Features](02-features.md) and the phase status in [Implementation Plan](04-implementation-plan.md).

## 5.7 Git workflow

- `main` is always deployable. Work happens on short-lived branches: `feature/<short-name>`, `fix/<short-name>`, `docs/<short-name>`.
- Commit messages follow **Conventional Commits**: `feat: add collections CRUD`, `fix: redact api key in history`, `docs: update architecture`.
- Before opening a pull request: tests, Pint, ESLint and type check all pass.
- Pull requests are small and describe *what* changed and *how it was tested*.

## 5.8 Troubleshooting

| Problem | Fix |
|---|---|
| Port 3306 / 3000 / 8000 already in use | Change the published port in the root `.env` |
| 419 "CSRF token mismatch" on login | Make sure you open the app via the frontend URL, not the backend URL; check `SANCTUM_STATEFUL_DOMAINS` |
| 401 after login | Check `SESSION_DOMAIN` and that cookies are not blocked |
| Database connection refused | Wait for the `mariadb` health check; `docker compose ps` should show it as healthy |

## 5.9 Local domain `devpilot.in` (Apache, optional)

To open the app at http://devpilot.in instead of http://localhost:3000, follow the [Virtual Host Setup](07-virtual-host-setup.md) guide.

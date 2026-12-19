# DevPilot

Internal developer platform. Every tool is a module behind one login:

| Module | Status |
|---|---|
| **Logbook** — Markdown notes with `[[links]]`, backlinks, `#tags`, full-text search, quick switcher | Phase 1 built |
| **API Workbench** — Postman-like API client | Planned |

Full documentation: [`docs/`](docs/README.md).

## Quick start (Docker)

```bash
cp .env.example .env                    # set MARIADB_ROOT_PASSWORD and DB_PASSWORD
cp backend/.env.example backend/.env    # set DB_PASSWORD (same value)
docker compose up -d
docker compose exec backend php artisan key:generate
docker compose exec backend php artisan migrate
docker compose exec backend php artisan devpilot:create-user --admin
```

Open http://localhost:3000, log in, create a project and open **Logbook**.

## Quick start (without Docker)

Needs PHP 8.4, Composer, Node 20+ and a MariaDB 11.4 server with two databases: `devpilot` and `devpilot_test`.

```bash
cd backend && cp .env.example .env      # set DB_HOST / DB_PORT / DB_USERNAME / DB_PASSWORD
php artisan key:generate && php artisan migrate
php artisan devpilot:create-user --admin
php artisan serve                        # http://127.0.0.1:8000
```

```bash
cd frontend && cp .env.example .env && npm install && npm run dev   # http://localhost:3000
```

## Checks

| | Command |
|---|---|
| Backend tests | `cd backend && php artisan test` (uses the `devpilot_test` database) |
| Backend format | `cd backend && ./vendor/bin/pint` |
| Frontend | `cd frontend && npm run lint && npm run typecheck && npm run build` |

## Using an existing Obsidian vault

Copy the vault's `.md` files into `backend/storage/app/logbook/<project id>/` (or the folder set in `LOGBOOK_ROOT`), then run `php artisan logbook:reindex`. Hidden folders such as `.obsidian` are ignored.

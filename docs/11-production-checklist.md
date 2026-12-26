# 11. Production Checklist

The local setup (docs 07, 08) is built for development. Before DevPilot or Git Review goes to a real server, every item below must be done. Tick each item when it's done and verified.

## 11.1 Web servers

- [ ] **Backend:** PHP-FPM behind Nginx or Apache, not `php -S`. The built-in server handles one request at a time.
- [ ] **Frontend:** `next build` + `next start` (or the standalone output), not `npm run dev`.
- [ ] Production Dockerfiles (or server setup) separate from the dev ones in `docker/`. No source-code bind mounts.
- [ ] HTTPS with a valid certificate; HTTP redirects to HTTPS.

## 11.2 Laravel settings

- [ ] `APP_ENV=production`, `APP_DEBUG=false`. With debug on, errors show code and stack traces.
- [ ] `APP_KEY` generated on the server and never shared with dev.
- [ ] `APP_URL`, `SANCTUM_STATEFUL_DOMAINS` and `SESSION_DOMAIN` set to the real domain.
- [ ] `SESSION_SECURE_COOKIE=true`.
- [ ] `composer install --no-dev --optimize-autoloader`, then `php artisan config:cache` and `php artisan route:cache`.
- [ ] Debug route `/api/v1/db-check` returns 404 (it only works with `APP_ENV=local`). Remove it if no longer needed.
- [ ] Logs go to a file or log service that is rotated and monitored.

## 11.3 Database

- [ ] A dedicated database user per app with rights only on its own databases. Never `root`.
- [ ] Strong passwords from environment variables or a secrets manager, never in Git.
- [ ] Automatic daily backups, and one restore actually tested.
- [ ] `php artisan migrate --force` is part of the deploy steps, run once per release.

## 11.4 Git Review

- [ ] Repositories come from **tool-managed mirror clones** of GitHub / GitLab (plan G6), not from a developer's folders. The read-only mount of `/var/www/html` is for local use only.
- [ ] Read-only Git credentials (deploy key or token) stored as secrets.
- [ ] **Per-repository access:** today every logged-in user sees every repository. Add permissions before teammates use it.
- [ ] Timeouts and output limits (`GIT_REVIEW_TIMEOUT`, `GIT_REVIEW_MAX_OUTPUT_BYTES`) tuned for the biggest repository.
- [ ] Large compares moved to a background queue if they get slow.
- [ ] Logs tab off (`GIT_REVIEW_LOG_VIEWER=false`) unless only trusted developers can log in: it shows repository paths and every Git command.

## 11.5 Security and operations

- [ ] Only ports 80/443 open to the outside. Database, backend and frontend ports are private.
- [ ] Rate limits checked under real use.
- [ ] Health check (`/up`, `/api/v1/health`) watched by monitoring with alerts.
- [ ] Dependencies scanned (`composer audit`, `npm audit`) before each release.
- [ ] A short rollback plan: previous release can be restored in minutes.

## 11.6 Moving Git Review to its own project (when needed)

- [ ] Copy `backend/modules/GitReview/` and `frontend/src/modules/git-review/`.
- [ ] Add the two autoload lines (`composer.json`) and the provider line (`bootstrap/providers.php`).
- [ ] Define the theme colours the module uses: `line`, `surface`, `muted`, `hover`, `accent` (from DevPilot's `globals.css`).
- [ ] Provide login (Sanctum) and the `auth:sanctum` guard the module's routes expect.

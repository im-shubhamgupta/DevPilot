# DevPilot — rules for Claude

@../docs/12-engineering-standards.md
@../docs/rules/backend.md
@../docs/rules/frontend.md

## Never do
- Run any `git` command, commit or push. Give the user the exact Git commands to run instead.
- Run `php artisan migrate` or any schema change on the dev database. Write the migration; the user runs it.
- Add, update or remove a Composer/npm package without the explicit approval.
- Create a claude.ai artifact or page without permission. Documents and diagrams go in `docs/*.md`.
- Put secrets, passwords or keys in code, docs or logs, or print them in the chat.
- Change code outside the task, or delete files without asking first.
## Hard rules


## Always do
- Explain every change to the user in simple Hindi/Hinglish, step by step; give commands one per block.
- List every file added, changed, moved or deleted, with the reason.

## Versions (write code for exactly these; never upgrade without approval)
Checked 2026-12-25 from `composer.lock`, `package-lock.json` and the Dockerfiles. Use only features these versions have; when unsure, read the docs inside `backend/vendor/` or `frontend/node_modules/` (not memory of older versions).

| Part | Version | Notes for writing code |
|---|---|---|
| PHP | 8.4 (Docker `php:8.4-cli`; PC 8.4.28) | `composer.json` allows `^8.3`: no PHP-8.4-only syntax (property hooks, asymmetric visibility, `new Foo()->bar()`) |
| Laravel | 13.48 (`laravel/framework ^13.17`) | Laravel 11+ structure: middleware, exceptions and routes set in `bootstrap/app.php`; no `Http/Kernel.php` |
| Sanctum | 4.5 | SPA cookie login (CSRF cookie + session), not API tokens |
| PHPUnit | 12.5 | PHP attributes (`#[Group('git')]`, `#[DataProvider]`), not docblock annotations |
| Pint | 1.33 | Laravel preset |
| Composer | 2 | |
| Node.js | 20 (Docker `node:20-alpine`; PC 20.20) | |
| npm | 10.8 | |
| Next.js | 16.5.3 | App Router; `cacheComponents: true`; read `frontend/AGENTS.md` and `node_modules/next/dist/docs/` before using a Next.js API |
| React | 19.3.1 | |
| TypeScript | 5.9 | `strict: true` |
| Tailwind CSS | 4.3.3 | CSS-first config: theme in `src/app/globals.css` (`@import "tailwindcss"`, `@theme`); no `tailwind.config.js` |
| ESLint | 10.17 + `eslint-config-next` 16.5.3 | Flat config in `frontend/eslint.config.mjs` |
| MariaDB | 13.0.2 (shared container, port 3307) | Databases `devpilot` (dev) and `devpilot_test` (tests) |
| Docker | 29.10 with Compose | Apache on the host proxies `devpilot.in` |


<!-- ## Stack (code for these versions; no upgrades without approval)
| Backend | Frontend | Infra |
|---|---|---|
| PHP 8.4 (no 8.4-only syntax: `composer.json` allows ^8.3) | Node 20, npm 10 | Docker + Compose |
| Laravel 13 (config in `bootstrap/app.php`, no Kernel) | Next.js 16.5 (`cacheComponents`; read `frontend/AGENTS.md`) | MariaDB 13, shared, port 3307 |
| Sanctum 4 (SPA cookie auth) | React 19, TypeScript 5.9 strict | Apache proxy → http://devpilot.in |
| PHPUnit 12 (`#[Attributes]`), Pint 1.33 | Tailwind 4 (theme in `globals.css`), ESLint 10 flat config | |

Unsure about an API? Read the installed docs in `vendor/` or `node_modules/`, not memory. -->

## Environment
- Backend :8000, frontend :3000 in Docker. Claude has no Docker/sudo; the user runs those.
- Artisan/tests on the PC: prefix `DB_HOST=127.0.0.1`. Tests use `devpilot_test`; the `git` test group is run by the user.
- Git Review reads `/var/www/html` read-only as `/repos`.
- Logs: `backend/storage/logs/` (`laravel.log`, `git-review-YYYY-MM-DD.log`).


## Read when relevant (not loaded automatically)
- Architecture: `docs/03-architecture.md`. Local setup: `docs/08-local-architecture.md`.
- Development guide and commands: `docs/05-development-guide.md`.
- Git Review module: `docs/modules/git-review/` (start with its `README.md`).
- Decisions: `docs/06-decision-log.md`.

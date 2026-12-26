# 12. Engineering Standards

The rules every change to DevPilot and its modules must follow, whoever writes it (a developer or Claude). When another document disagrees, this one wins; [Development Guide §5.4](05-development-guide.md) is the short version.

A change is **done** only when it passes the checklist in §12.10.

## 12.1 Change rules (how a file may be changed)

1. **One task, one change.** A change does only what its task asks. No "while I was here" edits.
2. **Small, surgical diffs.** Touch only the lines the task needs. Don't reformat, rename or reorder unrelated code.
3. **Moves and renames are separate.** A move or rename goes in its own commit, with no logic change mixed in, so the diff shows only the move.
4. **No dead code.** Remove unused code; never leave it commented out. Git history keeps the old version.
5. **Never edit a migration that may have run.** Add a new migration instead.
6. **Public contracts change carefully.** An API response shape, route, config key or table column used by other code changes only with every caller updated in the same change, or as a new version (`/v2`).
7. **Every change lists its files.** The summary of a change names every file added, changed, moved or deleted, and why.
8. **Destructive steps are announced first.** Deleting files, schema changes, package changes and data changes are stated and approved before they run.

## 12.2 Coding standards

**Both sides**
- Clear names over comments. Comments explain *why*, not *what*.
- Small functions with one job. Return early instead of deep nesting.
- Every public function/method documents: what it does, inputs, output, errors thrown, edge cases.
- Handle the empty, null, timeout and failure cases on purpose; never assume the happy path.
- No new third-party package without approval and a [Decision Log](06-decision-log.md) entry.

**Backend (PHP / Laravel)**: style enforced by Pint (PSR-12, Laravel preset).
- `declare(strict_types=1);`, typed parameters and return types everywhere.
- Validation only in Form Requests. Controllers stay thin. Logic lives in Actions or `Services/`. Output goes through API Resources.
- Expected failures throw a domain exception with a stable error `code` (e.g. `GitReviewException`).
- Writes to several tables run inside `DB::transaction()`.
- Responses are JSON: success `{ data }`, error `{ message, code, errors? }`.

**Frontend (TypeScript / Next.js)**: enforced by ESLint and `tsc`.
- `strict` TypeScript; no `any`.
- Backend calls only through the API client (`src/lib/api-client.ts`, or a module's own `lib/api.ts`).
- Effects that load data use an `AbortController` and abort on cleanup.
- Tailwind classes with theme colours; no new CSS files or hard-coded colours.
- Every error is shown to the user in plain words.

## 12.3 Module rules (D-017)

- A module lives in `backend/modules/<Name>/` and `frontend/src/modules/<name>/`.
- A module imports nothing from DevPilot. DevPilot imports a module only from its route files and `bootstrap/providers.php`.
- Module tables use a prefix (`gr_` for Git Review); no foreign keys into DevPilot tables.
- Module settings live in the module's own `config/` file.

## 12.4 Security standards

| Area | Rule |
|---|---|
| Authentication | Every route needs login (`auth:sanctum`) unless it is deliberately public and documented. |
| Authorization | Check that the user may act on *this* record, not only that they are logged in. |
| Input | Validate type, length and format of every input on the server. Never trust the browser. |
| Database | Eloquent or query bindings only. No SQL built from strings. Mass assignment only via `$fillable`. |
| External programs | Run with `Process` and an **argument array**, a timeout and an output limit. Never a shell string. Allow-list what may run. |
| Files and paths | `realpath` + prefix check against the allowed root (symlinks included). Read-only where possible. |
| Secrets | Only in `.env` / environment variables. Never in code, docs, tests, logs or commits. |
| Output | No stack traces, SQL or secrets in API responses. `APP_DEBUG=false` outside local. |
| Browser | React escaping only; no `dangerouslySetInnerHTML` with user data. CSRF via Sanctum cookie. |
| Abuse | Rate limit every route group. |
| Logs | Log who did what. Never log passwords, tokens, personal data or source code. |
| Dependencies | `composer audit` and `npm audit` before each release. |

## 12.5 Bug fix standard

1. **Reproduce** the bug and write down the steps, expected result and actual result.
2. **Write a failing test** that shows the bug.
3. **Find the root cause.** Fix the cause, not the symptom. Don't hide an error with a try/catch.
4. **Fix with the smallest change** (§12.1), and make the new test pass.
5. **Run the full checks** (§12.10) so nothing else broke.
6. **Commit as `fix: <what>`.** The message or summary says the cause and how it was tested.

## 12.6 Testing standard

- Every feature and every bug fix comes with tests: success path, validation errors, not logged in, not allowed, edge cases.
- Every security rule has its own test (refused commands, bad paths, invalid input).
- Tests use the `devpilot_test` database, never dev data. No real internet. No real repositories: tests that need Git build a throwaway repo and are in the `git` group.
- A failing test is fixed, never deleted or skipped to make the suite pass.

## 12.7 Logging and audit

- **Application errors:** `backend/storage/logs/laravel.log`.
- **Git Review audit:** `backend/storage/logs/git-review-YYYY-MM-DD.log`, one line per Git command (user, repo, arguments, result, exit code, duration), kept 30 days (`GIT_REVIEW_LOG_DAYS`).
- Log files are never committed (`.gitignore`).

## 12.8 Documentation standard

- Every document lives in `docs/` and is listed in `docs/README.md`.
- A module's docs live in `docs/modules/<module>/` with its own `README.md` index, linked from `docs/README.md`.
- A decision that changes the stack or a core rule gets a D-number in `docs/06-decision-log.md`.
- A module's plan document shows its phase status, kept up to date.

## 12.9 Git and commits

- The developer runs every Git command. Claude never runs Git, commits or pushes; it gives the exact commands.
- Commit messages follow Conventional Commits: `feat:`, `fix:`, `refactor:`, `docs:`, `test:`, `chore:`. Add a scope where it helps: `feat(git-review): ...`.
- One logical change per commit. Check `git diff --cached` before every commit.
- Never commit `.env`, logs, `vendor/`, `node_modules/` or build output.

## 12.10 Definition of done (checklist for every change)

- [ ] Only the task's files changed; every file listed with a reason (§12.1).
- [ ] Backend tests pass: `cd backend && DB_HOST=127.0.0.1 php artisan test --exclude-group=git`
- [ ] Backend style: `cd backend && ./vendor/bin/pint --test`
- [ ] Git-group tests pass when Git code changed (the developer runs `sudo docker compose exec backend php artisan test --group=git`).
- [ ] Frontend: `cd frontend && npx tsc --noEmit` and `npx eslint .`
- [ ] A visible change was checked in the browser at http://devpilot.in.
- [ ] New migrations written; the developer ran them.
- [ ] Security table (§12.4) checked for the change.
- [ ] Docs and plan status updated.
- [ ] Failures reported honestly, with their output.

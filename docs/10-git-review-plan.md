# 10. Git Review — Plan

A DevPilot module for reviewing branches **by date**: compare a base branch at one date with a feature branch at another, show **only the branch owner's own changes** (or everything), comment line by line, track fixes, decide "Ready for QA / Live", and export a report.

Status: **G1 code done** (2026-12-25) — waiting for: migration, container recreate, `git`-group tests and a browser check (§10.10). Next: G2 Compare.

## 10.1 Goals

| # | Goal |
|---|---|
| 1 | Compare `base` at date X with `head` at date Y (snapshot), or what came into one branch between two dates (range) |
| 2 | **Own changes only** by default; one switch shows **all** changes |
| 3 | Line-by-line comments with status (open → fixed → verified) |
| 4 | Review decision: Ready for QA / Ready for Live / Changes needed |
| 5 | Export the review as Markdown (later PDF / DOCX) |
| 6 | Branch details (commits, authors, first commit) and "who wrote this line" (blame) |
| 7 | **Separate code**: the module can later move to its own project without touching DevPilot code |

## 10.2 The main challenge: "only the owner's changes"

Your example, drawn as Git history:

```text
            1st                      10th                                  20th
dev_master  ──●───────────────────────M1─────●C──────●D──────────────────────M2──
               \                     /        (others' commits)              /
feature         f1────f2────────────┘                                       /
                (merged on 10th)     \                                      /
                                      f3────────S────────f4────────────────┘
                                                ↑
                                   sync merge: dev_master → feature
                                   (brings C and D into feature)
```

Review: **dev_master @ 10th → feature @ 20th**.

| Mode | What it shows | How Git gets it |
|---|---|---|
| **All changes** | f3, C, D, f4 (everything different) | `git diff <dev_master@10> <feature@20>` |
| **Own changes** (default) | f3, f4 only | Walk feature's own line (`--first-parent`) between the dates, skip merge commits (`--no-merges`), keep chosen authors; show each commit's own diff (`commit^1 → commit`) |

Why this works: C and D enter `feature` only through the sync merge **S**. Following only the first parent walks f4 → S → f3 and never steps into C or D. Skipping merge commits drops S itself.

Three filters, each can be switched off in the UI:

1. **First-parent only:** excludes commits that came in through merges
2. **No merge commits:** excludes the sync merges themselves
3. **Author filter:** keeps only the owner's emails (default: the author with most commits on the branch's own line; editable)

**Edge cases the UI will flag, not hide:**
- **Conflict fixes inside a sync merge** are the owner's work too. Shown separately as "Merge fixes" (`git show --remerge-diff S` shows only what the person changed by hand).
- **Fast-forward syncs** (`git pull` without a merge commit) put others' commits on the branch's own line. The author filter (3) still removes them; the UI warns when it detects this.
- **Rebased / squashed commits** get new dates. Dates are commit dates, as in the Meld script (doc 09).

**Showing own changes:** first version shows changes **per file, grouped by commit** (like the "Commits" tab of a pull request). A single combined "net" diff of own commits only needs replaying them on a scratch copy; that comes later (§10.7, G2b).

## 10.3 Keeping the code separate

The backend container only sees `./backend` and the frontend container only sees `./frontend`, so the module lives in one isolated folder inside each app:

```text
DevPilot/
├── backend/
│   ├── modules/GitReview/          # PHP namespace Modules\GitReview\
│   │   ├── src/
│   │   │   ├── Services/Git/       # safe Git runner + parsers (log, diff, blame)
│   │   │   ├── Actions/  Http/  Models/
│   │   │   └── GitReviewServiceProvider.php
│   │   ├── routes/api.php          # all under /api/git-review/v1/...
│   │   ├── database/migrations/    # tables prefixed gr_
│   │   ├── config/git-review.php
│   │   └── tests/
│   └── (DevPilot code — only 2 lines added: autoload entry + provider registration)
└── frontend/
    └── src/
        ├── modules/git-review/     # components, hooks, API client, types
        └── app/(app)/git-review/   # thin route files that only render the module
```

**Rules**
- The module never imports DevPilot code (models, actions, components). It uses only Laravel / Next.js themselves and the logged-in user.
- DevPilot code never imports module internals.
- Own tables (`gr_*`), own config (`GIT_REVIEW_*` env), own route prefix (`/api/git-review/v1`), own tests.
- Moving it out later = copy `backend/modules/GitReview/` and `frontend/src/modules/git-review/` into a new project, register the provider, add a login.

## 10.4 How the backend reads repositories

- **Read-only access:** the backend container sees repositories through a read-only mount (for example `/var/www/html` → `/repos`, set by `GIT_REVIEW_REPOS_ROOT`). The tool can't change your code, branches or working copies.
- **Only read commands:** `rev-list`, `log`, `diff`, `show`, `blame`, `for-each-ref`. No checkout, fetch, merge or push.
- **Safe execution:** Git runs through Laravel's `Process` with argument arrays (never a shell string), a timeout, and an output size limit. Branch names are checked with `git check-ref-format`, dates must be `YYYY-MM-DD`, and repo paths must sit under the allowed root.
- **Fresh data:** the tool sees what's fetched in that folder. Run `git fetch` there for the latest. Tool-managed mirror clones (auto-fetch) come later (G6).
- Git is already installed in the backend image.

## 10.5 Data model (first version)

| Table | Holds |
|---|---|
| `gr_repositories` | Name, path under the repos root, default base branch |
| `gr_reviews` | Repo, base branch + date, head branch + date, mode (snapshot / range), own/all, owner emails, **the resolved commit hashes (frozen)**, status, decision |
| `gr_review_commits` | The commits included in the review (hash, author, date, message), so the list never changes later |
| `gr_comments` | Review, file path, side (old/new), line, commit hash, text, status (open / fixed / won't fix / verified), author |
| `gr_comment_replies` | Thread replies ("fixed in abc123") |
| `gr_status_events` | Who changed which status, when (audit trail for the report) |

Hashes are frozen when a review is created, so comments always point at the same code even after the branches move.

## 10.6 Screens

1. **Repositories:** add a repo (pick a folder under the root), list branches
2. **New review:** base branch + date, head branch + date, mode, "Own changes / All", author picker with a live commit count
3. **Review page:** left = files (A/M/D) and commits; right = side-by-side diff; click a line to comment
4. **Review summary:** comments by status, decision (Ready for QA / Ready for Live / Changes needed), export
5. **Branch details:** first commit, authors, commits by date, merges in and out
6. **Blame:** file + line → who wrote it, when, in which commit

## 10.7 Phases

| Phase | Delivers | Done when |
|---|---|---|
| **G1 Foundation** | Module skeleton (§10.3), safe Git runner, repo registry, branch list | A repo is added and its branches are listed; runner tests (bad refs, bad dates, path escape, timeout) pass |
| **G2 Compare** | Snapshot + range compare, own/all filters, commit list, file list, side-by-side diff | Your 1st/10th/20th scenario shows f3 + f4 in "Own" and f3 + C + D + f4 in "All" (tested on a fixture repo built in the tests) |
| G2b Net own diff | One combined diff of own commits only | Matches the per-commit view on the fixture repo |
| **G3 Reviews & comments** | Save review, line comments, threads, statuses, history | A comment survives branch updates and keeps its line |
| **G4 Decision & export** | QA/Live decision, checklist, Markdown export (PDF/DOCX after library approval) | Exported report lists every comment with its final status |
| G5 Branch details & blame | §10.6 screens 5 and 6 | Blame matches `git blame` on the fixture repo |
| G6 Team & hosting | Roles, notifications, mirror clones, GitHub/GitLab API (push times, PRs) | Decided later |

## 10.8 Libraries

- Backend: none new (Laravel `Process`, Git CLI).
- Frontend: the side-by-side diff view is **hand-written** (decided 2026-12-25). Syntax highlighting is optional, later.
- PDF / DOCX export: needs a library; asked for in G4.

## 10.9 Decisions (2026-12-25)

| Question | Decision |
|---|---|
| Separation | Isolated module inside DevPilot (§10.3), uses DevPilot login (D-017) |
| Repositories | On this PC, read-only mount; run `git fetch` in the repo for fresh data |
| Diff view | Hand-written, no library |

## 10.10 G1 — what was built

| Part | Where |
|---|---|
| Safe Git runner (allow-list of read-only subcommands, argument arrays, `GIT_OPTIONAL_LOCKS=0`, timeout, output limit) | `backend/modules/GitReview/src/Services/Git/GitRunner.php` |
| Git audit log: one line per Git command (user, repo, arguments, result, exit code, time). Output is never logged. Kept 30 days | `backend/storage/logs/git-review-YYYY-MM-DD.log` (settings `git-review.log`) |
| Repo path safety (inside the root only, symlinks checked) and folder discovery | `.../src/Services/Git/RepoPath.php` |
| Branch name check (git-check-ref-format rules, no leading `-`) | `.../src/Services/Git/RefName.php` |
| Branch list (local + remote, newest first) | `.../src/Services/Git/BranchLister.php` |
| Table `gr_repositories` | `.../database/migrations/` |
| API: `GET/POST /repositories`, `GET /repositories/available`, `DELETE /repositories/{id}`, `GET /repositories/{id}/branches` | `.../routes/api.php` (prefix `/api/git-review/v1`, login required) |
| UI: add a repository, list branches with filter | `frontend/src/modules/git-review/`, page `/git-review` |
| Read-only mount `/var/www/html` → `/repos` | `compose.yaml` (`GIT_REVIEW_REPOS_HOST_ROOT`) |

DevPilot files touched: `backend/composer.json` (autoload), `backend/bootstrap/providers.php`, `backend/phpunit.xml` (test suite), `frontend/src/components/AppShell.tsx` (menu link), `compose.yaml`, env examples.

**Tests:** `php artisan test --testsuite=GitReview`. Tests that build a throwaway Git repo are in the `git` group (`--group=git`).


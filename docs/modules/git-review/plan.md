# 10. Git Review — Plan

A DevPilot module for reviewing branches **by date**: compare a base branch at one date with a feature branch at another, show **only the branch owner's own changes** (or everything), comment line by line, track fixes, decide "Ready for QA / Live", and export a report.

Status: **G1 done. G2 code done** (2026-12-26), including Feature work, the Logs tab and the UI pieces: waiting for the `git`-group tests and a browser check (§10.11). G2c Tracking code done (2026-12-26, §10.12): waiting for the `git`-group tests and a browser check. Next: G3 Reviews & comments.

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
│   │   │   ├── Constants/          # GitCommands: allow-list of Git subcommands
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
| **G2c Tracking** | Search history by person, file/folder, code text and message, on one branch or all; "who wrote this code" (blame + line history) | `TrackingTest` (`git` group) matches the fixture repo |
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
| Safe Git runner (allow-list of read-only subcommands, argument arrays, `GIT_OPTIONAL_LOCKS=0`, timeout, output limit) | `backend/modules/GitReview/src/Services/Git/GitRunner.php`; the allow-list itself is in `src/Constants/GitCommands.php` |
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

## 10.11 G2 — what was built

**Screen:** Git Review → pick a repo → **Compare** tab.

| Part | Where |
|---|---|
| Commit at a date, common ancestor, commit check | `backend/modules/GitReview/src/Services/Git/CommitResolver.php` |
| Commit lists, changed files, one file's diff | `.../src/Services/Git/HistoryReader.php` |
| Parsers for Git output (pure, unit-tested) | `.../src/Services/Git/GitOutput.php` |
| Compare logic: snapshot / range, own / all, authors, warnings | `.../src/Services/Compare/CompareService.php` |
| API | `GET /repositories/{id}/compare`, `GET /repositories/{id}/diff` (`CompareController`) |
| UI: compare form, author picker, commit/file lists, side-by-side diff | `frontend/src/modules/git-review/components/ComparePanel.tsx`, `DiffView.tsx` |
| **Logs tab** (developer tracking): every Git command from the audit log, newest first; filters (day, result, this repo), search, live refresh every 3 s, click a row for the full command and Git error. API `GET /logs?date=&repository=`. On only when `GIT_REVIEW_LOG_VIEWER` is true (default: `APP_ENV=local`), else 404 | `.../src/Services/Logs/GitLogReader.php`, `LogController`; `frontend/.../components/LogsPanel.tsx` |
| UI pieces (no library): searchable dropdown, calendar date picker, draggable panel sizes (remembered in the browser; double-click a handle to reset) | `frontend/src/modules/git-review/components/ui/` (`Combobox`, `DatePicker`, `Resizable`, `usePersistentNumber`) |

**How a compare is worked out**

| Mode | Before | After | Commits | "All" files |
|---|---|---|---|---|
| Snapshot | base branch at end of base date | feature branch at end of feature date | `before..after` | diff from their **common ancestor** to *after* (like a pull request) |
| Range | the branch at end of the day **before** *from* (empty if it didn't exist) | the branch at end of *to* | `before..after` | diff *before* → *after* |

- Dates are read in `GIT_REVIEW_TIMEZONE` (default `Asia/Kolkata`) and use the **commit date** on the branch's first-parent line.
- **Feature work** (default; branch vs branch only): every commit written for the feature branch from the start of *From date* to the end of *To date*, **by anyone** working on it. Walk the feature's first-parent line from its tip: a normal commit counts; a merge of the base branch into the feature (its other parent is on the base branch's own line, or its message names the base branch) is a **sync** and is skipped with all it brought; any other merge (a teammate's `git pull` of the same branch) is followed. Merges on the base line whose message names the feature (the feature merged into `dev_master` earlier, then continued) are followed too. Authors are an optional filter (default: all). Logic: `Services/Compare/FeatureWork.php` (unit-tested without Git). Known limit: a feature merged into the base by fast-forward (no merge commit) can't be told apart.
- **Own**: first-parent + no merges (both can be switched off) + authors. Default author = the one with most commits on that line. Each commit's files and diffs are shown against its first parent.
- **All**: every commit in the range and one combined file list.

**API: `GET /compare`**

```text
snapshot: mode=snapshot&base_ref=refs/heads/dev_master&base_date=2026-12-10&head_ref=refs/heads/feature&head_date=2026-12-20
range:    mode=range&ref=refs/heads/dev_master&from=2026-12-13&to=2026-12-14
optional: scope=feature|own|all (feature: snapshot only)  first_parent=1|0  no_merges=1|0  authors[]=asha@x.test
```

Response `data`: `mode`, `scope`, `base` / `head` (commit: `sha`, `parents`, `author`, `email`, `committed_at`, `subject`; `base` is null when a range starts before the branch existed), `diff_from`, `filters`, `authors` (`email`, `name`, `commits`), `commits` (+ `is_merge`, `files`, `diff_from`), `files` (`path`, `status` A/M/D/T, `additions`, `deletions`, `binary`), `warnings`.

**API: `GET /diff?from=<sha>&to=<sha>&path=<file>`** returns `binary`, `truncated`, and `hunks` (each with `header` and `lines`: `type` context/add/del, `old`, `new`, `text`).

Errors: `REF_NOT_FOUND`, `NO_COMMIT_AT_DATE`, `NO_COMMON_HISTORY`, `COMMIT_NOT_FOUND` (all 422), plus the G1 Git errors.

**Safety added:** diffs always run with `--no-ext-diff --no-textconv` (a repo's own config can't start a program); file paths are matched literally (`:(literal)`); only full 40-character hashes and `refs/heads/` / `refs/remotes/` branches are accepted. `merge-base` added to the read-only allow-list.

**Known limits (later phases)**
- Renamed files show as delete + add (renames detection off).
- Conflict fixes made inside a sync merge are not shown; the UI warns when there are merges (planned with G2b).
- Up to 500 commits per compare (`GIT_REVIEW_MAX_COMMITS`), 20,000 lines per file diff (`GIT_REVIEW_MAX_DIFF_LINES`).
- Nothing is saved yet; saving a review comes in G3.

**Tests:** `GitOutputTest` (parsers), `CompareValidationTest` (bad input refused before Git runs), and `CompareTest` (`git` group): the 1st/10th/20th scenario gives **f4, f3** in Own and **f3, C, D, S, f4** in All.

## 10.12 G2c Tracking — what was built

A **Tracking** tab per repository. Nothing is saved. Two kinds of search:

**1. Search history.** Filters (all optional, combined with AND): person (name or email, substring, any case), file or folder, code text added or removed (exact), commit message text, period (10 days, this month, 3/6/12 months or custom), one branch or **all branches** (`--branches --remotes`), include merge commits. Answer: commits with their files and diffs, plus totals and a summary by person and by file (click one to narrow the search).

| Need | Filters | Git |
|---|---|---|
| What did A do in the last 10 days? | Person = A, Last 10 days | `log --author=A --fixed-strings --since --until --branches --remotes` |
| How did this file change this month? | File = path, This month | `log … -- ':(literal)path'` |
| Who added or removed `sendOtp(`? | Code text | `log -S'sendOtp(' …` (exact, case-sensitive) |
| Commits about registration | Message | `log --grep=registration --fixed-strings -i` |

**2. Who wrote this code?** Branch + file (optional) + pasted snippet + period. Without a file only the last step runs, over the whole branch:
- the snippet is found in the file now, ignoring indentation and blank lines (`SnippetFinder`); if the whole block is not there, its longest line is used (marked partial);
- `git blame --porcelain -w --since` on those lines: who last changed each line; lines older than the period are marked "older than period";
- `git log -L start,end:path`: every commit in the period that changed those lines, with the diff of those lines;
- `git log -S'<longest line>' --name-status [-- path]`: commits that added or removed that line, each with the files where it happened; this also finds code that is deleted now.

**API** (`/api/git-review/v1/repositories/{id}/tracking/…`):

```
GET  commits  ?since&until (Y-m-d, required) &ref &author &path &text &message &merges
GET  authors  ?since&until&ref            people with commits in the period (picker)
GET  files    ?ref (required)             files and folders on a branch (picker, up to 100,000)
POST code     {ref, path (optional), snippet (≤200 lines), since, until}
```

**Safety:** every value reaches Git as a literal (`--fixed-strings`, `-S` without regex, `:(literal)` paths); paths may not start with `-` or `/` or contain `..`; text fields refuse control characters; branches must be full refs that exist. Searching all branches over a long period can hit the 20 s Git timeout (`GIT_TIMEOUT`): narrow the period or filters.

**Known limits:** at most 500 commits listed; blame and line history cover the first 5 places of the snippet (history: the first place only); a commit's branch name is not shown.

| Part | Where |
|---|---|
| Search, pickers, who-wrote | `backend/modules/GitReview/src/Services/Tracking/TrackingService.php` |
| Finding a snippet in a file | `.../src/Services/Tracking/SnippetFinder.php` |
| Blame parser | `.../src/Services/Git/GitOutput.php` (`blame`) |
| Requests, controller, routes | `TrackRequest`, `TrackCodeRequest`, `TrackFilesRequest`, `TrackingController`, `routes/api.php` |
| UI | `frontend/src/modules/git-review/components/TrackingPanel.tsx` |

**Tests:** `SnippetFinderTest`, `GitOutputTest` (blame), `TrackingValidationTest` (bad input refused before Git runs), `TrackingTest` (`git` group: person, branch, file, folder, code text, pickers, who-wrote).

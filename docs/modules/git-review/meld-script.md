# 9. Git Compare with Meld (by date)

Compares two branches, each **as it was at the end of a chosen date**, side by side in [Meld](https://meldmerge.org/). This is the quick version of the planned DevPilot "Git Review" module.

Script: [`scripts/git-compare-meld.sh`](../../../scripts/git-compare-meld.sh)

## Use

```bash
/var/www/html/DevPilot/scripts/git-compare-meld.sh <repo-path> <branch-1> <date-1> <branch-2> <date-2>
```

Example: `dev-master` on 10 Dec vs `feature/login` on 20 Dec:

```bash
/var/www/html/DevPilot/scripts/git-compare-meld.sh /var/www/html/Marketplace dev-master 2026-12-10 feature/login 2026-12-20
```

It prints the commit picked for each side (hash, date, author, message) and a short summary, then opens Meld with **only the changed files**. Left = branch 1, right = branch 2.

## Range mode: what came into one branch between two dates

```bash
/var/www/html/DevPilot/scripts/git-compare-meld.sh --range <repo-path> <branch> <from-date> <to-date>
```

Example: everything that came into `dev-master` on 24 Dec (00:00 to 23:59):

```bash
/var/www/html/DevPilot/scripts/git-compare-meld.sh --range /var/www/html/Marketplace dev-master 2026-12-24 2026-12-24
```

It lists the commits in the range (time, author, message, changed files), then opens Meld: left = the branch just before `from-date` began, right = the branch at the end of `to-date`. A feature merged in that range shows as one merge commit, with all its code in Meld.

## How it picks the commit

For each branch it takes the **last commit made on or before 23:59:59 of that date**, following only the branch's own history (`--first-parent`). Commits that came in through a merge don't decide the pick.

## Notes

- **Read-only:** the script never checks out, fetches or writes anything in the repository.
- **Remote-only branches** (`origin/<name>`) are found too. If a branch is missing, run `git fetch` in that repository first.
- **Needs:** `git` and `meld` (`sudo apt install meld`).
- **Dates are commit times** in this PC's timezone. A commit made on the 23rd but pushed on the 24th counts as the 23rd.

## Errors

| Message | Meaning |
|---|---|
| `branch '…' not found` | Wrong name, or not fetched yet |
| `no commit on … on or before …` | The branch has no commits that early |
| `date must be YYYY-MM-DD` / `not a real date` | Fix the date format |
| `No differences between these two points.` | Both sides have identical code; Meld does not open |

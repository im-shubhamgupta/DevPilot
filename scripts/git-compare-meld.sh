#!/usr/bin/env bash
# Compare branches by date in Meld. Two modes:
#
# 1. Two branches, each as it was at the end of a chosen date:
#   scripts/git-compare-meld.sh <repo-path> <branch-1> <date-1> <branch-2> <date-2>
#   e.g. scripts/git-compare-meld.sh /var/www/html/Marketplace dev-master 2026-12-10 feature/login 2026-12-20
#
# 2. --range: what came into one branch from the start of <from> to the end of <to>
#    (lists the commits, then shows all their changes together in Meld):
#   scripts/git-compare-meld.sh --range <repo-path> <branch> <from-date> <to-date>
#   e.g. scripts/git-compare-meld.sh --range /var/www/html/Marketplace dev-master 2026-12-24 2026-12-24
#
# Dates are YYYY-MM-DD and include the whole day (up to 23:59:59).
# Only the branch's own history is used (--first-parent), so commits that arrived
# through a merge do not decide which commit is picked.
# Nothing in the repository is changed: no checkout, no fetch, no files written.
#
# Exit codes: 0 = Meld opened (or nothing differs), 1 = bad input or no commit found.

#Sample Commands


# Sample Commands
# Compare two branches at specific dates
# scripts/git-compare-meld.sh /var/www/html/Marketplace dev_master 2026-12-10 feature/login 2026-12-20

# Compare a branch's changes over a date range
# scripts/git-compare-meld.sh --range /var/www/html/Marketplace dev_master 2026-12-24 2026-12-24

set -euo pipefail

die() { echo "Error: $*" >&2; exit 1; }

mode=compare
if [ "${1:-}" = "--range" ]; then
  mode=range; shift
  [ "$#" -eq 4 ] || die "need: --range <repo-path> <branch> <from-date> <to-date>"
else
  [ "$#" -eq 5 ] || die "need 5 arguments: <repo-path> <branch-1> <date-1> <branch-2> <date-2>"
fi

repo=$1
command -v git  >/dev/null || die "git is not installed"
command -v meld >/dev/null || die "meld is not installed (sudo apt install meld)"
git -C "$repo" rev-parse --git-dir >/dev/null 2>&1 || die "'$repo' is not a git repository"

# Prints the full name of a local or origin/ branch, or fails.
resolve_branch() {
  local name=$1
  git check-ref-format --branch "$name" >/dev/null 2>&1 || die "invalid branch name: $name"
  if git -C "$repo" rev-parse --verify --quiet "refs/heads/$name" >/dev/null; then
    echo "refs/heads/$name"
  elif git -C "$repo" rev-parse --verify --quiet "refs/remotes/origin/$name" >/dev/null; then
    echo "refs/remotes/origin/$name"
  else
    die "branch '$name' not found locally or on origin (run 'git fetch' in the repo first)"
  fi
}

check_date() {
  [[ $1 =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}$ ]] || die "date must be YYYY-MM-DD, got: $1"
  date -d "$1" >/dev/null 2>&1 || die "not a real date: $1"
}

# Prints the last commit on <ref> made on or before the end of <date>, or fails.
commit_at() {
  local ref=$1 day=$2 sha
  check_date "$day"
  sha=$(git -C "$repo" rev-list -1 --first-parent --before="$day 23:59:59" "$ref" --)
  [ -n "$sha" ] || die "no commit on ${ref#refs/*/} on or before $day"
  echo "$sha"
}

show() {
  git --no-pager -C "$repo" log -1 --format="  %h  %cd  %an  %s" --date=format:'%Y-%m-%d %H:%M' "$1"
}

if [ "$mode" = range ]; then
  ref=$(resolve_branch "$2"); from=$3; to=$4
  check_date "$from"
  end=$(commit_at "$ref" "$to")
  # Last commit before <from> began; if the branch has none, start from an empty tree.
  start=$(git -C "$repo" rev-list -1 --first-parent --before="$from 00:00:00" "$ref" --)
  [ -n "$start" ] || start=$(git -C "$repo" hash-object -t tree /dev/null)

  echo "Commits on $2 from $from 00:00 to $to 23:59:"
  # --no-pager: print the list and go straight on to Meld (no `less` waiting for q).
  # %cd = commit date, the same date the range filter uses.
  git --no-pager -C "$repo" log --first-parent --since="$from 00:00:00" --until="$to 23:59:59" \
    --date=format:'%Y-%m-%d %H:%M' --format="  %h  %cd  %an  %s" --name-status "$ref" --
  echo

  if git -C "$repo" diff --quiet "$start" "$end"; then
    echo "No changes in this range."
    exit 0
  fi

  git -C "$repo" diff --shortstat "$start" "$end"
  echo "Opening Meld: left = before $from, right = end of $to..."
  git -C "$repo" difftool --dir-diff --no-symlinks --no-prompt --tool=meld "$start" "$end"
  exit 0
fi

ref1=$(resolve_branch "$2"); ref2=$(resolve_branch "$4")
sha1=$(commit_at "$ref1" "$3"); sha2=$(commit_at "$ref2" "$5")

echo "Left  : $2 as of $3"; show "$sha1"
echo "Right : $4 as of $5"; show "$sha2"
echo

if git -C "$repo" diff --quiet "$sha1" "$sha2"; then
  echo "No differences between these two points."
  exit 0
fi

git -C "$repo" diff --shortstat "$sha1" "$sha2"
echo "Opening Meld (only changed files are shown)..."
git -C "$repo" difftool --dir-diff --no-symlinks --no-prompt --tool=meld "$sha1" "$sha2"

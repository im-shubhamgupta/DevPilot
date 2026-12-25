#!/usr/bin/env bash
# Compare two branches, each as it was at the end of a chosen date, in Meld.
#
# Usage:
#   scripts/git-compare-meld.sh <repo-path> <branch-1> <date-1> <branch-2> <date-2>
# Example:
#   scripts/git-compare-meld.sh /var/www/html/Marketplace dev-master 2026-12-10 feature/login 2026-12-20
#
# Dates are YYYY-MM-DD and include the whole day (up to 23:59:59).
# Only the branch's own history is used (--first-parent), so commits that arrived
# through a merge do not decide which commit is picked.
# Nothing in the repository is changed: no checkout, no fetch, no files written.
#
# Exit codes: 0 = Meld opened (or nothing differs), 1 = bad input or no commit found.s

set -euo pipefail

die() { echo "Error: $*" >&2; exit 1; }

[ "$#" -eq 5 ] || die "need 5 arguments: <repo-path> <branch-1> <date-1> <branch-2> <date-2>"

repo=$1
command -v git  >/dev/null || die "git is not installed"
command -v meld >/dev/null || die "meld is not installed (sudo apt install meld)"
git -C "$repo" rev-parse --git-dir >/dev/null 2>&1 || die "'$repo' is not a git repository"

# Prints the full name of a local or origin/ branch, or fails.
resolve_branch() {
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

# Prints the last commit on <ref> made on or before the end of <date>, or fails.
commit_at() {
  local ref=$1 day=$2 sha
  [[ $day =~ ^[0-9]{4}-[0-9]{2}-[0-9]{2}$ ]] || die "date must be YYYY-MM-DD, got: $day"
  date -d "$day" >/dev/null 2>&1 || die "not a real date: $day"
  sha=$(git -C "$repo" rev-list -1 --first-parent --before="$day 23:59:59" "$ref" --)
  [ -n "$sha" ] || die "no commit on ${ref#refs/*/} on or before $day"
  echo "$sha"
}

show() {
  git -C "$repo" log -1 --format="  %h  %ad  %an  %s" --date=format:'%Y-%m-%d %H:%M' "$1"
}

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
git -C "$repo" difftool --dir-diff --no-prompt --tool=meld "$sha1" "$sha2"

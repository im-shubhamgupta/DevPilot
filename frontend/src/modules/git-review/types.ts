/** A repository registered for review (path is relative to the repos folder). */
export type Repository = {
  id: number;
  name: string;
  path: string;
  default_base_branch: string | null;
  created_at: string;
};

/** A local or remote-tracking branch with its last commit. */
export type Branch = {
  name: string;
  ref: string;
  type: "local" | "remote";
  sha: string;
  /** Commit date, ISO 8601. */
  last_commit_at: string;
  author: string;
  subject: string;
};

export type Available = { data: string[]; meta: { root_available: boolean } };

/** A file changed in a compare or a commit. Status: A added, M modified, D deleted, T type changed. */
export type ChangedFile = {
  path: string;
  status: string;
  additions: number;
  deletions: number;
  binary: boolean;
};

/** A commit as returned by the compare API. `diff_from` is the "before" side for this commit's diffs. */
export type CompareCommit = {
  sha: string;
  parents: string[];
  author: string;
  email: string;
  committed_at: string;
  subject: string;
  is_merge: boolean;
  files: ChangedFile[];
  diff_from?: string;
};

export type CompareMode = "snapshot" | "range";
/** feature: everything written for the feature branch (snapshot only); own: owner's commits on the branch line; all: every change. */
export type CompareScope = "feature" | "own" | "all";

/** Query sent to /compare. Snapshot uses base/head fields; range uses ref/from/to. */
export type CompareQuery = {
  mode: CompareMode;
  scope: CompareScope;
  base_ref?: string;
  base_date?: string;
  head_ref?: string;
  head_date?: string;
  ref?: string;
  from?: string;
  to?: string;
  first_parent: boolean;
  no_merges: boolean;
  /** Omit to let the backend pick the main author. */
  authors?: string[];
};

export type CompareResult = {
  mode: CompareMode;
  scope: CompareScope;
  /** null in range mode when the branch did not exist before the first day. */
  base: Omit<CompareCommit, "files" | "is_merge"> | null;
  head: Omit<CompareCommit, "files" | "is_merge">;
  /** "Before" side for file diffs in "all" scope. */
  diff_from: string;
  filters: { first_parent: boolean; no_merges: boolean; authors: string[] };
  authors: { email: string; name: string; commits: number }[];
  commits: CompareCommit[];
  files: ChangedFile[];
  warnings: string[];
};

export type DiffLine = { type: "context" | "add" | "del"; old: number | null; new: number | null; text: string };

export type FileDiff = {
  path: string;
  from: string;
  to: string;
  binary: boolean;
  truncated: boolean;
  hunks: { header: string; lines: DiffLine[] }[];
};

/** One Git command from the audit log. `result`: ok, failed, timeout, refused or output_too_large. */
export type GitLogEntry = {
  /** ISO 8601. */
  time: string;
  level: string;
  result: string;
  /** Absolute repository path as the backend sees it (e.g. /repos/Marketplace). */
  repo: string;
  /** Git subcommand and its arguments, exactly as run. */
  args: string[];
  user_id: number | string | null;
  duration_ms: number;
  exit_code: number | null;
  output_bytes: number | null;
  error: string | null;
};

export type GitLogPage = {
  data: GitLogEntry[];
  meta: { date: string; dates: string[]; truncated: boolean };
};

/** Tracking search filters. No `ref` = all branches. Dates are YYYY-MM-DD. */
export type TrackQuery = {
  ref?: string;
  since: string;
  until: string;
  author?: string;
  path?: string;
  /** Code text added or removed (exact). */
  text?: string;
  message?: string;
  merges?: boolean;
};

export type TrackAuthor = { name: string; email: string; commits: number; additions: number; deletions: number };

export type TrackFile = { path: string; commits: number; additions: number; deletions: number; last_changed_at: string; authors: string[] };

export type TrackResult = {
  commits: CompareCommit[];
  authors: TrackAuthor[];
  files: TrackFile[];
  totals: { commits: number; files: number; additions: number; deletions: number };
  truncated: boolean;
};

export type RepoFiles = { files: string[]; folders: string[]; truncated: boolean };

/** One line of `git blame`. `boundary`: not changed in the period (older). */
export type BlameLine = {
  number: number;
  text: string;
  sha: string;
  author: string;
  email: string;
  authored_at: string | null;
  summary: string;
  boundary: boolean;
};

export type CodeCommit = Omit<CompareCommit, "files" | "is_merge" | "diff_from">;

export type CodeResult = {
  ref: string;
  /** null = no file chosen: only the whole-branch search (pickaxe) ran. */
  path: string | null;
  file_exists: boolean;
  /** True when the whole snippet was not found and only its longest line matched. */
  partial: boolean;
  match_count: number;
  matches: { start: number; end: number; lines: BlameLine[]; authors: { name: string; email: string; lines: number; older: boolean }[] }[];
  /** Commits that changed the first match's lines (git log -L), with the diff of those lines. */
  history: (CodeCommit & { diff: string[]; diff_truncated: boolean })[];
  /** Commits that added or removed the snippet's longest line (git log -S), with the files where it happened. */
  pickaxe: { text: string; commits: (CodeCommit & { files: string[] })[] };
};

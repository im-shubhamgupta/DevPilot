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

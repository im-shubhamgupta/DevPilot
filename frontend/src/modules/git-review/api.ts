import { gitReviewApi } from "./lib/api";
import type { Available, Branch, CodeResult, CompareQuery, CompareResult, FileDiff, GitLogPage, RepoFiles, Repository, TrackQuery, TrackResult } from "./types";

export const repositoriesApi = {
  list: (signal?: AbortSignal) =>
    gitReviewApi<{ data: Repository[] }>("/repositories", { signal }).then((r) => r.data),

  available: (signal?: AbortSignal) => gitReviewApi<Available>("/repositories/available", { signal }),

  add: (path: string, defaultBaseBranch: string) =>
    gitReviewApi<{ data: Repository }>("/repositories", {
      method: "POST",
      body: { path, default_base_branch: defaultBaseBranch.trim() || null },
    }).then((r) => r.data),

  remove: (id: number) => gitReviewApi<void>(`/repositories/${id}`, { method: "DELETE" }),

  branches: (id: number, signal?: AbortSignal) =>
    gitReviewApi<{ data: Branch[] }>(`/repositories/${id}/branches`, { signal }).then((r) => r.data),
};

/** Build a query string; arrays become key[]=a&key[]=b, booleans 1/0. */
function toQuery(params: Record<string, string | boolean | string[] | undefined>): string {
  const q = new URLSearchParams();
  for (const [key, value] of Object.entries(params)) {
    if (value === undefined) continue;
    if (Array.isArray(value)) value.forEach((v) => q.append(`${key}[]`, v));
    else q.append(key, typeof value === "boolean" ? (value ? "1" : "0") : value);
  }
  return q.toString();
}

export const compareApi = {
  compare: (repoId: number, query: CompareQuery, signal?: AbortSignal) =>
    gitReviewApi<{ data: CompareResult }>(`/repositories/${repoId}/compare?${toQuery(query)}`, { signal }).then((r) => r.data),

  diff: (repoId: number, from: string, to: string, path: string, signal?: AbortSignal) =>
    gitReviewApi<{ data: FileDiff }>(`/repositories/${repoId}/diff?${toQuery({ from, to, path })}`, { signal }).then((r) => r.data),
};

export const logsApi = {
  /** Git audit log of one day (default: today on the server), optionally only one repository. */
  list: (date: string | undefined, repositoryId: number | undefined, signal?: AbortSignal) =>
    gitReviewApi<GitLogPage>(`/logs?${toQuery({ date, repository: repositoryId === undefined ? undefined : String(repositoryId) })}`, { signal }),
};

export const trackingApi = {
  commits: (repoId: number, query: TrackQuery, signal?: AbortSignal) =>
    gitReviewApi<{ data: TrackResult }>(`/repositories/${repoId}/tracking/commits?${toQuery(query)}`, { signal }).then((r) => r.data),

  authors: (repoId: number, query: Pick<TrackQuery, "ref" | "since" | "until">, signal?: AbortSignal) =>
    gitReviewApi<{ data: { name: string; email: string; commits: number }[] }>(`/repositories/${repoId}/tracking/authors?${toQuery(query)}`, { signal }).then(
      (r) => r.data,
    ),

  files: (repoId: number, ref: string, signal?: AbortSignal) =>
    gitReviewApi<{ data: RepoFiles }>(`/repositories/${repoId}/tracking/files?${toQuery({ ref })}`, { signal }).then((r) => r.data),

  code: (repoId: number, body: { ref: string; path?: string; snippet: string; since: string; until: string }, signal?: AbortSignal) =>
    gitReviewApi<{ data: CodeResult }>(`/repositories/${repoId}/tracking/code`, { method: "POST", body, signal }).then((r) => r.data),
};

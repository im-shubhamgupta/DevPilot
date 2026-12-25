import { gitReviewApi } from "./lib/api";
import type { Available, Branch, Repository } from "./types";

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

import { api } from "@/lib/api-client";
import type { Note, NoteMeta, SearchResult, TagCount, VaultTree } from "./types";

/** Backend calls for one project's vault. */
export function logbookApi(projectId: number) {
  const base = `/projects/${projectId}/logbook`;

  return {
    tree: () => api<VaultTree>(`${base}/tree`),
    note: (id: number, signal?: AbortSignal) => api<Note>(`${base}/notes/${id}`, { signal }),
    createNote: (path: string, content = "") =>
      api<Note>(`${base}/notes`, { method: "POST", body: { path, content } }),
    /** baseHash = null overwrites changes made elsewhere. */
    saveNote: (id: number, content: string, baseHash: string | null) =>
      api<Note>(`${base}/notes/${id}`, { method: "PUT", body: { content, base_hash: baseHash } }),
    moveNote: (id: number, path: string) =>
      api<Note>(`${base}/notes/${id}/move`, { method: "PATCH", body: { path } }),
    deleteNote: (id: number) => api<void>(`${base}/notes/${id}`, { method: "DELETE" }),
    backlinks: (id: number, signal?: AbortSignal) => api<NoteMeta[]>(`${base}/notes/${id}/backlinks`, { signal }),
    resolve: (target: string) => api<NoteMeta>(`${base}/resolve?target=${encodeURIComponent(target)}`),
    createFolder: (path: string) => api<{ path: string }>(`${base}/folders`, { method: "POST", body: { path } }),
    moveFolder: (from: string, path: string) =>
      api<{ path: string }>(`${base}/folders/move`, { method: "PATCH", body: { from, path } }),
    deleteFolder: (path: string) =>
      api<{ deleted_notes: number }>(`${base}/folders`, { method: "DELETE", body: { path } }),
    search: (query: { q?: string; tag?: string }, signal?: AbortSignal) => {
      const params = new URLSearchParams();
      if (query.q) params.set("q", query.q);
      if (query.tag) params.set("tag", query.tag);
      return api<SearchResult[]>(`${base}/search?${params}`, { signal });
    },
    tags: () => api<TagCount[]>(`${base}/tags`),
  };
}

export type LogbookApi = ReturnType<typeof logbookApi>;

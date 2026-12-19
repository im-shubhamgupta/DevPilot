"use client";

import { useEffect, useState } from "react";
import { errorMessage } from "@/lib/api-client";
import type { LogbookApi } from "../api";
import type { NoteMeta } from "../types";

/** Notes that link to the open note. */
export function BacklinksPanel({ api, noteId, onOpen }: { api: LogbookApi; noteId: number; onOpen: (id: number) => void }) {
  const [state, setState] = useState<{ noteId: number; notes?: NoteMeta[]; error?: string } | null>(null);

  useEffect(() => {
    const controller = new AbortController();
    api
      .backlinks(noteId, controller.signal)
      .then((notes) => setState({ noteId, notes }))
      .catch((e: unknown) => {
        if (!(e instanceof DOMException && e.name === "AbortError")) setState({ noteId, error: errorMessage(e) });
      });
    return () => controller.abort();
  }, [api, noteId]);

  const current = state?.noteId === noteId ? state : null;

  return (
    <section className="p-3">
      <h2 className="mb-2 text-xs font-semibold tracking-wide text-muted uppercase">
        Backlinks{current?.notes ? ` (${current.notes.length})` : ""}
      </h2>
      {!current && <p className="text-sm text-muted">Loading…</p>}
      {current?.error && <p className="text-sm text-red-600">{current.error}</p>}
      {current?.notes?.length === 0 && <p className="text-sm text-muted">No other note links here yet.</p>}
      <ul className="flex flex-col">
        {current?.notes?.map((n) => (
          <li key={n.id}>
            <button type="button" onClick={() => onOpen(n.id)} className="w-full rounded-md px-2 py-1 text-left hover:bg-hover">
              <span className="block truncate text-sm">{n.title}</span>
              <span className="block truncate text-xs text-muted">{n.path}</span>
            </button>
          </li>
        ))}
      </ul>
    </section>
  );
}

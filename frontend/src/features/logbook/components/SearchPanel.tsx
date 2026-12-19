"use client";

import { useEffect, useState } from "react";
import { errorMessage } from "@/lib/api-client";
import { Input } from "@/components/ui/Input";
import type { LogbookApi } from "../api";
import type { SearchResult } from "../types";

const DEBOUNCE_MS = 250;

type Props = {
  api: LogbookApi;
  tag: string | null;
  onClearTag: () => void;
  onOpen: (id: number) => void;
};

/** Full-text search, optionally filtered by a tag. Requests are debounced and stale ones cancelled. */
export function SearchPanel({ api, tag, onClearTag, onOpen }: Props) {
  const [query, setQuery] = useState("");
  const [results, setResults] = useState<SearchResult[] | null>(null);
  const [error, setError] = useState<string | null>(null);

  const q = query.trim();
  const active = q !== "" || tag !== null;

  useEffect(() => {
    if (!active) return;
    const controller = new AbortController();
    const timer = setTimeout(() => {
      api
        .search({ q, tag: tag ?? undefined }, controller.signal)
        .then((r) => {
          setResults(r);
          setError(null);
        })
        .catch((e: unknown) => {
          if (!(e instanceof DOMException && e.name === "AbortError")) setError(errorMessage(e));
        });
    }, DEBOUNCE_MS);

    return () => {
      clearTimeout(timer);
      controller.abort();
    };
  }, [api, q, tag, active]);

  return (
    <div className="flex flex-col gap-2 p-2">
      <Input
        type="search"
        placeholder="Search notes…"
        aria-label="Search notes"
        value={query}
        onChange={(e) => setQuery(e.target.value)}
        autoFocus
      />
      {tag && (
        <button type="button" onClick={onClearTag} className="self-start rounded-full bg-accent/15 px-2 py-0.5 text-xs text-accent">
          #{tag} ×
        </button>
      )}
      {error && <p className="text-sm text-red-600">{error}</p>}
      {active && results && results.length === 0 && <p className="px-1 text-sm text-muted">No matching notes.</p>}
      {active && (
        <ul className="flex flex-col">
          {results?.map((r) => (
            <li key={r.id}>
              <button type="button" onClick={() => onOpen(r.id)} className="w-full rounded-md px-2 py-1.5 text-left hover:bg-hover">
                <span className="block truncate text-sm font-medium">{r.title}</span>
                <span className="block truncate text-xs text-muted">{r.path}</span>
                {r.snippet && <span className="mt-0.5 line-clamp-2 block text-xs text-muted">{r.snippet}</span>}
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}

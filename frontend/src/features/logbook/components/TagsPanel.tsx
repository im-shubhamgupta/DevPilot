"use client";

import { useEffect, useState } from "react";
import { errorMessage } from "@/lib/api-client";
import type { LogbookApi } from "../api";
import type { TagCount } from "../types";

export function TagsPanel({ api, onSelect }: { api: LogbookApi; onSelect: (tag: string) => void }) {
  const [tags, setTags] = useState<TagCount[] | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    api.tags().then(setTags).catch((e: unknown) => setError(errorMessage(e)));
  }, [api]);

  if (error) return <p className="p-3 text-sm text-red-600">{error}</p>;
  if (!tags) return <p className="p-3 text-sm text-muted">Loading…</p>;
  if (tags.length === 0) return <p className="p-3 text-sm text-muted">No tags yet. Write #tag in a note.</p>;

  return (
    <ul className="flex flex-col p-2 text-sm">
      {tags.map((t) => (
        <li key={t.tag}>
          <button type="button" onClick={() => onSelect(t.tag)} className="flex w-full justify-between rounded-md px-2 py-1 hover:bg-hover">
            <span className="truncate text-accent">#{t.tag}</span>
            <span className="text-muted">{t.count}</span>
          </button>
        </li>
      ))}
    </ul>
  );
}

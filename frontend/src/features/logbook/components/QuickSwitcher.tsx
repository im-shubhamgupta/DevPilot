"use client";

import { useMemo, useState, type KeyboardEvent } from "react";
import type { NoteMeta } from "../types";

const MAX_RESULTS = 30;

type Props = {
  notes: NoteMeta[];
  onOpen: (id: number) => void;
  onCreate: (title: string) => void;
  onClose: () => void;
};

/** Ctrl/Cmd+O: jump to a note by title. Filters locally, so it is instant even for large vaults. */
export function QuickSwitcher({ notes, onOpen, onCreate, onClose }: Props) {
  const [query, setQuery] = useState("");
  const [index, setIndex] = useState(0);

  const matches = useMemo(() => {
    const q = query.trim().toLowerCase();
    if (!q) return notes.slice(0, MAX_RESULTS);
    const starts: NoteMeta[] = [];
    const contains: NoteMeta[] = [];
    for (const n of notes) {
      const title = n.title.toLowerCase();
      if (title.startsWith(q)) starts.push(n);
      else if (title.includes(q) || n.path.toLowerCase().includes(q)) contains.push(n);
      if (starts.length >= MAX_RESULTS) break;
    }
    return [...starts, ...contains].slice(0, MAX_RESULTS);
  }, [notes, query]);

  function onKeyDown(event: KeyboardEvent) {
    if (event.key === "Escape") onClose();
    else if (event.key === "ArrowDown") {
      event.preventDefault();
      setIndex((i) => Math.min(i + 1, matches.length - 1));
    } else if (event.key === "ArrowUp") {
      event.preventDefault();
      setIndex((i) => Math.max(i - 1, 0));
    } else if (event.key === "Enter") {
      event.preventDefault();
      const pick = matches[index];
      if (pick) onOpen(pick.id);
      else if (query.trim()) onCreate(query.trim());
    }
  }

  return (
    <div className="fixed inset-0 z-50 flex items-start justify-center bg-black/30 p-4 pt-[12vh]" onMouseDown={onClose}>
      <div
        role="dialog"
        aria-label="Open note"
        className="w-full max-w-lg overflow-hidden rounded-xl border border-line bg-surface shadow-xl"
        onMouseDown={(e) => e.stopPropagation()}
      >
        <input
          autoFocus
          className="w-full border-b border-line bg-transparent px-4 py-3 text-sm outline-none"
          placeholder="Type a note name… (Enter to open or create)"
          value={query}
          onChange={(e) => {
            setQuery(e.target.value);
            setIndex(0);
          }}
          onKeyDown={onKeyDown}
        />
        <ul className="max-h-80 overflow-auto py-1 text-sm">
          {matches.map((n, i) => (
            <li key={n.id}>
              <button
                type="button"
                onMouseEnter={() => setIndex(i)}
                onClick={() => onOpen(n.id)}
                className={`flex w-full flex-col px-4 py-1.5 text-left ${i === index ? "bg-hover" : ""}`}
              >
                <span className="truncate">{n.title}</span>
                <span className="truncate text-xs text-muted">{n.path}</span>
              </button>
            </li>
          ))}
          {matches.length === 0 && query.trim() && (
            <li className="px-4 py-2 text-muted">Press Enter to create “{query.trim()}”.</li>
          )}
        </ul>
      </div>
    </div>
  );
}

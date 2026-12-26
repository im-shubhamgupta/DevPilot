"use client";

import { useEffect, useRef, useState, type PointerEvent } from "react";
import { compareApi } from "../api";
import { messageOf } from "../lib/api";
import type { DiffLine, FileDiff } from "../types";
import { usePersistentNumber } from "./ui/usePersistentNumber";

type Row = { kind: "hunk"; header: string } | { kind: "line"; left?: DiffLine; right?: DiffLine };

/** Pair deleted lines with the added lines that replace them, so changes sit side by side. */
function toRows(diff: FileDiff): Row[] {
  const rows: Row[] = [];
  for (const hunk of diff.hunks) {
    rows.push({ kind: "hunk", header: hunk.header });
    let dels: DiffLine[] = [];
    let adds: DiffLine[] = [];
    const flush = () => {
      for (let i = 0; i < Math.max(dels.length, adds.length); i++) rows.push({ kind: "line", left: dels[i], right: adds[i] });
      dels = [];
      adds = [];
    };
    for (const line of hunk.lines) {
      if (line.type === "del") dels.push(line);
      else if (line.type === "add") adds.push(line);
      else {
        flush();
        rows.push({ kind: "line", left: line, right: line });
      }
    }
    flush();
  }
  return rows;
}

const cellTone = { del: "bg-red-500/10", add: "bg-green-500/10", context: "" } as const;

function Side({ line, side }: { line?: DiffLine; side: "old" | "new" }) {
  if (!line) {
    return (
      <>
        <td className="w-12 bg-hover/60" />
        <td className="bg-hover/60" />
      </>
    );
  }
  const tone = cellTone[line.type];
  const mark = line.type === "del" ? "-" : line.type === "add" ? "+" : " ";
  return (
    <>
      <td className={`w-12 select-none border-r border-line px-2 text-right align-top text-muted ${tone}`}>{line[side]}</td>
      <td className={`whitespace-pre-wrap break-all px-2 align-top ${tone}`}>
        <span className="select-none text-muted">{mark}</span>
        {line.text}
      </td>
    </>
  );
}

/**
 * Side-by-side diff of one file between two commits (old on the left, new on the right).
 * Remount it (React `key`) to show another file.
 */
export function DiffView({ repoId, from, to, path }: { repoId: number; from: string; to: string; path: string }) {
  const [diff, setDiff] = useState<FileDiff | null>(null);
  const [error, setError] = useState<string | null>(null);
  const [savedSplit, saveSplit] = usePersistentNumber("git-review.diff.split", 50);
  const [dragSplit, setDragSplit] = useState<number | null>(null);
  const box = useRef<HTMLDivElement>(null);
  const split = dragSplit ?? Math.min(85, Math.max(15, savedSplit));

  /** Left text column width in % of the table, from the pointer position (48px = line-number column). */
  function splitAt(event: PointerEvent<HTMLElement>): number {
    const rect = box.current?.getBoundingClientRect();
    if (!rect || rect.width === 0) return split;
    return Math.min(85, Math.max(15, ((event.clientX - rect.left - 48) / rect.width) * 100));
  }

  useEffect(() => {
    const controller = new AbortController();
    compareApi
      .diff(repoId, from, to, path, controller.signal)
      .then(setDiff)
      .catch((e: unknown) => {
        if (!(e instanceof DOMException && e.name === "AbortError")) setError(messageOf(e));
      });
    return () => controller.abort();
  }, [repoId, from, to, path]);

  if (error) return <p className="text-sm text-red-600">{error}</p>;
  if (!diff) return <p className="text-sm text-muted">Loading diff…</p>;
  if (diff.binary) return <p className="text-sm text-muted">Binary file — no text diff.</p>;
  if (diff.hunks.length === 0) return <p className="text-sm text-muted">No text changes in this file.</p>;

  return (
    <div className="flex flex-col gap-2">
      {diff.truncated && <p className="text-sm text-amber-600">This diff is very long; only the first part is shown.</p>}
      <div className="overflow-x-auto rounded-md border border-line">
        <div ref={box} className={`relative min-w-[720px] ${dragSplit !== null ? "cursor-col-resize select-none" : ""}`}>
        <div
          role="separator"
          aria-orientation="vertical"
          aria-label="Resize old and new columns"
          aria-valuenow={Math.round(split)}
          aria-valuemin={15}
          aria-valuemax={85}
          tabIndex={0}
          title="Drag to resize · double-click to reset"
          style={{ left: `calc(3rem + ${split}%)` }}
          onPointerDown={(e) => {
            e.currentTarget.setPointerCapture(e.pointerId);
            setDragSplit(split);
          }}
          onPointerMove={(e) => {
            if (dragSplit !== null) setDragSplit(splitAt(e));
          }}
          onPointerUp={() => {
            if (dragSplit !== null) saveSplit(dragSplit);
            setDragSplit(null);
          }}
          onLostPointerCapture={() => setDragSplit(null)}
          onKeyDown={(e) => {
            if (e.key === "ArrowLeft" || e.key === "ArrowRight") {
              e.preventDefault();
              saveSplit(Math.min(85, Math.max(15, split + (e.key === "ArrowLeft" ? -5 : 5))));
            }
          }}
          onDoubleClick={() => saveSplit(50)}
          className="absolute inset-y-0 z-10 w-2 -translate-x-1/2 cursor-col-resize touch-none outline-none after:absolute after:inset-y-0 after:left-1/2 after:w-px after:bg-line hover:after:w-0.5 hover:after:bg-accent focus-visible:after:bg-accent"
        />
        <table className="w-full table-fixed border-collapse font-mono text-xs leading-5">
          <colgroup>
            <col className="w-12" />
            <col style={{ width: `${split}%` }} />
            <col className="w-12" />
            <col />
          </colgroup>
          <tbody>
            {toRows(diff).map((row, i) =>
              row.kind === "hunk" ? (
                <tr key={i} className="bg-hover text-muted">
                  <td colSpan={4} className="px-2 py-1">
                    @@ {row.header}
                  </td>
                </tr>
              ) : (
                <tr key={i}>
                  <Side line={row.left} side="old" />
                  <Side line={row.right} side="new" />
                </tr>
              ),
            )}
          </tbody>
        </table>
        </div>
      </div>
    </div>
  );
}

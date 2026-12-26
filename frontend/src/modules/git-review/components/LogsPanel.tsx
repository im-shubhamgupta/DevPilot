"use client";

import { Fragment, useEffect, useMemo, useState } from "react";
import { logsApi } from "../api";
import { GitReviewApiError, messageOf } from "../lib/api";
import type { GitLogEntry, GitLogPage, Repository } from "../types";
import { Combobox } from "./ui/Combobox";
import { ResizableHeight } from "./ui/Resizable";

const REFRESH_MS = 3000;

const resultStyle: Record<string, string> = {
  ok: "bg-green-500/15 text-green-600",
  failed: "bg-red-500/15 text-red-600",
  timeout: "bg-amber-500/15 text-amber-600",
  output_too_large: "bg-amber-500/15 text-amber-600",
  refused: "bg-red-500/15 text-red-600",
};

/** Shell-style quoting so the command can be read (and copied) as one line. */
function quote(arg: string): string {
  return /^[\w@%+=:,./-]+$/.test(arg) ? arg : `'${arg.replace(/'/g, `'\\''`)}'`;
}

const command = (e: GitLogEntry) => ["git", ...e.args.map(quote)].join(" ");

/** The full command GitRunner ran, including the safety options it always adds. */
const fullCommand = (e: GitLogEntry) =>
  ["git", "-c", quote(`safe.directory=${e.repo}`), "-c", "core.quotePath=false", "--no-pager", "-C", quote(e.repo), ...e.args.map(quote)].join(" ");

function size(bytes: number | null): string {
  if (bytes === null) return "—";
  if (bytes < 1024) return `${bytes} B`;
  if (bytes < 1024 * 1024) return `${(bytes / 1024).toFixed(1)} KB`;
  return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
}

/** Developer view of every Git command the module ran, newest first, with live refresh. */
export function LogsPanel({ repo }: { repo: Repository }) {
  const [page, setPage] = useState<GitLogPage | null>(null);
  const [date, setDate] = useState<string | undefined>(undefined);
  const [onlyRepo, setOnlyRepo] = useState(true);
  const [result, setResult] = useState("all");
  const [search, setSearch] = useState("");
  const [live, setLive] = useState(true);
  const [tick, setTick] = useState(0);
  /** Entry shown expanded, by its id (time + command), so live refresh does not move it. */
  const [open, setOpen] = useState<string | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!live) return;
    const timer = window.setInterval(() => {
      if (!document.hidden) setTick((n) => n + 1);
    }, REFRESH_MS);
    return () => window.clearInterval(timer);
  }, [live]);

  useEffect(() => {
    const controller = new AbortController();
    logsApi
      .list(date, onlyRepo ? repo.id : undefined, controller.signal)
      .then((res) => {
        setPage(res);
        setError(null);
      })
      .catch((e: unknown) => {
        if (e instanceof DOMException && e.name === "AbortError") return;
        setError(
          e instanceof GitReviewApiError && e.status === 404
            ? "The log viewer is switched off on this server (GIT_REVIEW_LOG_VIEWER)."
            : messageOf(e),
        );
      });
    return () => controller.abort();
  }, [date, onlyRepo, repo.id, tick]);

  const entries = useMemo(() => {
    const words = search.trim().toLowerCase().split(/\s+/).filter(Boolean);
    return (page?.data ?? []).filter(
      (e) => (result === "all" || e.result === result) && words.every((w) => `${command(e)} ${e.repo}`.toLowerCase().includes(w)),
    );
  }, [page, result, search]);

  const dayOptions = useMemo(() => {
    const days = new Set(page?.meta.dates ?? []);
    if (page) days.add(page.meta.date);
    return [...days].sort().reverse().map((d) => ({ value: d, label: d }));
  }, [page]);

  const results = ["all", "ok", "failed", "refused", "timeout", "output_too_large"];

  return (
    <div className="flex flex-col gap-3">
      <p className="text-sm text-muted">
        Every Git command Git Review runs, newest first. Only the command and its result are logged, never the output (your code). Times are in your
        local time.
      </p>

      <div className="grid items-end gap-3 sm:grid-cols-2 lg:grid-cols-[180px_200px_minmax(200px,1fr)_auto]">
        <Combobox label="Day" value={page?.meta.date ?? ""} options={dayOptions} onChange={setDate} placeholder="Day…" emptyText="No log for that day" />
        <Combobox
          label="Result"
          value={result}
          options={results.map((r) => ({ value: r, label: r === "all" ? "All results" : r }))}
          onChange={setResult}
        />
        <label className="flex flex-col gap-1 text-sm">
          <span className="text-muted">Search command</span>
          <input
            value={search}
            onChange={(e) => setSearch(e.target.value)}
            placeholder="e.g. diff profile.php"
            className="rounded-md border border-line bg-surface px-2 py-1.5 text-sm outline-none focus:border-accent"
          />
        </label>
        <div className="flex flex-wrap items-center gap-3 pb-1.5 text-sm">
          <label className="flex items-center gap-1.5">
            <input type="checkbox" checked={onlyRepo} onChange={(e) => setOnlyRepo(e.target.checked)} />
            Only {repo.name}
          </label>
          <label className="flex items-center gap-1.5" title={`Reload every ${REFRESH_MS / 1000} seconds`}>
            <input type="checkbox" checked={live} onChange={(e) => setLive(e.target.checked)} />
            Live
            {live && <span className="h-2 w-2 animate-pulse rounded-full bg-green-500" aria-hidden />}
          </label>
          <button type="button" onClick={() => setTick((n) => n + 1)} className="rounded-md border border-line px-2 py-1 hover:bg-hover">
            Refresh
          </button>
        </div>
      </div>

      {error && <p className="text-sm text-red-600">{error}</p>}
      {!page && !error && <p className="text-sm text-muted">Loading log…</p>}

      {page && (
        <>
          <p className="text-xs text-muted">
            {entries.length} of {page.data.length} command(s)
            {page.meta.truncated ? " · older entries of this day are not shown" : ""}
          </p>
          <ResizableHeight storageKey="git-review.logs.height" label="Resize log table height" initial={560} min={200} max={4000} className="rounded-md border border-line">
            <div className="h-full overflow-auto">
              <table className="w-full min-w-[900px] border-collapse text-sm">
                <thead className="sticky top-0 z-10 bg-surface text-left text-xs text-muted">
                  <tr className="border-b border-line">
                    <th className="px-2 py-2 font-medium">Time</th>
                    <th className="px-2 py-2 font-medium">Result</th>
                    <th className="px-2 py-2 font-medium">Command</th>
                    <th className="px-2 py-2 font-medium">Repo</th>
                    <th className="px-2 py-2 text-right font-medium">Took</th>
                    <th className="px-2 py-2 text-right font-medium">Exit</th>
                    <th className="px-2 py-2 text-right font-medium">Output</th>
                    <th className="px-2 py-2 text-right font-medium">User</th>
                  </tr>
                </thead>
                <tbody>
                  {entries.length === 0 && (
                    <tr>
                      <td colSpan={8} className="px-2 py-6 text-center text-muted">
                        No Git commands for this selection.
                      </td>
                    </tr>
                  )}
                  {entries.map((e, i) => {
                    const id = `${e.time}|${command(e)}|${i}`;
                    const entryId = `${e.time}|${command(e)}`;
                    return (
                    <Fragment key={id}>
                      <tr
                        onClick={() => setOpen(open === entryId ? null : entryId)}
                        aria-expanded={open === entryId}
                        className={`cursor-pointer border-b border-line align-top hover:bg-hover ${open === entryId ? "bg-hover" : ""}`}
                      >
                        <td className="whitespace-nowrap px-2 py-1.5 font-mono text-xs" title={new Date(e.time).toLocaleString()}>
                          {new Date(e.time).toLocaleTimeString()}
                        </td>
                        <td className="px-2 py-1.5">
                          <span className={`rounded px-1.5 py-0.5 text-xs ${resultStyle[e.result] ?? "bg-hover text-muted"}`}>{e.result}</span>
                        </td>
                        <td className="max-w-0 truncate px-2 py-1.5 font-mono text-xs" title={command(e)}>
                          {command(e)}
                        </td>
                        <td className="whitespace-nowrap px-2 py-1.5 text-xs text-muted" title={e.repo}>
                          {e.repo.split("/").pop()}
                        </td>
                        <td className="whitespace-nowrap px-2 py-1.5 text-right text-xs">{e.duration_ms} ms</td>
                        <td className="px-2 py-1.5 text-right text-xs">{e.exit_code ?? "—"}</td>
                        <td className="whitespace-nowrap px-2 py-1.5 text-right text-xs">{size(e.output_bytes)}</td>
                        <td className="px-2 py-1.5 text-right text-xs">{e.user_id ?? "—"}</td>
                      </tr>
                      {open === entryId && (
                        <tr className="border-b border-line bg-hover/40">
                          <td colSpan={8} className="px-3 py-2">
                            <dl className="grid gap-1 text-xs sm:grid-cols-[120px_1fr]">
                              <dt className="text-muted">Full command</dt>
                              <dd className="break-all font-mono">{fullCommand(e)}</dd>
                              <dt className="text-muted">When</dt>
                              <dd>{new Date(e.time).toLocaleString()}</dd>
                              <dt className="text-muted">Repository</dt>
                              <dd className="font-mono">{e.repo}</dd>
                              {e.error && (
                                <>
                                  <dt className="text-muted">Git error</dt>
                                  <dd className="font-mono text-red-600">{e.error}</dd>
                                </>
                              )}
                            </dl>
                          </td>
                        </tr>
                      )}
                    </Fragment>
                    );
                  })}
                </tbody>
              </table>
            </div>
          </ResizableHeight>
        </>
      )}
    </div>
  );
}

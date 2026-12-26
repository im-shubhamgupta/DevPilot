"use client";

import { useEffect, useMemo, useRef, useState, type FormEvent } from "react";
import { repositoriesApi, trackingApi } from "../api";
import { messageOf } from "../lib/api";
import type { Branch, CodeResult, RepoFiles, Repository, TrackQuery, TrackResult } from "../types";
import { CommitFiles, type Selection } from "./ComparePanel";
import { DiffView } from "./DiffView";
import { CommitId } from "./ui/CommitId";
import { Combobox, type ComboOption } from "./ui/Combobox";
import { DatePicker, localIsoDate } from "./ui/DatePicker";
import { ResizableHeight, ResizableSplit } from "./ui/Resizable";

type Period = "10d" | "month" | "3m" | "6m" | "1y" | "custom";

const PERIODS: ComboOption[] = [
  { value: "10d", label: "Last 10 days" },
  { value: "month", label: "This month" },
  { value: "3m", label: "Last 3 months" },
  { value: "6m", label: "Last 6 months" },
  { value: "1y", label: "Last 1 year" },
  { value: "custom", label: "Custom dates…" },
];

const ALL_BRANCHES = "";
const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString() : "—");

function isoDay(d: Date): string {
  return `${d.getFullYear()}-${String(d.getMonth() + 1).padStart(2, "0")}-${String(d.getDate()).padStart(2, "0")}`;
}

/** First and last day (YYYY-MM-DD, local time) of a preset period. */
function periodRange(period: Period, from: string, to: string): { since: string; until: string } {
  const today = new Date();
  const months = (n: number) => new Date(today.getFullYear(), today.getMonth() - n, today.getDate());
  switch (period) {
    case "10d":
      return { since: localIsoDate(10), until: localIsoDate() };
    case "month":
      return { since: isoDay(new Date(today.getFullYear(), today.getMonth(), 1)), until: localIsoDate() };
    case "3m":
      return { since: isoDay(months(3)), until: localIsoDate() };
    case "6m":
      return { since: isoDay(months(6)), until: localIsoDate() };
    case "1y":
      return { since: isoDay(months(12)), until: localIsoDate() };
    default:
      return { since: from, until: to };
  }
}

/**
 * Tracking tab: search history by person, file or folder, code text and commit message, on one branch or all;
 * or paste code to find who wrote it. Read-only.
 */
export function TrackingPanel({ repo }: { repo: Repository }) {
  const [branches, setBranches] = useState<Branch[] | null>(null);
  const [kind, setKind] = useState<"search" | "code">("search");
  const [ref, setRef] = useState(ALL_BRANCHES);
  const [period, setPeriod] = useState<Period>("10d");
  const [from, setFrom] = useState(localIsoDate(30));
  const [to, setTo] = useState(localIsoDate());

  const [author, setAuthor] = useState("");
  const [path, setPath] = useState("");
  const [text, setText] = useState("");
  const [message, setMessage] = useState("");
  const [merges, setMerges] = useState(false);
  const [snippet, setSnippet] = useState("");

  const [authors, setAuthors] = useState<ComboOption[]>([]);
  const [files, setFiles] = useState<RepoFiles | null>(null);
  const [result, setResult] = useState<TrackResult | null>(null);
  const [code, setCode] = useState<CodeResult | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const running = useRef<AbortController | null>(null);

  const { since, until } = periodRange(period, from, to);

  useEffect(() => {
    const controller = new AbortController();
    repositoriesApi
      .branches(repo.id, controller.signal)
      .then(setBranches)
      .catch((e: unknown) => {
        if (!(e instanceof DOMException && e.name === "AbortError")) setError(messageOf(e));
      });
    return () => {
      controller.abort();
      running.current?.abort();
    };
  }, [repo.id]);

  /** The branch used where one is needed (file list, "who wrote this"): the chosen one, else the usual base branch. */
  const mainRef = useMemo(() => {
    if (ref !== ALL_BRANCHES) return ref;
    const local = (branches ?? []).filter((b) => b.type === "local");
    const preferred = [repo.default_base_branch, "dev_master", "develop", "main", "master"];
    return (preferred.map((n) => local.find((b) => b.name === n)).find(Boolean) ?? branches?.[0])?.ref ?? "";
  }, [ref, branches, repo.default_base_branch]);

  useEffect(() => {
    const controller = new AbortController();
    trackingApi
      .authors(repo.id, { ref: ref || undefined, since, until }, controller.signal)
      .then((list) => setAuthors(list.map((a) => ({ value: a.email, label: a.name, hint: `${a.email} · ${a.commits} commit(s)` }))))
      .catch(() => setAuthors([]));
    return () => controller.abort();
  }, [repo.id, ref, since, until]);

  useEffect(() => {
    if (!mainRef) return;
    const controller = new AbortController();
    trackingApi
      .files(repo.id, mainRef, controller.signal)
      .then(setFiles)
      .catch(() => setFiles(null));
    return () => controller.abort();
  }, [repo.id, mainRef]);

  const fileOptions = useMemo<ComboOption[]>(
    () => [
      ...(files?.folders ?? []).map((f) => ({ value: `${f}/`, label: `${f}/`, hint: "folder" })),
      ...(files?.files ?? []).map((f) => ({ value: f, label: f })),
    ],
    [files],
  );

  const branchOptions = useMemo<ComboOption[]>(
    () => [
      ...(kind === "search" ? [{ value: ALL_BRANCHES, label: "All branches", hint: "every local and remote branch" }] : []),
      ...(branches ?? []).map((b) => ({ value: b.ref, label: b.name, hint: `${b.type === "remote" ? "remote · " : ""}${b.author}` })),
    ],
    [branches, kind],
  );

  function start(): AbortController {
    running.current?.abort();
    const controller = new AbortController();
    running.current = controller;
    setBusy(true);
    setError(null);
    return controller;
  }

  function finish(controller: AbortController, e?: unknown) {
    if (e !== undefined && !(e instanceof DOMException && e.name === "AbortError")) setError(messageOf(e));
    if (running.current === controller) setBusy(false);
  }

  /** Run the search; `over` replaces filters (used when clicking an author or a file in the results). */
  function search(over: Partial<TrackQuery> = {}) {
    const controller = start();
    const query: TrackQuery = {
      ref: ref || undefined,
      since,
      until,
      author: author.trim() || undefined,
      path: path.trim() || undefined,
      text: text.trim() || undefined,
      message: message.trim() || undefined,
      merges,
      ...over,
    };
    trackingApi
      .commits(repo.id, query, controller.signal)
      .then((data) => {
        setResult(data);
        finish(controller);
      })
      .catch((e: unknown) => finish(controller, e));
  }

  function findCode() {
    const controller = start();
    trackingApi
      .code(repo.id, { ref: mainRef, path: path.trim().replace(/\/$/, "") || undefined, snippet, since, until }, controller.signal)
      .then((data) => {
        setCode(data);
        finish(controller);
      })
      .catch((e: unknown) => finish(controller, e));
  }

  function submit(event: FormEvent) {
    event.preventDefault();
    if (kind === "search") search();
    else findCode();
  }

  if (!branches) return error ? <p className="text-sm text-red-600">{error}</p> : <p className="text-sm text-muted">Loading branches…</p>;

  const inputClass = "rounded-md border border-line bg-surface px-2 py-1.5 text-sm outline-none focus:border-accent";
  const missing =
    kind === "search"
      ? null
      : mainRef === ""
        ? "Choose a branch"
        : path.trim().endsWith("/")
          ? "Choose a file, not a folder,"
          : snippet.trim() === ""
            ? "Paste the code"
            : null;

  /** Clear every filter and result (branch back to all branches, period back to 10 days). */
  function reset() {
    running.current?.abort();
    setBusy(false);
    setRef(ALL_BRANCHES);
    setPeriod("10d");
    setAuthor("");
    setPath("");
    setText("");
    setMessage("");
    setMerges(false);
    setSnippet("");
    setResult(null);
    setCode(null);
    setError(null);
  }

  return (
    <div className="flex flex-col gap-4">
      <form onSubmit={submit} className="flex flex-col gap-3 rounded-md border border-line p-3">
        <fieldset className="flex flex-wrap items-center gap-4 text-sm">
          <legend className="sr-only">What to track</legend>
          <label className="flex items-center gap-1.5">
            <input type="radio" name="kind" checked={kind === "search"} onChange={() => setKind("search")} />
            Search history (person, file, code text, message)
          </label>
          <label className="flex items-center gap-1.5">
            <input type="radio" name="kind" checked={kind === "code"} onChange={() => setKind("code")} />
            Who wrote this code?
          </label>
        </fieldset>

        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          <Combobox
            label="Branch"
            value={kind === "code" ? mainRef : ref}
            options={branchOptions}
            onChange={setRef}
            clearable={kind === "search"}
            placeholder="Search branch…"
            emptyText="No branch matches"
          />
          <Combobox label="Period" value={period} options={PERIODS} onChange={(v) => setPeriod(v as Period)} />
          {period === "custom" ? (
            <>
              <DatePicker label="From" value={from} onChange={setFrom} hint="start of day" />
              <DatePicker label="To" value={to} onChange={setTo} hint="end of day" />
            </>
          ) : (
            <p className="self-end pb-2 text-xs text-muted lg:col-span-2">
              {since} → {until}
            </p>
          )}
        </div>

        <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          {kind === "search" && (
            <Combobox
              label="Person (name or email)"
              value={author}
              options={authors}
              onChange={setAuthor}
              allowCustom
              clearable
              placeholder="Anyone"
              emptyText="Nobody committed in this period"
            />
          )}
          <Combobox
            label={kind === "search" ? "File or folder" : "File (optional)"}
            value={path}
            options={fileOptions}
            onChange={setPath}
            allowCustom
            clearable
            maxShown={200}
            placeholder={kind === "search" ? "Any file" : "Any file (whole branch)"}
            emptyText="No file matches"
          />
          {kind === "search" && (
            <>
              <label className="flex flex-col gap-1 text-sm">
                <span className="text-muted">Code text added or removed</span>
                <input value={text} onChange={(e) => setText(e.target.value)} placeholder="exact, e.g. sendOtp(" className={`${inputClass} font-mono`} />
              </label>
              <label className="flex flex-col gap-1 text-sm">
                <span className="text-muted">Commit message contains</span>
                <input value={message} onChange={(e) => setMessage(e.target.value)} placeholder="e.g. registration" className={inputClass} />
              </label>
            </>
          )}
        </div>

        {kind === "code" && (
          <label className="flex flex-col gap-1 text-sm">
            <span className="text-muted">Paste the code (spaces and blank lines are ignored)</span>
            <textarea
              value={snippet}
              onChange={(e) => setSnippet(e.target.value)}
              rows={6}
              spellCheck={false}
              placeholder={"public function register(Request $request)\n{\n    ..."}
              className={`${inputClass} font-mono`}
            />
          </label>
        )}

        <div className="flex flex-wrap items-center gap-4 text-sm">
          {kind === "search" && (
            <label className="flex items-center gap-1.5" title="Also list merge commits">
              <input type="checkbox" checked={merges} onChange={(e) => setMerges(e.target.checked)} />
              Include merge commits
            </label>
          )}
          {files?.truncated && <span className="text-xs text-muted">File list is very long; type the path if it is missing.</span>}
          {missing && <span className="ml-auto text-xs text-amber-600">{missing} to search.</span>}
          <button type="button" onClick={reset} className={`${missing ? "" : "ml-auto "}rounded-md border border-line px-3 py-1.5 text-sm hover:bg-hover`}>
            Reset
          </button>
          <button
            type="submit"
            disabled={busy || missing !== null}
            title={missing ?? undefined}
            className="rounded-md bg-accent px-4 py-1.5 text-sm font-medium text-white hover:bg-accent/90 disabled:opacity-50"
          >
            {busy ? "Searching…" : kind === "search" ? "Search" : "Find who wrote it"}
          </button>
        </div>
      </form>

      {error && <p className="text-sm text-red-600">{error}</p>}

      {kind === "search" && result && (
        <SearchResult
          repoId={repo.id}
          result={result}
          onAuthor={(email) => {
            setAuthor(email);
            search({ author: email });
          }}
          onPath={(p) => {
            setPath(p);
            search({ path: p });
          }}
        />
      )}
      {kind === "code" && code && <CodeView result={code} />}
    </div>
  );
}

function Stat({ label, value, className = "" }: { label: string; value: string | number; className?: string }) {
  return (
    <div className="rounded-md border border-line px-3 py-2">
      <div className="text-xs text-muted">{label}</div>
      <div className={`text-lg font-semibold ${className}`}>{value}</div>
    </div>
  );
}

function SearchResult(props: { repoId: number; result: TrackResult; onAuthor: (email: string) => void; onPath: (path: string) => void }) {
  const { result } = props;
  const [selection, setSelection] = useState<Selection | null>(null);
  const [allFiles, setAllFiles] = useState(false);
  const files = allFiles ? result.files : result.files.slice(0, 15);

  if (result.commits.length === 0) return <p className="text-sm text-muted">No commits match these filters.</p>;

  return (
    <div className="flex flex-col gap-3">
      <div className="grid grid-cols-2 gap-2 sm:grid-cols-4">
        <Stat label="Commits" value={result.totals.commits} />
        <Stat label="Files" value={result.totals.files} />
        <Stat label="Lines added" value={`+${result.totals.additions}`} className="text-green-600" />
        <Stat label="Lines removed" value={`−${result.totals.deletions}`} className="text-red-600" />
      </div>
      {result.truncated && <p className="text-sm text-amber-600">⚠ Only the newest {result.commits.length} commits are shown; narrow the period or filters.</p>}

      <div className="grid gap-3 lg:grid-cols-2">
        <section className="rounded-md border border-line p-2">
          <h3 className="px-1 pb-1 text-sm font-medium">People ({result.authors.length})</h3>
          <table className="w-full text-sm">
            <tbody>
              {result.authors.map((a) => (
                <tr key={a.email} className="border-t border-line">
                  <td className="px-1 py-1">
                    <button type="button" onClick={() => props.onAuthor(a.email)} className="text-left hover:text-accent" title={`Only ${a.email}`}>
                      {a.name}
                    </button>
                  </td>
                  <td className="px-1 py-1 text-right text-xs">{a.commits} commit(s)</td>
                  <td className="px-1 py-1 text-right text-xs">
                    <span className="text-green-600">+{a.additions}</span> <span className="text-red-600">−{a.deletions}</span>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>

        <section className="rounded-md border border-line p-2">
          <h3 className="px-1 pb-1 text-sm font-medium">Files changed most ({result.files.length})</h3>
          <table className="w-full table-fixed text-sm">
            <tbody>
              {files.map((f) => (
                <tr key={f.path} className="border-t border-line">
                  <td className="truncate px-1 py-1" title={`${f.path}\nBy: ${f.authors.join(", ")}\nLast: ${when(f.last_changed_at)}`}>
                    <button type="button" onClick={() => props.onPath(f.path)} className="max-w-full truncate text-left hover:text-accent">
                      {f.path}
                    </button>
                  </td>
                  <td className="w-24 px-1 py-1 text-right text-xs">{f.commits} commit(s)</td>
                  <td className="w-28 px-1 py-1 text-right text-xs">
                    <span className="text-green-600">+{f.additions}</span> <span className="text-red-600">−{f.deletions}</span>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          {result.files.length > 15 && (
            <button type="button" onClick={() => setAllFiles(!allFiles)} className="mt-1 px-1 text-xs text-accent">
              {allFiles ? "Show fewer" : `Show all ${result.files.length}`}
            </button>
          )}
        </section>
      </div>

      <ResizableHeight storageKey="git-review.tracking.height" label="Resize tracking results height" initial={600} min={260} max={4000} className="rounded-md border border-line">
        <ResizableSplit
          storageKey="git-review.tracking.list"
          label="Resize commit list"
          initial={360}
          min={220}
          max={900}
          minSecond={320}
          className="h-full"
          firstClassName="flex h-full max-h-64 flex-col gap-2 overflow-auto p-2 md:max-h-none"
          secondClassName="h-full overflow-auto p-2"
          first={result.commits.map((c) => (
            <CommitFiles key={c.sha} commit={c} selection={selection} onSelect={setSelection} />
          ))}
          second={
            selection ? (
              <div className="flex flex-col gap-2">
                <p className="sticky top-0 z-10 break-all bg-surface py-1 font-mono text-sm">{selection.path}</p>
                <DiffView key={`${selection.from}${selection.to}${selection.path}`} repoId={props.repoId} {...selection} />
              </div>
            ) : (
              <p className="text-sm text-muted">Pick a file of a commit to see its changes.</p>
            )
          }
        />
      </ResizableHeight>
    </div>
  );
}

const diffStyle = (line: string) =>
  line.startsWith("+") ? "bg-green-500/10 text-green-700" : line.startsWith("-") ? "bg-red-500/10 text-red-700" : line.startsWith("@@") ? "text-muted" : "";

function CodeView({ result }: { result: CodeResult }) {
  return (
    <div className="flex flex-col gap-3">
      {result.path === null && (
        <p className="rounded-md border border-line bg-hover/40 p-3 text-sm">
          No file chosen, so the whole branch was searched for commits that added or removed this code. Choose a file to see who wrote each line.
        </p>
      )}
      {result.path !== null && !result.file_exists && (
        <p className="rounded-md border border-amber-500/40 bg-amber-500/10 p-3 text-sm">
          ⚠ This file is not on the branch now (deleted or moved). Only commits that added or removed the code are shown below.
        </p>
      )}
      {result.file_exists && result.matches.length === 0 && (
        <p className="rounded-md border border-amber-500/40 bg-amber-500/10 p-3 text-sm">
          ⚠ The code is not in this file now. It may have been changed or removed; see the commits that added or removed it below.
        </p>
      )}
      {result.partial && (
        <p className="rounded-md border border-amber-500/40 bg-amber-500/10 p-3 text-sm">
          ⚠ The whole snippet was not found; showing where its longest line is.
        </p>
      )}
      {result.match_count > result.matches.length && (
        <p className="text-sm text-muted">
          Found in {result.match_count} places; the first {result.matches.length} are shown.
        </p>
      )}

      {result.matches.map((m) => (
        <section key={m.start} className="rounded-md border border-line">
          <header className="flex flex-wrap items-center gap-x-4 gap-y-1 border-b border-line px-3 py-2 text-sm">
            <span className="font-medium">
              Lines {m.start}–{m.end}
            </span>
            {m.authors.map((a) => (
              <span key={`${a.email}${a.older}`} className={a.older ? "text-muted" : ""} title={a.email}>
                {a.name}: {a.lines} line(s)
              </span>
            ))}
          </header>
          <div className="overflow-auto">
            <table className="w-full min-w-[800px] border-collapse font-mono text-xs">
              <tbody>
                {m.lines.map((l) => (
                  <tr key={l.number} className={`border-b border-line/50 align-top ${l.boundary ? "text-muted" : ""}`} title={`${l.summary}\n${l.sha}`}>
                    <td className="w-40 whitespace-nowrap px-2 py-0.5 font-sans">{l.boundary ? "older than period" : l.author}</td>
                    <td className="w-36 whitespace-nowrap px-2 py-0.5 font-sans">{l.boundary ? "" : when(l.authored_at)}</td>
                    <td className="w-24 px-1 py-0.5">{l.boundary ? "" : <CommitId sha={l.sha} />}</td>
                    <td className="w-12 select-none px-2 py-0.5 text-right text-muted">{l.number}</td>
                    <td className="whitespace-pre px-2 py-0.5">{l.text}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        </section>
      ))}

      {result.history.length > 0 && (
        <section className="flex flex-col gap-2">
          <h3 className="text-sm font-medium">How these lines changed in the period ({result.history.length} commit(s), newest first)</h3>
          {result.history.map((c) => (
            <details key={c.sha} className="rounded-md border border-line">
              <summary className="cursor-pointer px-3 py-2 text-sm">
                {c.subject}{" "}
                <span className="text-xs text-muted">
                  · <CommitId sha={c.sha} /> · {c.author} · {when(c.committed_at)}
                </span>
              </summary>
              <pre className="overflow-auto border-t border-line text-xs">
                {c.diff.map((line, i) => (
                  <div key={i} className={`px-2 ${diffStyle(line)}`}>
                    {line || " "}
                  </div>
                ))}
                {c.diff_truncated && <div className="px-2 text-muted">… more lines not shown</div>}
              </pre>
            </details>
          ))}
        </section>
      )}

      <section className="flex flex-col gap-1">
        <h3 className="text-sm font-medium">
          Commits in the period that added or removed <code className="rounded bg-hover px-1 font-mono text-xs">{result.pickaxe.text}</code>
        </h3>
        {result.pickaxe.commits.length === 0 ? (
          <p className="text-sm text-muted">None in this period.</p>
        ) : (
          <ul className="flex flex-col gap-1 text-sm">
            {result.pickaxe.commits.map((c) => (
              <li key={c.sha}>
                <CommitId sha={c.sha} className="text-muted" /> {c.subject}
                <span className="text-muted">
                  {" "}
                  · {c.author} · {when(c.committed_at)}
                </span>
                {c.files.length > 0 && (
                  <span className="block pl-[4.5rem] font-mono text-xs text-muted" title={c.files.join("\n")}>
                    {c.files.slice(0, 5).join(", ")}
                    {c.files.length > 5 ? ` and ${c.files.length - 5} more` : ""}
                  </span>
                )}
              </li>
            ))}
          </ul>
        )}
      </section>
    </div>
  );
}

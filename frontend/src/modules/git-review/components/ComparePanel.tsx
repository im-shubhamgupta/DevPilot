"use client";

import { useEffect, useRef, useState, type FormEvent } from "react";
import { compareApi, repositoriesApi } from "../api";
import { messageOf } from "../lib/api";
import type { Branch, ChangedFile, CompareCommit, CompareMode, CompareResult, CompareScope, Repository } from "../types";
import { DiffView } from "./DiffView";
import { CommitId } from "./ui/CommitId";
import { Combobox, type ComboOption } from "./ui/Combobox";
import { DatePicker, localIsoDate } from "./ui/DatePicker";
import { ResizableHeight, ResizableSplit } from "./ui/Resizable";

export type Selection = { from: string; to: string; path: string };

const when = (iso: string) => new Date(iso).toLocaleString();

/** Compare branches by date (snapshot or range), own or all changes, with a side-by-side diff. */
export function ComparePanel({ repo }: { repo: Repository }) {
  const [branches, setBranches] = useState<Branch[] | null>(null);
  const [mode, setMode] = useState<CompareMode>("snapshot");
  const [scope, setScope] = useState<CompareScope>("feature");
  const [baseRef, setBaseRef] = useState("");
  const [headRef, setHeadRef] = useState("");
  const [baseDate, setBaseDate] = useState(localIsoDate());
  const [headDate, setHeadDate] = useState(localIsoDate());
  const [rangeFrom, setRangeFrom] = useState(localIsoDate(7));
  const [rangeTo, setRangeTo] = useState(localIsoDate());
  const [firstParent, setFirstParent] = useState(true);
  const [noMerges, setNoMerges] = useState(true);

  const [result, setResult] = useState<CompareResult | null>(null);
  const [pickedAuthors, setPickedAuthors] = useState<string[]>([]);
  const [selection, setSelection] = useState<Selection | null>(null);
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const running = useRef<AbortController | null>(null);

  useEffect(() => {
    const controller = new AbortController();
    repositoriesApi
      .branches(repo.id, controller.signal)
      .then((list) => {
        setBranches(list);
        const local = list.filter((b) => b.type === "local");
        const preferred = [repo.default_base_branch, "dev_master", "develop", "main", "master"];
        const base = preferred.map((n) => local.find((b) => b.name === n)).find(Boolean) ?? list[0];
        setBaseRef(base?.ref ?? "");
        setHeadRef((local.find((b) => b.ref !== base?.ref) ?? list.find((b) => b.ref !== base?.ref) ?? base)?.ref ?? "");
      })
      .catch((e: unknown) => {
        if (!(e instanceof DOMException && e.name === "AbortError")) setError(messageOf(e));
      });
    return () => {
      controller.abort();
      running.current?.abort();
    };
  }, [repo.id, repo.default_base_branch]);

  async function run(authors?: string[]) {
    running.current?.abort();
    const controller = new AbortController();
    running.current = controller;
    setBusy(true);
    setError(null);
    // Feature work needs a base branch, so range mode falls back to the owner's changes.
    const sentScope: CompareScope = mode === "range" && scope === "feature" ? "own" : scope;
    try {
      const data = await compareApi.compare(
        repo.id,
        mode === "snapshot"
          ? { mode, scope: sentScope, base_ref: baseRef, base_date: baseDate, head_ref: headRef, head_date: headDate, first_parent: firstParent, no_merges: noMerges, authors }
          : { mode, scope: sentScope, ref: baseRef, from: rangeFrom, to: rangeTo, first_parent: firstParent, no_merges: noMerges, authors },
        controller.signal,
      );
      setResult(data);
      setPickedAuthors(data.filters.authors);
      setSelection(firstFile(data));
    } catch (e) {
      if (!(e instanceof DOMException && e.name === "AbortError")) setError(messageOf(e));
    } finally {
      if (running.current === controller) setBusy(false);
    }
  }

  function submit(event: FormEvent) {
    event.preventDefault();
    void run();
  }

  if (!branches) return error ? <p className="text-sm text-red-600">{error}</p> : <p className="text-sm text-muted">Loading branches…</p>;

  const branchOptions: ComboOption[] = branches.map((b) => ({
    value: b.ref,
    label: b.name,
    hint: `${b.type === "remote" ? "remote · " : ""}${b.author} · ${new Date(b.last_commit_at).toLocaleDateString()}`,
  }));
  const branchSelect = (label: string, value: string, onChange: (v: string) => void) => (
    <Combobox label={label} value={value} options={branchOptions} onChange={onChange} placeholder="Search branch or author…" emptyText="No branch matches" />
  );
  const dateInput = (label: string, value: string, onChange: (v: string) => void, hint: string) => (
    <DatePicker label={label} value={value} onChange={onChange} hint={hint} />
  );

  return (
    <div className="flex flex-col gap-4">
      <form onSubmit={submit} className="flex flex-col gap-3 rounded-md border border-line p-3">
        <div className="flex flex-wrap gap-4 text-sm">
          <fieldset className="flex items-center gap-3">
            <legend className="sr-only">Compare type</legend>
            <label className="flex items-center gap-1.5">
              <input type="radio" name="mode" checked={mode === "snapshot"} onChange={() => setMode("snapshot")} />
              Branch vs branch (by date)
            </label>
            <label className="flex items-center gap-1.5">
              <input type="radio" name="mode" checked={mode === "range"} onChange={() => setMode("range")} />
              What came into a branch (date range)
            </label>
          </fieldset>
        </div>

        {mode === "snapshot" ? (
          <div className="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            {branchSelect("Base branch", baseRef, setBaseRef)}
            {scope === "feature" ? dateInput("From date", baseDate, setBaseDate, "start of day") : dateInput("Base date", baseDate, setBaseDate, "end of day")}
            {branchSelect("Feature branch", headRef, setHeadRef)}
            {dateInput(scope === "feature" ? "To date" : "Feature date", headDate, setHeadDate, "end of day")}
          </div>
        ) : (
          <div className="grid gap-3 sm:grid-cols-3">
            {branchSelect("Branch", baseRef, setBaseRef)}
            {dateInput("From", rangeFrom, setRangeFrom, "start of day")}
            {dateInput("To", rangeTo, setRangeTo, "end of day")}
          </div>
        )}

        <div className="flex flex-wrap items-center gap-4 text-sm">
          <fieldset className="flex items-center gap-3">
            <legend className="sr-only">Which changes</legend>
            {mode === "snapshot" && (
              <label
                className="flex items-center gap-1.5"
                title="Every commit written for the feature branch in these dates, by anyone. Code that came from the base branch by sync merges is left out."
              >
                <input type="radio" name="scope" checked={scope === "feature"} onChange={() => setScope("feature")} />
                Feature work
              </label>
            )}
            <label className="flex items-center gap-1.5">
              <input type="radio" name="scope" checked={scope === "own" || (mode === "range" && scope === "feature")} onChange={() => setScope("own")} />
              Own changes
            </label>
            <label className="flex items-center gap-1.5">
              <input type="radio" name="scope" checked={scope === "all"} onChange={() => setScope("all")} />
              All changes
            </label>
          </fieldset>
          {scope === "own" && (
            <>
              <label className="flex items-center gap-1.5" title="Skip commits that came in through merges">
                <input type="checkbox" checked={firstParent} onChange={(e) => setFirstParent(e.target.checked)} />
                Branch&apos;s own line only
              </label>
              <label className="flex items-center gap-1.5" title="Skip the merge commits themselves">
                <input type="checkbox" checked={noMerges} onChange={(e) => setNoMerges(e.target.checked)} />
                Hide merge commits
              </label>
            </>
          )}
          <button
            type="submit"
            disabled={busy || !baseRef || (mode === "snapshot" && !headRef)}
            className="ml-auto rounded-md bg-accent px-4 py-1.5 text-sm font-medium text-white hover:bg-accent/90 disabled:opacity-50"
          >
            {busy ? "Comparing…" : "Compare"}
          </button>
        </div>
      </form>

      {error && <p className="text-sm text-red-600">{error}</p>}

      {result && (
        <Result
          repoId={repo.id}
          result={result}
          pickedAuthors={pickedAuthors}
          onPickAuthors={(authors) => {
            setPickedAuthors(authors);
            void run(authors);
          }}
          busy={busy}
          selection={selection}
          onSelect={setSelection}
        />
      )}
    </div>
  );
}

function Result(props: {
  repoId: number;
  result: CompareResult;
  pickedAuthors: string[];
  /** Called on every tick/untick; the compare re-runs right away. */
  onPickAuthors: (a: string[]) => void;
  busy: boolean;
  selection: Selection | null;
  onSelect: (s: Selection) => void;
}) {
  const { result, selection, onSelect } = props;
  const feature = result.scope === "feature";
  const own = result.scope !== "all";
  const empty = own ? result.commits.length === 0 : result.files.length === 0;

  return (
    <div className="flex flex-col gap-3">
      <div className="grid gap-2 rounded-md border border-line p-3 text-sm sm:grid-cols-2">
        <Point label={feature ? "Base branch" : "Before"} commit={result.base} />
        <Point label={feature ? "Feature tip" : "After"} commit={result.head} />
        <p className="text-muted sm:col-span-2">
          {feature ? `${result.commits.length} feature commit(s)` : own ? `${result.commits.length} own commit(s)` : `${result.commits.length} commit(s)`} · {result.files.length} file(s) ·{" "}
          <span className="text-green-600">+{result.files.reduce((n, f) => n + f.additions, 0)}</span>{" "}
          <span className="text-red-600">−{result.files.reduce((n, f) => n + f.deletions, 0)}</span>
        </p>
      </div>

      {result.warnings.length > 0 && (
        <ul className="flex flex-col gap-1 rounded-md border border-amber-500/40 bg-amber-500/10 p-3 text-sm">
          {result.warnings.map((w) => (
            <li key={w}>⚠ {w}</li>
          ))}
        </ul>
      )}

      {own && result.authors.length > 0 && (
        <AuthorPicker
          authors={result.authors}
          picked={props.pickedAuthors}
          onChange={props.onPickAuthors}
          busy={props.busy}
          legend={feature ? "Authors on this feature (untick to hide)" : "Owner: whose commits to show"}
        />
      )}

      {empty ? (
        <p className="text-sm text-muted">No changes for this selection.</p>
      ) : (
        <ResizableHeight storageKey="git-review.compare.height" label="Resize compare area height" initial={640} min={260} max={4000} className="rounded-md border border-line">
          <ResizableSplit
            storageKey="git-review.compare.list"
            label="Resize file list"
            initial={340}
            min={220}
            max={900}
            minSecond={320}
            className="h-full"
            firstClassName="flex h-full max-h-64 flex-col gap-2 overflow-auto p-2 md:max-h-none"
            secondClassName="h-full overflow-auto p-2"
            first={
              <>
                {own ? (
                  result.commits.map((c) => <CommitFiles key={c.sha} commit={c} selection={selection} onSelect={onSelect} />)
                ) : (
                  <>
                    <h3 className="text-sm font-medium">Files ({result.files.length})</h3>
                    <FileList files={result.files} from={result.diff_from} to={result.head.sha} selection={selection} onSelect={onSelect} />
                    <details className="text-sm">
                      <summary className="cursor-pointer text-muted">Commits ({result.commits.length})</summary>
                      <ul className="mt-1 flex flex-col gap-1">
                        {result.commits.map((c) => (
                          <li key={c.sha} className="truncate" title={`${c.subject} — ${c.author}, ${when(c.committed_at)}`}>
                            <CommitId sha={c.sha} className="text-muted" /> {c.subject}
                            <span className="text-muted"> · {c.author}</span>
                          </li>
                        ))}
                      </ul>
                    </details>
                  </>
                )}
              </>
            }
            second={
              selection ? (
                <div className="flex flex-col gap-2">
                  <p className="sticky top-0 z-10 break-all bg-surface py-1 font-mono text-sm">{selection.path}</p>
                  <DiffView key={`${selection.from}${selection.to}${selection.path}`} repoId={props.repoId} {...selection} />
                </div>
              ) : (
                <p className="text-sm text-muted">Pick a file to see its changes.</p>
              )
            }
          />
        </ResizableHeight>
      )}
    </div>
  );
}

/** The first file of the first commit (own) or of the file list (all), so a diff shows right away. */
function firstFile(result: CompareResult): Selection | null {
  if (result.scope !== "all") {
    const commit = result.commits.find((c) => c.files.length > 0);
    return commit ? { from: commit.diff_from ?? "", to: commit.sha, path: commit.files[0].path } : null;
  }
  return result.files[0] ? { from: result.diff_from, to: result.head.sha, path: result.files[0].path } : null;
}

function Point({ label, commit }: { label: string; commit: CompareResult["base"] }) {
  return (
    <div className="min-w-0">
      <span className="text-muted">{label}: </span>
      {commit ? (
        <>
          <CommitId sha={commit.sha} /> {commit.subject}
          <span className="text-muted">
            {" "}
            · {commit.author}, {when(commit.committed_at)}
          </span>
        </>
      ) : (
        <span className="text-muted">branch did not exist yet</span>
      )}
    </div>
  );
}

/** Owner checkboxes: ticking or unticking re-runs the compare at once. At least one stays ticked. */
function AuthorPicker(props: {
  authors: CompareResult["authors"];
  picked: string[];
  onChange: (a: string[]) => void;
  busy: boolean;
  legend: string;
}) {
  const isPicked = (email: string) => props.picked.some((e) => e.toLowerCase() === email.toLowerCase());
  const toggle = (email: string, on: boolean) =>
    props.onChange(on ? [...props.picked, email] : props.picked.filter((e) => e.toLowerCase() !== email.toLowerCase()));
  const allPicked = props.authors.every((a) => isPicked(a.email));

  return (
    <fieldset className="flex flex-wrap items-center gap-x-4 gap-y-2 rounded-md border border-line p-3 text-sm">
      <legend className="px-1 text-muted">{props.legend}</legend>
      {props.authors.map((a) => {
        const on = isPicked(a.email);
        const last = on && props.picked.length === 1;
        return (
          <label
            key={a.email}
            className={`flex items-center gap-1.5 ${last ? "cursor-not-allowed" : "cursor-pointer"}`}
            title={last ? "At least one author must stay selected" : a.email}
          >
            <input type="checkbox" checked={on} disabled={last} onChange={(e) => toggle(a.email, e.target.checked)} />
            {a.name} <span className="text-muted">({a.commits})</span>
          </label>
        );
      })}
      {props.authors.length > 1 && (
        <button
          type="button"
          onClick={() => props.onChange(allPicked ? [props.authors[0].email] : props.authors.map((a) => a.email))}
          className="rounded-md border border-line px-2 py-0.5 text-xs hover:bg-hover"
        >
          {allPicked ? "Only main author" : "Select all"}
        </button>
      )}
      {props.busy && <span className="ml-auto text-xs text-muted">Updating…</span>}
    </fieldset>
  );
}

export function CommitFiles({ commit, selection, onSelect }: { commit: CompareCommit; selection: Selection | null; onSelect: (s: Selection) => void }) {
  const [open, setOpen] = useState(true);
  return (
    <div className="rounded-md border border-line">
      <div className="flex items-start hover:bg-hover">
        <button
          type="button"
          onClick={() => setOpen(!open)}
          aria-expanded={open}
          className="flex min-w-0 flex-1 flex-col items-start gap-0.5 px-3 py-2 text-left text-sm"
        >
          <span className="font-medium">{commit.subject}</span>
          <span className="text-xs text-muted">
            {commit.author} · {when(commit.committed_at)} · {commit.files.length} file(s)
          </span>
        </button>
        <CommitId sha={commit.sha} className="mr-2 mt-2 shrink-0 text-muted" />
      </div>
      {open && (
        <div className="border-t border-line p-1">
          <FileList files={commit.files} from={commit.diff_from ?? ""} to={commit.sha} selection={selection} onSelect={onSelect} />
        </div>
      )}
    </div>
  );
}

const statusStyle: Record<string, string> = { A: "text-green-600", D: "text-red-600", M: "text-amber-600" };

export function FileList(props: { files: ChangedFile[]; from: string; to: string; selection: Selection | null; onSelect: (s: Selection) => void }) {
  return (
    <ul className="flex flex-col">
      {props.files.map((f) => {
        const active = props.selection?.path === f.path && props.selection.from === props.from && props.selection.to === props.to;
        return (
          <li key={f.path}>
            <button
              type="button"
              onClick={() => props.onSelect({ from: props.from, to: props.to, path: f.path })}
              className={`flex w-full items-center gap-2 rounded px-2 py-1 text-left text-sm ${active ? "bg-hover font-medium" : "hover:bg-hover"}`}
              title={f.path}
            >
              <span className={`w-3 shrink-0 font-mono text-xs ${statusStyle[f.status] ?? "text-muted"}`}>{f.status}</span>
              <span className="min-w-0 flex-1 truncate">{f.path}</span>
              {f.binary ? (
                <span className="shrink-0 text-xs text-muted">bin</span>
              ) : (
                <span className="shrink-0 text-xs">
                  <span className="text-green-600">+{f.additions}</span> <span className="text-red-600">−{f.deletions}</span>
                </span>
              )}
            </button>
          </li>
        );
      })}
    </ul>
  );
}

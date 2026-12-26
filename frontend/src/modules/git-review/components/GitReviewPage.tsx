"use client";

import { useCallback, useEffect, useMemo, useState, type FormEvent } from "react";
import { repositoriesApi } from "../api";
import { messageOf } from "../lib/api";
import type { Available, Branch, Repository } from "../types";
import { ComparePanel } from "./ComparePanel";
import { LogsPanel } from "./LogsPanel";
import { TrackingPanel } from "./TrackingPanel";
import { CommitId } from "./ui/CommitId";
import { Combobox } from "./ui/Combobox";
import { ResizableSplit } from "./ui/Resizable";

/** Git Review home (G1): register repositories and browse their branches. */
export function GitReviewPage() {
  const [repos, setRepos] = useState<Repository[]>([]);
  const [selectedId, setSelectedId] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);

  const applyRepos = useCallback((list: Repository[]) => {
    setRepos(list);
    setSelectedId((id) => (id !== null && list.some((r) => r.id === id) ? id : (list[0]?.id ?? null)));
    setError(null);
  }, []);

  useEffect(() => {
    const controller = new AbortController();
    repositoriesApi
      .list(controller.signal)
      .then(applyRepos)
      .catch((e: unknown) => {
        if (!(e instanceof DOMException && e.name === "AbortError")) setError(messageOf(e));
      });
    return () => controller.abort();
  }, [applyRepos]);

  async function loadRepos() {
    try {
      applyRepos(await repositoriesApi.list());
    } catch (e) {
      setError(messageOf(e));
    }
  }

  async function remove(repo: Repository) {
    if (!window.confirm(`Remove "${repo.name}" from Git Review? The folder and its code are not touched.`)) return;
    try {
      await repositoriesApi.remove(repo.id);
      await loadRepos();
    } catch (e) {
      setError(messageOf(e));
    }
  }

  const selected = repos.find((r) => r.id === selectedId) ?? null;

  return (
    <ResizableSplit
      storageKey="git-review.sidebar"
      label="Resize repository list"
      initial={288}
      min={200}
      max={560}
      minSecond={480}
      className="h-full"
      firstClassName="md:h-full md:overflow-auto"
      secondClassName="min-h-0 md:h-full md:overflow-auto"
      first={
      <aside className="flex flex-col gap-4 border-b border-line p-4 md:border-b-0">
        <h1 className="text-lg font-semibold">Git Review</h1>
        <AddRepositoryForm onAdded={(repo) => void loadRepos().then(() => setSelectedId(repo.id))} />
        {error && <p className="text-sm text-red-600">{error}</p>}
        <ul className="flex flex-col gap-1" aria-label="Repositories">
          {repos.length === 0 && <li className="text-sm text-muted">No repositories yet.</li>}
          {repos.map((repo) => (
            <li key={repo.id} className="flex items-center gap-1">
              <button
                type="button"
                onClick={() => setSelectedId(repo.id)}
                className={`min-w-0 flex-1 truncate rounded-md px-2 py-1.5 text-left text-sm ${repo.id === selectedId ? "bg-hover font-medium" : "hover:bg-hover"}`}
              >
                {repo.name}
              </button>
              <button
                type="button"
                onClick={() => void remove(repo)}
                className="rounded-md px-2 py-1 text-xs text-muted hover:bg-hover hover:text-red-600"
                aria-label={`Remove ${repo.name}`}
              >
                Remove
              </button>
            </li>
          ))}
        </ul>
      </aside>
      }
      second={
      <section className="min-w-0 p-4">
        {selected ? <RepoView key={selected.id} repo={selected} /> : <p className="text-sm text-muted">Add a repository to start.</p>}
      </section>
      }
    />
  );
}

/** Pick a Git folder under the repos folder and register it. */
function AddRepositoryForm({ onAdded }: { onAdded: (repo: Repository) => void }) {
  const [folders, setFolders] = useState<string[]>([]);
  const [rootAvailable, setRootAvailable] = useState(true);
  const [path, setPath] = useState("");
  const [baseBranch, setBaseBranch] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const applyFolders = useCallback((res: Available) => {
    setFolders(res.data);
    setRootAvailable(res.meta.root_available);
    setPath((p) => (res.data.includes(p) ? p : (res.data[0] ?? "")));
  }, []);

  useEffect(() => {
    const controller = new AbortController();
    repositoriesApi
      .available(controller.signal)
      .then(applyFolders)
      .catch((e: unknown) => {
        if (!(e instanceof DOMException && e.name === "AbortError")) setError(messageOf(e));
      });
    return () => controller.abort();
  }, [applyFolders]);

  async function loadFolders() {
    applyFolders(await repositoriesApi.available());
  }

  async function submit(event: FormEvent) {
    event.preventDefault();
    if (!path) return;
    setBusy(true);
    setError(null);
    try {
      const repo = await repositoriesApi.add(path, baseBranch);
      setBaseBranch("");
      await loadFolders();
      onAdded(repo);
    } catch (e) {
      setError(messageOf(e));
    } finally {
      setBusy(false);
    }
  }

  if (!rootAvailable) {
    return <p className="text-sm text-red-600">The repositories folder is not mounted. See docs/modules/git-review/plan.md §10.4.</p>;
  }

  return (
    <form onSubmit={submit} className="flex flex-col gap-2 rounded-md border border-line p-3">
      <Combobox
        label="Repository folder"
        value={path}
        options={folders.map((f) => ({ value: f, label: f }))}
        onChange={setPath}
        placeholder={folders.length === 0 ? "No new Git folders found" : "Search folder…"}
        emptyText="No folder matches"
        disabled={folders.length === 0}
      />
      <label className="flex flex-col gap-1 text-sm">
        <span className="text-muted">Base branch (optional)</span>
        <input
          value={baseBranch}
          onChange={(e) => setBaseBranch(e.target.value)}
          placeholder="dev_master"
          className="rounded-md border border-line bg-surface px-3 py-1.5 text-sm outline-none focus:border-accent"
        />
      </label>
      {error && <p className="text-sm text-red-600">{error}</p>}
      <button
        type="submit"
        disabled={busy || !path}
        className="rounded-md bg-accent px-3 py-1.5 text-sm font-medium text-white hover:bg-accent/90 disabled:opacity-50"
      >
        {busy ? "Adding…" : "Add repository"}
      </button>
    </form>
  );
}

/** One repository: header plus the Compare and Branches tabs. */
function RepoView({ repo }: { repo: Repository }) {
  const [tab, setTab] = useState<"compare" | "tracking" | "branches" | "logs">("compare");
  const tabs = [
    { id: "compare", label: "Compare" },
    { id: "tracking", label: "Tracking" },
    { id: "branches", label: "Branches" },
    { id: "logs", label: "Logs" },
  ] as const;

  return (
    <div className="flex flex-col gap-4">
      <div className="flex flex-wrap items-baseline gap-x-3 gap-y-1">
        <h2 className="text-lg font-semibold">{repo.name}</h2>
        <span className="text-sm text-muted">{repo.path}</span>
        {repo.default_base_branch && <span className="text-sm text-muted">base: {repo.default_base_branch}</span>}
      </div>
      <div role="tablist" aria-label="Repository views" className="flex gap-1 border-b border-line">
        {tabs.map((t) => (
          <button
            key={t.id}
            type="button"
            role="tab"
            aria-selected={tab === t.id}
            onClick={() => setTab(t.id)}
            className={`-mb-px border-b-2 px-3 py-1.5 text-sm ${tab === t.id ? "border-accent font-medium" : "border-transparent text-muted hover:text-inherit"}`}
          >
            {t.label}
          </button>
        ))}
      </div>
      {tab === "compare" && <ComparePanel repo={repo} />}
      {tab === "tracking" && <TrackingPanel repo={repo} />}
      {tab === "branches" && <BranchList repo={repo} />}
      {tab === "logs" && <LogsPanel repo={repo} />}
    </div>
  );
}

/** Branches of one repository, newest first, with a name/author filter. */
function BranchList({ repo }: { repo: Repository }) {
  const [branches, setBranches] = useState<Branch[] | null>(null);
  const [filter, setFilter] = useState("");
  const [showRemote, setShowRemote] = useState(true);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    const controller = new AbortController();
    repositoriesApi
      .branches(repo.id, controller.signal)
      .then(setBranches)
      .catch((e: unknown) => {
        if (!(e instanceof DOMException && e.name === "AbortError")) setError(messageOf(e));
      });
    return () => controller.abort();
  }, [repo.id]);

  const visible = useMemo(() => {
    const q = filter.trim().toLowerCase();
    return (branches ?? []).filter(
      (b) =>
        (showRemote || b.type === "local") &&
        (!q || b.name.toLowerCase().includes(q) || b.author.toLowerCase().includes(q)),
    );
  }, [branches, filter, showRemote]);

  return (
    <div className="flex flex-col gap-3">
      <div className="flex flex-wrap items-center gap-3">
        <input
          value={filter}
          onChange={(e) => setFilter(e.target.value)}
          placeholder="Filter by branch or author"
          aria-label="Filter branches"
          className="w-full max-w-xs rounded-md border border-line bg-surface px-3 py-1.5 text-sm outline-none focus:border-accent"
        />
        <label className="flex items-center gap-2 text-sm">
          <input type="checkbox" checked={showRemote} onChange={(e) => setShowRemote(e.target.checked)} />
          Show remote branches
        </label>
        {branches && <span className="text-sm text-muted">{visible.length} of {branches.length}</span>}
      </div>

      {error && <p className="text-sm text-red-600">{error}</p>}
      {!branches && !error && <p className="text-sm text-muted">Loading branches…</p>}

      {branches && (
        <div className="overflow-x-auto">
          <table className="w-full min-w-[640px] border-collapse text-sm">
            <thead>
              <tr className="border-b border-line text-left text-muted">
                <th className="py-2 pr-3 font-medium">Branch</th>
                <th className="py-2 pr-3 font-medium">Last commit</th>
                <th className="py-2 pr-3 font-medium">Author</th>
                <th className="py-2 pr-3 font-medium">Message</th>
                <th className="py-2 font-medium">Commit</th>
              </tr>
            </thead>
            <tbody>
              {visible.map((b) => (
                <tr key={b.ref} className="border-b border-line align-top">
                  <td className="py-2 pr-3">
                    <span className="font-medium">{b.name}</span>
                    {b.type === "remote" && <span className="ml-2 rounded bg-hover px-1.5 py-0.5 text-xs text-muted">remote</span>}
                  </td>
                  <td className="whitespace-nowrap py-2 pr-3">{new Date(b.last_commit_at).toLocaleString()}</td>
                  <td className="py-2 pr-3">{b.author}</td>
                  <td className="py-2 pr-3">{b.subject}</td>
                  <td className="py-2">
                    <CommitId sha={b.sha} />
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}
    </div>
  );
}

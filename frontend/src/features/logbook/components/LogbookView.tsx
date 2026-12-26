"use client";

import { useCallback, useEffect, useMemo, useState } from "react";
import { ApiError, errorMessage } from "@/lib/api-client";
import { Button } from "@/components/ui/Button";
import type { Project } from "@/features/projects/types";
import { usePreference } from "@/features/settings/preferences";
import { logbookApi } from "../api";
import { buildTree, joinPath, linkKeys, type TreeNode } from "../tree";
import type { VaultTree } from "../types";
import { BacklinksPanel } from "./BacklinksPanel";
import { FileTree } from "./FileTree";
import { NoteEditor } from "./NoteEditor";
import { QuickSwitcher } from "./QuickSwitcher";
import { SearchPanel } from "./SearchPanel";
import { TagsPanel } from "./TagsPanel";

type Panel = "files" | "search" | "tags";

const lastNoteKey = (projectId: number) => `devpilot.logbook.${projectId}.note`;

function readLastNote(projectId: number): number | null {
  try {
    return Number(localStorage.getItem(lastNoteKey(projectId))) || null;
  } catch {
    return null;
  }
}

function writeLastNote(projectId: number, id: number | null) {
  try {
    if (id) localStorage.setItem(lastNoteKey(projectId), String(id));
    else localStorage.removeItem(lastNoteKey(projectId));
  } catch {
    // Storage blocked: the last note is simply not remembered.
  }
}

/** The Logbook module: vault sidebar, editor/preview and backlinks for one project. */
export function LogbookView({ project }: { project: Project }) {
  const api = useMemo(() => logbookApi(project.id), [project.id]);
  const [tree, setTree] = useState<VaultTree | null>(null);
  const [activeId, setActiveId] = useState<number | null>(null);
  const [panel, setPanel] = useState<Panel>("files");
  const [tag, setTag] = useState<string | null>(null);
  const [switcher, setSwitcher] = useState(false);
  const [sidebarOpen, setSidebarOpen] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const dragAndDrop = usePreference("dragAndDrop");

  const reloadTree = useCallback(async () => {
    try {
      setTree(await api.tree());
    } catch (e) {
      setError(errorMessage(e));
    }
  }, [api]);

  useEffect(() => {
    let active = true;
    api
      .tree()
      .then((t) => {
        if (!active) return;
        setTree(t);
        const last = readLastNote(project.id);
        setActiveId(t.notes.some((n) => n.id === last) ? last : null);
      })
      .catch((e: unknown) => active && setError(errorMessage(e)));
    return () => {
      active = false;
    };
  }, [api, project.id]);

  useEffect(() => {
    const onKey = (event: KeyboardEvent) => {
      if ((event.ctrlKey || event.metaKey) && event.key.toLowerCase() === "o") {
        event.preventDefault();
        setSwitcher(true);
      }
    };
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, []);

  const nodes = useMemo(() => (tree ? buildTree(tree.folders, tree.notes) : []), [tree]);
  const known = useMemo(() => linkKeys(tree?.notes ?? []), [tree]);
  const activeNote = tree?.notes.find((n) => n.id === activeId) ?? null;

  const open = useCallback(
    (id: number | null) => {
      setActiveId(id);
      writeLastNote(project.id, id);
      setSwitcher(false);
      setSidebarOpen(false);
    },
    [project.id],
  );

  /** Run an action, show its error, and refresh the tree afterwards. */
  const run = useCallback(
    async (action: () => Promise<void>) => {
      setError(null);
      try {
        await action();
      } catch (e) {
        setError(errorMessage(e));
      }
      await reloadTree();
    },
    [reloadTree],
  );

  const createNote = (path: string) =>
    run(async () => {
      const note = await api.createNote(path);
      open(note.id);
    });

  const newNote = (folder: string) => {
    const name = window.prompt("Name of the new note", "Untitled")?.trim();
    if (name) void createNote(joinPath(folder, name));
  };

  const newFolder = (folder: string) => {
    const name = window.prompt("Name of the new folder")?.trim();
    if (name) void run(async () => void (await api.createFolder(joinPath(folder, name))));
  };

  const rename = (node: TreeNode) => {
    const current = node.type === "note" ? node.path.replace(/\.md$/i, "") : node.path;
    const next = window.prompt("New name or path (use / for folders)", current)?.trim();
    if (!next || next === current) return;
    void run(async () => {
      if (node.type === "note") await api.moveNote(node.id, next);
      else await api.moveFolder(node.path, next);
    });
  };

  /** Drag and drop: keep the name, change the folder. Same backend checks as Rename. */
  const moveTo = (node: TreeNode, folder: string) => {
    const name = node.path.slice(node.path.lastIndexOf("/") + 1);
    void run(async () => {
      if (node.type === "note") await api.moveNote(node.id, joinPath(folder, name.replace(/\.md$/i, "")));
      else await api.moveFolder(node.path, joinPath(folder, name));
    });
  };

  const remove = (node: TreeNode) => {
    const message =
      node.type === "note"
        ? `Delete the note "${node.name}"? This cannot be undone.`
        : `Delete the folder "${node.path}" and every note inside it? This cannot be undone.`;
    if (!window.confirm(message)) return;
    void run(async () => {
      if (node.type === "note") {
        await api.deleteNote(node.id);
        if (node.id === activeId) open(null);
      } else {
        await api.deleteFolder(node.path);
        if (activeNote && activeNote.path.startsWith(`${node.path}/`)) open(null);
      }
    });
  };

  const openLink = async (target: string) => {
    try {
      open((await api.resolve(target)).id);
    } catch (e) {
      if (e instanceof ApiError && e.status === 404) {
        const name = target.split(/[|#^]/)[0].trim();
        if (name && window.confirm(`"${name}" does not exist yet. Create it?`)) void createNote(name);
      } else {
        setError(errorMessage(e));
      }
    }
  };

  const openTag = (value: string) => {
    setTag(value);
    setPanel("search");
    setSidebarOpen(true);
  };

  if (!tree) {
    return <p className="p-6 text-sm text-muted">{error ?? "Loading vault…"}</p>;
  }

  return (
    <div className="relative flex h-full min-h-0">
      <aside
        className={`${sidebarOpen ? "flex" : "hidden"} absolute inset-y-0 left-0 z-20 w-72 flex-col border-r border-line bg-surface shadow-lg md:static md:flex md:w-64 md:shadow-none`}
        aria-label="Vault"
      >
        <div className="flex gap-1 border-b border-line p-2" role="tablist">
          {(["files", "search", "tags"] as Panel[]).map((p) => (
            <button
              key={p}
              type="button"
              role="tab"
              aria-selected={panel === p}
              onClick={() => setPanel(p)}
              className={`flex-1 rounded-md px-2 py-1 text-xs capitalize ${panel === p ? "bg-hover font-medium" : "text-muted hover:bg-hover"}`}
            >
              {p}
            </button>
          ))}
        </div>

        <div className="flex min-h-0 flex-1 flex-col overflow-auto">
          {panel === "files" && (
            <>
              <div className="flex gap-1 p-2">
                <Button className="flex-1" onClick={() => newNote("")}>
                  New note
                </Button>
                <Button variant="secondary" onClick={() => newFolder("")}>
                  New folder
                </Button>
              </div>
              <FileTree
                nodes={nodes}
                activePath={activeNote?.path ?? null}
                onOpen={open}
                onNewNote={newNote}
                onNewFolder={newFolder}
                onRename={rename}
                onDelete={remove}
                onMove={dragAndDrop ? moveTo : undefined}
              />
            </>
          )}
          {panel === "search" && <SearchPanel api={api} tag={tag} onClearTag={() => setTag(null)} onOpen={open} />}
          {panel === "tags" && <TagsPanel api={api} onSelect={openTag} />}
        </div>

        <p className="border-t border-line px-3 py-2 text-xs text-muted">
          {tree.notes.length} notes · <kbd>Ctrl</kbd>+<kbd>O</kbd> to jump
        </p>
      </aside>

      <section className="flex min-w-0 flex-1 flex-col">
        <div className="flex items-center gap-2 border-b border-line px-3 py-1.5 md:hidden">
          <Button variant="secondary" onClick={() => setSidebarOpen((o) => !o)}>
            {sidebarOpen ? "Close" : "Notes"}
          </Button>
          <Button variant="ghost" onClick={() => setSwitcher(true)}>
            Jump to…
          </Button>
        </div>
        {error && (
          <div role="alert" className="flex items-center gap-2 border-b border-line bg-red-500/10 px-4 py-2 text-sm">
            <span className="flex-1">{error}</span>
            <button type="button" aria-label="Dismiss" onClick={() => setError(null)}>
              ×
            </button>
          </div>
        )}
        <div className="min-h-0 flex-1">
          {activeNote ? (
            <NoteEditor
              key={`${activeNote.id}:${activeNote.path}`}
              api={api}
              noteId={activeNote.id}
              knownLinks={known}
              onOpenLink={(t) => void openLink(t)}
              onOpenTag={openTag}
            />
          ) : (
            <div className="flex h-full flex-col items-center justify-center gap-3 p-6 text-center text-muted">
              <p>Select a note, or create a new one.</p>
              <Button onClick={() => newNote("")}>New note</Button>
            </div>
          )}
        </div>
      </section>

      {activeNote && (
        <aside className="hidden w-60 shrink-0 overflow-auto border-l border-line bg-surface xl:block" aria-label="Note details">
          <BacklinksPanel api={api} noteId={activeNote.id} onOpen={open} />
        </aside>
      )}

      {switcher && (
        <QuickSwitcher notes={tree.notes} onOpen={open} onCreate={(title) => void createNote(title)} onClose={() => setSwitcher(false)} />
      )}
    </div>
  );
}

"use client";

import { useEffect, useRef, useState, type DragEvent } from "react";
import { parentPath, type FolderNode, type TreeNode } from "../tree";

type Props = {
  nodes: TreeNode[];
  activePath: string | null;
  onOpen: (id: number) => void;
  onNewNote: (folder: string) => void;
  onNewFolder: (folder: string) => void;
  onRename: (node: TreeNode) => void;
  onDelete: (node: TreeNode) => void;
  /** Drag and drop: move a note or folder into `folder` ("" = top level). Omit to turn dragging off. */
  onMove?: (node: TreeNode, folder: string) => void;
};

/** A drop is allowed into another folder, but never into the same parent or into itself/its own subfolders. */
export function canDrop(node: TreeNode, folder: string): boolean {
  if (folder === parentPath(node.path)) return false;
  return node.type === "note" || (folder !== node.path && !folder.startsWith(`${node.path}/`));
}

const DRAG_TYPE = "application/x-devpilot-logbook";
const EXPAND_DELAY_MS = 600;

type Dnd = {
  dragging: TreeNode | null;
  target: string | null;
  start: (event: DragEvent, node: TreeNode) => void;
  over: (event: DragEvent, folder: string) => void;
  drop: (event: DragEvent, folder: string) => void;
  end: () => void;
};

export function FileTree(props: Props) {
  const [collapsed, setCollapsed] = useState<Set<string>>(() => new Set());
  const [dragging, setDragging] = useState<TreeNode | null>(null);
  const [target, setTarget] = useState<string | null>(null);
  const expandTimer = useRef<number | undefined>(undefined);

  useEffect(() => () => window.clearTimeout(expandTimer.current), []);

  const toggle = (path: string) =>
    setCollapsed((prev) => {
      const next = new Set(prev);
      if (next.has(path)) next.delete(path);
      else next.add(path);
      return next;
    });

  const end = () => {
    window.clearTimeout(expandTimer.current);
    setDragging(null);
    setTarget(null);
  };

  const dnd: Dnd = {
    dragging,
    target,
    start: (event, node) => {
      event.dataTransfer.effectAllowed = "move";
      event.dataTransfer.setData(DRAG_TYPE, node.path);
      setDragging(node);
    },
    over: (event, folder) => {
      if (!dragging || !canDrop(dragging, folder)) return;
      event.preventDefault(); // allow the drop
      event.stopPropagation(); // the innermost folder wins over the top-level area
      event.dataTransfer.dropEffect = "move";
      if (target === folder) return;
      setTarget(folder);
      // Hovering a closed folder opens it, so a note can be dropped deeper.
      window.clearTimeout(expandTimer.current);
      if (folder && collapsed.has(folder)) expandTimer.current = window.setTimeout(() => toggle(folder), EXPAND_DELAY_MS);
    },
    drop: (event, folder) => {
      event.preventDefault();
      event.stopPropagation();
      if (dragging && canDrop(dragging, folder)) props.onMove?.(dragging, folder);
      end();
    },
    end,
  };

  if (props.nodes.length === 0) {
    return <p className="px-3 py-2 text-sm text-muted">No notes yet. Create your first note.</p>;
  }

  const rootActive = dragging !== null && target === "";

  return (
    <div
      className={`flex-1 pb-6 ${rootActive ? "bg-accent/10" : ""}`}
      onDragOver={(e) => dnd.over(e, "")}
      onDragLeave={(e) => {
        if (!e.currentTarget.contains(e.relatedTarget as Node | null)) setTarget(null);
      }}
      onDrop={(e) => dnd.drop(e, "")}
    >
      <ul role="tree" className="py-1 text-sm">
        {props.nodes.map((node) => (
          <Row key={node.path} node={node} depth={0} collapsed={collapsed} toggle={toggle} dnd={dnd} {...props} />
        ))}
      </ul>
      {dragging && (
        <p className={`mx-2 rounded-md border border-dashed px-2 py-1 text-xs ${rootActive ? "border-accent text-accent" : "border-line text-muted"}`}>
          Drop here to move to the top level · Esc to cancel
        </p>
      )}
    </div>
  );
}

type RowProps = Props & {
  node: TreeNode;
  depth: number;
  collapsed: Set<string>;
  toggle: (path: string) => void;
  dnd: Dnd;
};

function Row({ node, depth, collapsed, toggle, dnd, ...props }: RowProps) {
  const isFolder = node.type === "folder";
  const open = isFolder && !collapsed.has(node.path);
  const active = !isFolder && node.path === props.activePath;
  const dropHere = isFolder && dnd.target === node.path;
  const beingDragged = dnd.dragging?.path === node.path;

  return (
    <li role="treeitem" aria-expanded={isFolder ? open : undefined} aria-selected={active}>
      <div
        draggable={props.onMove !== undefined}
        onDragStart={(e) => dnd.start(e, node)}
        onDragEnd={dnd.end}
        onDragOver={isFolder ? (e) => dnd.over(e, node.path) : undefined}
        onDrop={isFolder ? (e) => dnd.drop(e, node.path) : undefined}
        className={`group flex items-center gap-1 rounded-md pr-1 ${
          dropHere ? "bg-accent/20 ring-1 ring-accent" : active ? "bg-accent/15 font-medium" : "hover:bg-hover"
        } ${beingDragged ? "opacity-50" : ""}`}
        style={{ paddingLeft: 8 + depth * 14 }}
      >
        <button
          type="button"
          className="flex min-w-0 flex-1 items-center gap-1.5 py-1 text-left"
          onClick={() => (isFolder ? toggle(node.path) : props.onOpen(node.id))}
          title={node.path}
        >
          <span className="w-3 shrink-0 text-[10px] text-muted" aria-hidden>
            {isFolder ? (open ? "▾" : "▸") : ""}
          </span>
          <span className="truncate">{node.name}</span>
        </button>
        <span className="hidden shrink-0 gap-0.5 group-focus-within:flex group-hover:flex">
          {isFolder && (
            <>
              <IconButton label={`New note in ${node.name}`} onClick={() => props.onNewNote(node.path)}>
                +
              </IconButton>
              <IconButton label={`New folder in ${node.name}`} onClick={() => props.onNewFolder(node.path)}>
                ⊞
              </IconButton>
            </>
          )}
          <IconButton label={`Rename ${node.name}`} onClick={() => props.onRename(node)}>
            ✎
          </IconButton>
          <IconButton label={`Delete ${node.name}`} onClick={() => props.onDelete(node)}>
            ×
          </IconButton>
        </span>
      </div>
      {open && (node as FolderNode).children.length > 0 && (
        <ul role="group">
          {(node as FolderNode).children.map((child) => (
            <Row key={child.path} node={child} depth={depth + 1} collapsed={collapsed} toggle={toggle} dnd={dnd} {...props} />
          ))}
        </ul>
      )}
    </li>
  );
}

function IconButton({ label, onClick, children }: { label: string; onClick: () => void; children: string }) {
  return (
    <button
      type="button"
      aria-label={label}
      title={label}
      onClick={onClick}
      className="flex h-5 w-5 items-center justify-center rounded text-xs text-muted hover:bg-line hover:text-foreground"
    >
      {children}
    </button>
  );
}

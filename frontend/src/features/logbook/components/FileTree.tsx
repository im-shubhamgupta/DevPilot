"use client";

import { useState } from "react";
import type { FolderNode, TreeNode } from "../tree";

type Props = {
  nodes: TreeNode[];
  activePath: string | null;
  onOpen: (id: number) => void;
  onNewNote: (folder: string) => void;
  onNewFolder: (folder: string) => void;
  onRename: (node: TreeNode) => void;
  onDelete: (node: TreeNode) => void;
};

export function FileTree(props: Props) {
  const [collapsed, setCollapsed] = useState<Set<string>>(() => new Set());

  const toggle = (path: string) =>
    setCollapsed((prev) => {
      const next = new Set(prev);
      if (next.has(path)) next.delete(path);
      else next.add(path);
      return next;
    });

  if (props.nodes.length === 0) {
    return <p className="px-3 py-2 text-sm text-muted">No notes yet. Create your first note.</p>;
  }

  return (
    <ul role="tree" className="py-1 text-sm">
      {props.nodes.map((node) => (
        <Row key={node.path} node={node} depth={0} collapsed={collapsed} toggle={toggle} {...props} />
      ))}
    </ul>
  );
}

type RowProps = Props & {
  node: TreeNode;
  depth: number;
  collapsed: Set<string>;
  toggle: (path: string) => void;
};

function Row({ node, depth, collapsed, toggle, ...props }: RowProps) {
  const isFolder = node.type === "folder";
  const open = isFolder && !collapsed.has(node.path);
  const active = !isFolder && node.path === props.activePath;

  return (
    <li role="treeitem" aria-expanded={isFolder ? open : undefined} aria-selected={active}>
      <div
        className={`group flex items-center gap-1 rounded-md pr-1 ${active ? "bg-accent/15 font-medium" : "hover:bg-hover"}`}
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
            <Row key={child.path} node={child} depth={depth + 1} collapsed={collapsed} toggle={toggle} {...props} />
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

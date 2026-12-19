import type { NoteMeta } from "./types";

export type FolderNode = { type: "folder"; name: string; path: string; children: TreeNode[] };
export type NoteNode = { type: "note"; name: string; path: string; id: number };
export type TreeNode = FolderNode | NoteNode;

const collator = new Intl.Collator(undefined, { numeric: true, sensitivity: "base" });

/** Build a nested, sorted tree (folders first) from the flat lists the API returns. O(n log n). */
export function buildTree(folders: string[], notes: NoteMeta[]): TreeNode[] {
  const root: FolderNode = { type: "folder", name: "", path: "", children: [] };
  const byPath = new Map<string, FolderNode>([["", root]]);

  const folderFor = (path: string): FolderNode => {
    const existing = byPath.get(path);
    if (existing) return existing;
    const slash = path.lastIndexOf("/");
    const parent = folderFor(slash === -1 ? "" : path.slice(0, slash));
    const node: FolderNode = { type: "folder", name: path.slice(slash + 1), path, children: [] };
    parent.children.push(node);
    byPath.set(path, node);
    return node;
  };

  folders.forEach(folderFor);
  for (const note of notes) {
    folderFor(parentPath(note.path)).children.push({ type: "note", name: note.title, path: note.path, id: note.id });
  }

  const sort = (node: FolderNode) => {
    node.children.sort((a, b) => (a.type === b.type ? collator.compare(a.name, b.name) : a.type === "folder" ? -1 : 1));
    node.children.forEach((c) => c.type === "folder" && sort(c));
  };
  sort(root);

  return root.children;
}

export function parentPath(path: string): string {
  const slash = path.lastIndexOf("/");
  return slash === -1 ? "" : path.slice(0, slash);
}

export function joinPath(folder: string, name: string): string {
  return folder ? `${folder}/${name}` : name;
}

/** Lower-case keys a [[link]] can match: title and full path without ".md" (mirrors the backend). */
export function linkKeys(notes: NoteMeta[]): Set<string> {
  const keys = new Set<string>();
  for (const n of notes) {
    keys.add(n.title.toLowerCase());
    keys.add(n.path.replace(/\.md$/i, "").toLowerCase());
  }
  return keys;
}

/** Same normalisation as MarkdownParser::linkKey on the backend. */
export function linkKey(target: string): string {
  return target
    .split(/[|#^]/)[0]
    .replace(/\\/g, "/")
    .replace(/^[\s/]+|[\s/]+$/g, "")
    .replace(/\.md$/i, "")
    .replace(/\/+/g, "/")
    .toLowerCase();
}

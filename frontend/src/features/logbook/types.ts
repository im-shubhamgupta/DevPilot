export type NoteMeta = {
  id: number;
  path: string;
  title: string;
  updated_at: string;
};

export type Note = NoteMeta & {
  hash: string;
  size_bytes: number;
  content?: string;
};

export type VaultTree = {
  folders: string[];
  notes: NoteMeta[];
};

export type SearchResult = NoteMeta & { snippet: string };

export type TagCount = { tag: string; count: number };

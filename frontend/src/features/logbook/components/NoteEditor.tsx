"use client";

import type { EditorView } from "@codemirror/view";
import { useCallback, useDeferredValue, useRef, useState } from "react";
import { usePreference } from "@/features/settings/preferences";
import { VoiceTypingControl } from "@/features/voice/VoiceTypingControl";
import type { LogbookApi } from "../api";
import { useNoteDocument, type SaveStatus } from "../useNoteDocument";
import { CodeEditor } from "./CodeEditor";
import { MarkdownPreview } from "./MarkdownPreview";

type Mode = "edit" | "split" | "preview";

const statusText: Record<SaveStatus, string> = {
  loading: "Loading…",
  saved: "Saved",
  unsaved: "Unsaved",
  saving: "Saving…",
  error: "Not saved",
  conflict: "Conflict",
};

type Props = {
  api: LogbookApi;
  noteId: number;
  knownLinks: Set<string>;
  onOpenLink: (target: string) => void;
  onOpenTag: (tag: string) => void;
};

export function NoteEditor({ api, noteId, knownLinks, onOpenLink, onOpenTag }: Props) {
  const doc = useNoteDocument(api, noteId);
  const [mode, setMode] = useState<Mode>("edit");
  // Rendering the preview can lag behind typing on long notes without blocking the editor.
  const previewSource = useDeferredValue(doc.content);
  const editorView = useRef<EditorView | null>(null);
  const voiceTyping = usePreference("voiceTyping");

  // Spoken text goes in at the cursor, with a space if it would touch the previous word.
  // The editor's change listener then autosaves it like typed text.
  const insertSpoken = useCallback((text: string) => {
    const view = editorView.current;
    if (!view) return;
    const { from } = view.state.selection.main;
    const before = from > 0 ? view.state.sliceDoc(from - 1, from) : "";
    view.dispatch(view.state.replaceSelection(before && !/\s/.test(before) ? ` ${text}` : text));
    view.focus();
  }, []);

  if (!doc.note) {
    return <p className="p-6 text-sm text-muted">{doc.status === "error" ? doc.error : "Loading…"}</p>;
  }

  return (
    <div className="flex h-full min-h-0 flex-col">
      <div className="flex shrink-0 items-center gap-3 border-b border-line px-4 py-2">
        <div className="min-w-0">
          <h1 className="truncate font-semibold">{doc.note.title}</h1>
          <p className="truncate text-xs text-muted">{doc.note.path}</p>
        </div>
        <span
          className={`ml-auto shrink-0 text-xs ${doc.status === "error" || doc.status === "conflict" ? "text-red-600" : "text-muted"}`}
          role="status"
        >
          {statusText[doc.status]}
        </span>
        {!doc.autosave && (
          <button
            type="button"
            onClick={doc.saveNow}
            disabled={doc.status !== "unsaved" && doc.status !== "error"}
            title="Save (Ctrl+S)"
            className="shrink-0 rounded-md border border-line px-2 py-1 text-xs hover:bg-hover disabled:opacity-50"
          >
            Save
          </button>
        )}
        {voiceTyping && mode !== "preview" && <VoiceTypingControl onText={insertSpoken} />}
        <div className="flex shrink-0 rounded-md border border-line text-xs" role="group" aria-label="View mode">
          {(["edit", "split", "preview"] as Mode[]).map((m) => (
            <button
              key={m}
              type="button"
              onClick={() => setMode(m)}
              aria-pressed={mode === m}
              className={`px-2 py-1 capitalize ${mode === m ? "bg-hover font-medium" : ""} ${m === "split" ? "hidden lg:block" : ""}`}
            >
              {m}
            </button>
          ))}
        </div>
      </div>

      {doc.status === "conflict" && (
        <div className="flex flex-wrap items-center gap-2 border-b border-line bg-red-500/10 px-4 py-2 text-sm">
          <span>This note was changed somewhere else. Which version do you want to keep?</span>
          <button type="button" className="rounded border border-line px-2 py-0.5" onClick={doc.reload}>
            Load the other version
          </button>
          <button type="button" className="rounded border border-line px-2 py-0.5" onClick={doc.keepMine}>
            Keep mine
          </button>
        </div>
      )}
      {doc.status === "error" && doc.error && (
        <div className="flex items-center gap-2 border-b border-line bg-red-500/10 px-4 py-2 text-sm">
          <span>{doc.error}</span>
          <button type="button" className="rounded border border-line px-2 py-0.5" onClick={doc.saveNow}>
            Retry
          </button>
        </div>
      )}

      <div className={`grid min-h-0 flex-1 grid-rows-[minmax(0,1fr)] ${mode === "split" ? "lg:grid-cols-2" : ""}`}>
        {mode !== "preview" && (
          <div className={`min-h-0 ${mode === "split" ? "border-r border-line" : ""}`}>
            <CodeEditor
              key={`${noteId}:${doc.revision}`}
              initialValue={doc.content}
              onChange={doc.edit}
              onSave={doc.saveNow}
              viewRef={editorView}
            />
          </div>
        )}
        {mode !== "edit" && (
          <div className="min-h-0 overflow-auto">
            <MarkdownPreview source={previewSource} knownLinks={knownLinks} onOpenLink={onOpenLink} onOpenTag={onOpenTag} />
          </div>
        )}
      </div>
    </div>
  );
}

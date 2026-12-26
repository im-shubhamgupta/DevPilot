"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { ApiError, errorMessage } from "@/lib/api-client";
import { usePreference } from "@/features/settings/preferences";
import type { LogbookApi } from "./api";
import type { Note } from "./types";

export type SaveStatus = "loading" | "saved" | "unsaved" | "saving" | "error" | "conflict";

const AUTOSAVE_DELAY_MS = 800;

/**
 * Loads one note and autosaves edits.
 *
 * - Saves are debounced and never overlap; edits made during a save are saved right after.
 * - Every save sends the hash the editor started from. If the file changed elsewhere the
 *   backend answers NOTE_CONFLICT and autosave pauses until the user picks a version.
 * - Pending edits are flushed when the note is closed and the tab warns before closing.
 * - With the "Autosave notes" setting off, edits are saved only by saveNow (Ctrl+S / Save)
 *   and when the note is closed.
 */
export function useNoteDocument(api: LogbookApi, noteId: number) {
  const [note, setNote] = useState<Note | null>(null);
  const [content, setContent] = useState("");
  const [status, setStatus] = useState<SaveStatus>("loading");
  const [error, setError] = useState<string | null>(null);
  const [revision, setRevision] = useState(0); // bump to remount the editor with fresh content

  const latest = useRef("");
  const saved = useRef("");
  const baseHash = useRef<string | null>(null);
  const saving = useRef(false);
  const conflict = useRef(false);
  const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
  const mounted = useRef(true);
  const autosave = usePreference("autosave");
  const autosaveRef = useRef(autosave);

  useEffect(() => {
    autosaveRef.current = autosave;
  }, [autosave]);

  /** Fetch the note; state is only set in the promise callbacks, so this is safe to start from an effect. */
  const load = useCallback(
    (signal?: AbortSignal) =>
      api.note(noteId, signal).then(
        (loaded) => {
          const text = loaded.content ?? "";
          latest.current = saved.current = text;
          baseHash.current = loaded.hash;
          conflict.current = false;
          setNote(loaded);
          setContent(text);
          setError(null);
          setStatus("saved");
          setRevision((r) => r + 1);
        },
        (e: unknown) => {
          if (e instanceof DOMException && e.name === "AbortError") return;
          setError(errorMessage(e));
          setStatus("error");
        },
      ),
    [api, noteId],
  );

  const save = useCallback(
    async (force = false) => {
      if (timer.current) clearTimeout(timer.current);
      if (saving.current || (conflict.current && !force)) return;
      if (latest.current === saved.current && !force) return;

      saving.current = true;
      if (mounted.current) setStatus("saving");
      let overwrite = force;

      try {
        // Keep going until no edits arrived during the last request.
        do {
          const sending = latest.current;
          const result = await api.saveNote(noteId, sending, overwrite ? null : baseHash.current);
          overwrite = false;
          saved.current = sending;
          baseHash.current = result.hash;
          conflict.current = false;
          if (mounted.current) {
            setNote((n) => (n ? { ...n, ...result } : result));
            setError(null);
          }
        } while (latest.current !== saved.current);

        if (mounted.current) setStatus("saved");
      } catch (e) {
        if (e instanceof ApiError && e.code === "NOTE_CONFLICT") conflict.current = true;
        if (mounted.current) {
          setError(errorMessage(e));
          setStatus(conflict.current ? "conflict" : "error");
        }
      } finally {
        saving.current = false;
      }
    },
    [api, noteId],
  );

  const edit = useCallback(
    (value: string) => {
      latest.current = value;
      setContent(value);
      if (conflict.current) return;
      setStatus(value === saved.current ? "saved" : "unsaved");
      if (timer.current) clearTimeout(timer.current);
      if (autosaveRef.current) timer.current = setTimeout(() => void save(), AUTOSAVE_DELAY_MS);
    },
    [save],
  );

  useEffect(() => {
    mounted.current = true;
    const controller = new AbortController();
    void load(controller.signal);

    const warn = (event: BeforeUnloadEvent) => {
      if (latest.current !== saved.current) event.preventDefault();
    };
    window.addEventListener("beforeunload", warn);

    return () => {
      controller.abort();
      window.removeEventListener("beforeunload", warn);
      mounted.current = false;
      // Flush pending edits when switching notes (not when a conflict is unresolved).
      if (latest.current !== saved.current && !conflict.current) void save();
    };
  }, [load, save]);

  return {
    note,
    content,
    status,
    error,
    revision,
    autosave,
    edit,
    saveNow: () => void save(),
    /** Conflict: overwrite the file with the editor's text. */
    keepMine: () => void save(true),
    /** Conflict: discard local edits and load the file as it is now. */
    reload: () => {
      setStatus("loading");
      void load();
    },
  };
}

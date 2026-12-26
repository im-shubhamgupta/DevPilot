"use client";

import { useCallback, useSyncExternalStore } from "react";

const listeners = new Set<() => void>();

function subscribe(listener: () => void): () => void {
  listeners.add(listener);
  window.addEventListener("storage", listener);
  return () => {
    listeners.delete(listener);
    window.removeEventListener("storage", listener);
  };
}

function read(key: string): string | null {
  try {
    return window.localStorage.getItem(key);
  } catch {
    return null; // storage blocked (private mode): fall back to the default
  }
}

/**
 * A number kept in localStorage (e.g. a panel size), shared by every component using the same key.
 * Returns `initial` on the server, when nothing is stored, or when storage is unavailable.
 */
export function usePersistentNumber(key: string, initial: number): [number, (value: number) => void] {
  const raw = useSyncExternalStore(subscribe, () => read(key), () => null);
  const parsed = raw === null ? Number.NaN : Number(raw);
  const value = Number.isFinite(parsed) ? parsed : initial;

  const save = useCallback(
    (next: number) => {
      try {
        window.localStorage.setItem(key, String(Math.round(next)));
      } catch {
        // Not saved; the size still applies until the page reloads.
      }
      listeners.forEach((l) => l());
    },
    [key],
  );

  return [value, save];
}

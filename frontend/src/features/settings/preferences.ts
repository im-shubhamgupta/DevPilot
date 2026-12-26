"use client";

import { useSyncExternalStore } from "react";

/*
 * Per-browser on/off switches from the Settings page. They are conveniences, so they live
 * in localStorage; every feature works with the defaults when storage is blocked.
 */

export type Preference = "voiceTyping" | "dragAndDrop" | "autosave";

export const PREFERENCES: { key: Preference; label: string; hint: string }[] = [
  { key: "autosave", label: "Autosave notes", hint: "Save while you type. When off, save with Ctrl+S or the Save button." },
  { key: "voiceTyping", label: "Voice typing (mic)", hint: "Show the mic button in the note editor. Chrome and Edge only." },
  { key: "dragAndDrop", label: "Drag and drop", hint: "Move notes and folders by dragging them in the file tree." },
];

const DEFAULTS: Record<Preference, boolean> = { voiceTyping: true, dragAndDrop: true, autosave: true };
const storageKey = (key: Preference) => `devpilot.pref.${key}`;
const listeners = new Set<() => void>();

/** Current value; the default when nothing is saved or storage is blocked. */
export function readPreference(key: Preference): boolean {
  try {
    const saved = window.localStorage.getItem(storageKey(key));
    return saved === null ? DEFAULTS[key] : saved === "1";
  } catch {
    return DEFAULTS[key];
  }
}

/** Change a switch; every component using it updates at once (also in other tabs). */
export function savePreference(key: Preference, value: boolean): void {
  try {
    window.localStorage.setItem(storageKey(key), value ? "1" : "0");
  } catch {
    // Not remembered; listeners still update this page.
  }
  listeners.forEach((l) => l());
}

function subscribe(listener: () => void): () => void {
  listeners.add(listener);
  window.addEventListener("storage", listener);
  return () => {
    listeners.delete(listener);
    window.removeEventListener("storage", listener);
  };
}

/** React hook: the switch's value, re-rendering when it changes. Server render uses the default. */
export function usePreference(key: Preference): boolean {
  return useSyncExternalStore(subscribe, () => readPreference(key), () => DEFAULTS[key]);
}

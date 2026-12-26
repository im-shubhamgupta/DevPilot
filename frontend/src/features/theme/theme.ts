/*
 * Light / dark / system theme. The choice is kept in localStorage and applied as
 * `data-theme` on <html>; "system" removes the attribute so the CSS follows the OS.
 * THEME_SCRIPT runs in <head> before the first paint (no white flash on dark pages).
 */

export type Theme = "system" | "light" | "dark";

export const THEMES: { value: Theme; label: string }[] = [
  { value: "system", label: "System" },
  { value: "light", label: "Light" },
  { value: "dark", label: "Dark" },
];

const STORAGE_KEY = "devpilot.theme";
const listeners = new Set<() => void>();

/** Inline script for the root layout. Constant text: no user data is interpolated. */
export const THEME_SCRIPT = `(function(){try{var t=localStorage.getItem("${STORAGE_KEY}");if(t==="light"||t==="dark")document.documentElement.setAttribute("data-theme",t)}catch(e){}})()`;

/** Saved theme; "system" when nothing valid is saved or storage is blocked. */
export function readTheme(): Theme {
  try {
    const saved = window.localStorage.getItem(STORAGE_KEY);
    return saved === "light" || saved === "dark" ? saved : "system";
  } catch {
    return "system";
  }
}

/** Set the attribute on <html> to match the theme. */
export function applyTheme(theme: Theme): void {
  if (theme === "system") document.documentElement.removeAttribute("data-theme");
  else document.documentElement.setAttribute("data-theme", theme);
}

/** Apply and remember the theme. If storage is blocked it still applies until reload. */
export function saveTheme(theme: Theme): void {
  try {
    if (theme === "system") window.localStorage.removeItem(STORAGE_KEY);
    else window.localStorage.setItem(STORAGE_KEY, theme);
  } catch {
    // Not remembered.
  }
  applyTheme(theme);
  listeners.forEach((l) => l());
}

/** For useSyncExternalStore: notified on changes in this tab and in other tabs. */
export function subscribeTheme(listener: () => void): () => void {
  listeners.add(listener);
  const onStorage = (event: StorageEvent) => {
    if (event.key !== STORAGE_KEY) return;
    applyTheme(readTheme());
    listener();
  };
  window.addEventListener("storage", onStorage);
  return () => {
    listeners.delete(listener);
    window.removeEventListener("storage", onStorage);
  };
}

"use client";

import { useLayoutEffect, useSyncExternalStore } from "react";
import { applyTheme, readTheme, saveTheme, subscribeTheme, THEMES, type Theme } from "./theme";

const next: Record<Theme, Theme> = { system: "light", light: "dark", dark: "system" };

function Icon({ theme }: { theme: Theme }) {
  const common = { "aria-hidden": true, viewBox: "0 0 24 24", className: "h-4 w-4", fill: "none", stroke: "currentColor", strokeWidth: 2 } as const;
  if (theme === "light") {
    return (
      <svg {...common}>
        <circle cx="12" cy="12" r="4" />
        <path d="M12 2v2M12 20v2M4.9 4.9l1.4 1.4M17.7 17.7l1.4 1.4M2 12h2M20 12h2M4.9 19.1l1.4-1.4M17.7 6.3l1.4-1.4" strokeLinecap="round" />
      </svg>
    );
  }
  if (theme === "dark") {
    return (
      <svg {...common}>
        <path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z" strokeLinejoin="round" />
      </svg>
    );
  }
  return (
    <svg {...common}>
      <rect x="3" y="4" width="18" height="12" rx="2" />
      <path d="M8 20h8M12 16v4" strokeLinecap="round" />
    </svg>
  );
}

/** Top-bar button that cycles System → Light → Dark. The choice is remembered in the browser. */
export function ThemeToggle() {
  const theme = useSyncExternalStore(subscribeTheme, readTheme, () => "system" as const);

  // React's dev-mode remount clears the attribute the head script set; put it back before paint.
  useLayoutEffect(() => applyTheme(readTheme()), []);

  const label = THEMES.find((t) => t.value === theme)?.label ?? "System";
  const nextLabel = THEMES.find((t) => t.value === next[theme])?.label;

  return (
    <button
      type="button"
      onClick={() => saveTheme(next[theme])}
      title={`Theme: ${label} (click for ${nextLabel})`}
      aria-label={`Theme: ${label}. Switch to ${nextLabel}.`}
      className="flex items-center gap-1 rounded-md px-2 py-1 hover:bg-hover"
    >
      <Icon theme={theme} />
      <span className="hidden lg:inline">{label}</span>
    </button>
  );
}

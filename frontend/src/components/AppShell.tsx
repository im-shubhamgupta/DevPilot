"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import { useEffect, useRef, useState, useSyncExternalStore, type ReactNode } from "react";
import { AuthProvider, useAuth } from "@/features/auth/AuthProvider";
import { ProjectProvider } from "@/features/projects/ProjectProvider";
import { ProjectSelector } from "@/features/projects/ProjectSelector";
import { ThemeToggle } from "@/features/theme/ThemeToggle";

const modules = [
  { href: "/dashboard", label: "Dashboard", ready: true },
  { href: "/logbook", label: "Logbook", ready: true },
  { href: "/git-review", label: "Git Review", ready: true },
  { href: "/workbench", label: "API Workbench", ready: false },
  { href: "/settings", label: "Settings", ready: true },
];

/** Authenticated layout shared by every DevPilot module: sidebar + top bar. */
export function AppShell({ children }: { children: ReactNode }) {
  return (
    <AuthProvider>
      <ProjectProvider>
        <div className="flex h-dvh overflow-hidden">
          <Sidebar />
          <div className="flex min-w-0 flex-1 flex-col">
            <TopBar />
            <main className="min-h-0 flex-1 overflow-auto">{children}</main>
          </div>
        </div>
      </ProjectProvider>
    </AuthProvider>
  );
}

type SidebarMode = "expanded" | "collapsed" | "hover";

const SIDEBAR_KEY = "devpilot.sidebar";
const sidebarListeners = new Set<() => void>();

function subscribeSidebar(listener: () => void): () => void {
  sidebarListeners.add(listener);
  window.addEventListener("storage", listener);
  return () => {
    sidebarListeners.delete(listener);
    window.removeEventListener("storage", listener);
  };
}

/** Saved sidebar mode; "expanded" when nothing is saved or storage is blocked. */
function readSidebarMode(): SidebarMode {
  try {
    const saved = window.localStorage.getItem(SIDEBAR_KEY);
    return saved === "collapsed" || saved === "hover" ? saved : "expanded";
  } catch {
    return "expanded";
  }
}

function saveSidebarMode(mode: SidebarMode): void {
  try {
    window.localStorage.setItem(SIDEBAR_KEY, mode);
  } catch {
    // Not saved; still applies until reload.
  }
  sidebarListeners.forEach((l) => l());
}

const sidebarModes: { mode: SidebarMode; label: string; hint: string }[] = [
  { mode: "expanded", label: "Keep open", hint: "Always show names" },
  { mode: "collapsed", label: "Collapsed", hint: "Small, icons only" },
  { mode: "hover", label: "Expand on hover", hint: "Opens when the pointer is over it" },
];

/** "API Workbench" -> "AW", "Dashboard" -> "D": the short badge shown when the sidebar is narrow. */
const initials = (label: string) =>
  label
    .split(" ")
    .map((w) => w[0])
    .join("")
    .slice(0, 2)
    .toUpperCase();

/**
 * Module navigation. The hamburger menu picks the mode, remembered in the browser:
 * keep open, collapsed (narrow), or expand on hover (narrow; floats open over the page while hovered or focused).
 */
function Sidebar() {
  const pathname = usePathname();
  const mode = useSyncExternalStore(subscribeSidebar, readSidebarMode, () => "expanded" as const);
  const [hovering, setHovering] = useState(false);
  const [menuOpen, setMenuOpen] = useState(false);
  const leaveTimer = useRef<number | undefined>(undefined);
  const box = useRef<HTMLDivElement>(null);
  const wide = mode === "expanded" || (mode === "hover" && (hovering || menuOpen));

  useEffect(() => {
    if (!menuOpen) return;
    const onDown = (event: MouseEvent) => {
      if (!box.current?.contains(event.target as Node)) setMenuOpen(false);
    };
    const onKey = (event: KeyboardEvent) => {
      if (event.key === "Escape") setMenuOpen(false);
    };
    document.addEventListener("mousedown", onDown);
    document.addEventListener("keydown", onKey);
    return () => {
      document.removeEventListener("mousedown", onDown);
      document.removeEventListener("keydown", onKey);
    };
  }, [menuOpen]);

  useEffect(() => () => window.clearTimeout(leaveTimer.current), []);

  function enter() {
    window.clearTimeout(leaveTimer.current);
    if (mode === "hover") setHovering(true);
  }

  function leave() {
    window.clearTimeout(leaveTimer.current);
    leaveTimer.current = window.setTimeout(() => setHovering(false), 250);
  }

  return (
    <div
      ref={box}
      className={`relative hidden shrink-0 transition-[width] duration-150 md:block ${mode === "expanded" ? "w-48" : "w-14"}`}
      onMouseEnter={enter}
      onMouseLeave={leave}
      onFocus={enter}
      onBlur={(e) => {
        if (!e.currentTarget.contains(e.relatedTarget as Node | null)) leave();
      }}
    >
      <nav
        aria-label="Modules"
        className={`absolute inset-y-0 left-0 z-40 flex flex-col gap-1 overflow-hidden border-r border-line bg-surface p-2 transition-[width] duration-150 ${wide ? "w-48" : "w-14"} ${mode === "hover" && wide ? "shadow-xl" : ""}`}
      >
        <div className="mb-3 flex items-center gap-2">
          <button
            type="button"
            aria-label="Sidebar options"
            aria-haspopup="menu"
            aria-expanded={menuOpen}
            onClick={() => setMenuOpen((open) => !open)}
            className="flex h-9 w-10 shrink-0 items-center justify-center rounded-md hover:bg-hover"
          >
            <svg aria-hidden viewBox="0 0 20 20" className="h-5 w-5" fill="none" stroke="currentColor" strokeWidth="1.8">
              <path d="M3.5 5.5h13M3.5 10h13M3.5 14.5h13" />
            </svg>
          </button>
          {wide && <span className="whitespace-nowrap text-lg font-semibold">DevPilot</span>}
        </div>
        {modules.map((m) => {
          const active = pathname.startsWith(m.href);
          const body = wide ? (
            <span className="truncate">{m.label}</span>
          ) : (
            <span className="flex h-6 w-6 items-center justify-center rounded text-xs font-semibold">{initials(m.label)}</span>
          );
          return m.ready ? (
            <Link
              key={m.href}
              href={m.href}
              title={wide ? undefined : m.label}
              aria-label={wide ? undefined : m.label}
              className={`flex h-9 items-center whitespace-nowrap rounded-md text-sm ${wide ? "px-2" : "w-10 justify-center"} ${active ? "bg-hover font-medium" : "hover:bg-hover"}`}
            >
              {body}
            </Link>
          ) : (
            <span
              key={m.href}
              title={`${m.label} (coming soon)`}
              className={`flex h-9 items-center whitespace-nowrap text-sm text-muted ${wide ? "justify-between px-2" : "w-10 justify-center"}`}
            >
              {body}
              {wide && <span className="text-[10px] uppercase">soon</span>}
            </span>
          );
        })}
      </nav>

      {menuOpen && (
        <div role="menu" aria-label="Sidebar mode" className="absolute left-2 top-12 z-50 w-56 rounded-md border border-line bg-surface p-1 shadow-xl">
          {sidebarModes.map((o) => (
            <button
              key={o.mode}
              type="button"
              role="menuitemradio"
              aria-checked={mode === o.mode}
              onClick={() => {
                saveSidebarMode(o.mode);
                setMenuOpen(false);
                setHovering(false);
              }}
              className="flex w-full items-start gap-2 rounded px-2 py-1.5 text-left text-sm hover:bg-hover"
            >
              <span className="w-4 shrink-0 text-accent">{mode === o.mode ? "✓" : ""}</span>
              <span>
                <span className="block">{o.label}</span>
                <span className="block text-xs text-muted">{o.hint}</span>
              </span>
            </button>
          ))}
        </div>
      )}
    </div>
  );
}

function TopBar() {
  const { user, logout } = useAuth();
  const pathname = usePathname();

  return (
    <header className="flex h-12 shrink-0 items-center gap-3 border-b border-line bg-surface px-4">
      <Link href={pathname.startsWith("/logbook") ? "/dashboard" : "/logbook"} className="text-sm font-medium md:hidden">
        {pathname.startsWith("/logbook") ? "Dashboard" : "Logbook"}
      </Link>
      {/* Projects group Logbook notes; other modules don't use them. */}
      {pathname.startsWith("/logbook") && <ProjectSelector />}
      <div className="ml-auto flex items-center gap-3 text-sm">
        <ThemeToggle />
        <span className="hidden text-muted sm:inline">{user?.name}</span>
        <button type="button" onClick={logout} className="rounded-md px-2 py-1 hover:bg-hover">
          Log out
        </button>
      </div>
    </header>
  );
}

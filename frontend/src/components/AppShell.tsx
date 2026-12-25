"use client";

import Link from "next/link";
import { usePathname } from "next/navigation";
import type { ReactNode } from "react";
import { AuthProvider, useAuth } from "@/features/auth/AuthProvider";
import { ProjectProvider } from "@/features/projects/ProjectProvider";
import { ProjectSelector } from "@/features/projects/ProjectSelector";

const modules = [
  { href: "/dashboard", label: "Dashboard", ready: true },
  { href: "/logbook", label: "Logbook", ready: true },
  { href: "/git-review", label: "Git Review", ready: true },
  { href: "/workbench", label: "API Workbench", ready: false },
  { href: "/settings", label: "Settings", ready: false },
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

function Sidebar() {
  const pathname = usePathname();

  return (
    <nav className="hidden w-48 shrink-0 flex-col gap-1 border-r border-line bg-surface p-3 md:flex" aria-label="Modules">
      <span className="mb-3 px-2 text-lg font-semibold">DevPilot</span>
      {modules.map((m) =>
        m.ready ? (
          <Link
            key={m.href}
            href={m.href}
            className={`rounded-md px-2 py-1.5 text-sm ${pathname.startsWith(m.href) ? "bg-hover font-medium" : "hover:bg-hover"}`}
          >
            {m.label}
          </Link>
        ) : (
          <span key={m.href} className="flex items-center justify-between px-2 py-1.5 text-sm text-muted">
            {m.label}
            <span className="text-[10px] uppercase">soon</span>
          </span>
        ),
      )}
    </nav>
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
      <ProjectSelector />
      <div className="ml-auto flex items-center gap-3 text-sm">
        <span className="hidden text-muted sm:inline">{user?.name}</span>
        <button type="button" onClick={logout} className="rounded-md px-2 py-1 hover:bg-hover">
          Log out
        </button>
      </div>
    </header>
  );
}

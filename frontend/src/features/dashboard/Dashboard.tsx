"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { useAuth } from "@/features/auth/AuthProvider";
import { authApi } from "@/features/auth/api";
import { useProjects } from "@/features/projects/ProjectProvider";
import { CreateProjectForm } from "@/features/projects/ProjectSelector";

export function Dashboard() {
  const { user } = useAuth();
  const { current, projects } = useProjects();
  const [backend, setBackend] = useState("checking…");

  useEffect(() => {
    authApi
      .health()
      .then((h) => setBackend(h.status === "ok" ? "OK" : h.status))
      .catch(() => setBackend("unreachable"));
  }, []);

  return (
    <div className="mx-auto flex max-w-3xl flex-col gap-6 p-6">
      <div>
        <h1 className="text-2xl font-semibold">Welcome, {user?.name}</h1>
        <p className="text-sm text-muted">Backend: {backend}</p>
      </div>

      {projects.length === 0 ? (
        <section className="rounded-xl border border-line bg-surface p-5">
          <h2 className="mb-1 font-medium">Create your first project</h2>
          <p className="mb-3 text-sm text-muted">Projects group your notes and, later, your API requests.</p>
          <CreateProjectForm />
        </section>
      ) : (
        <section className="grid gap-4 sm:grid-cols-2">
          <Link href="/logbook" className="rounded-xl border border-line bg-surface p-5 hover:border-accent">
            <h2 className="font-medium">Logbook</h2>
            <p className="text-sm text-muted">Notes, links and tags for {current?.name}.</p>
          </Link>
          <div className="rounded-xl border border-dashed border-line p-5 text-muted">
            <h2 className="font-medium">API Workbench</h2>
            <p className="text-sm">Coming soon.</p>
          </div>
        </section>
      )}

      {projects.length > 0 && (
        <section className="rounded-xl border border-line bg-surface p-5">
          <h2 className="mb-3 font-medium">New project</h2>
          <CreateProjectForm />
        </section>
      )}
    </div>
  );
}

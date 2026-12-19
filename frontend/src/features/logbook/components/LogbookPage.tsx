"use client";

import dynamic from "next/dynamic";
import { useProjects } from "@/features/projects/ProjectProvider";
import { CreateProjectForm } from "@/features/projects/ProjectSelector";

// The editor bundle (CodeMirror, markdown-it, DOMPurify) is browser-only and loaded on demand.
const LogbookView = dynamic(() => import("./LogbookView").then((m) => m.LogbookView), {
  ssr: false,
  loading: () => <p className="p-6 text-sm text-muted">Loading Logbook…</p>,
});

export function LogbookPage() {
  const { current, error } = useProjects();

  if (error) return <p className="p-6 text-sm text-red-600">{error}</p>;
  if (!current) {
    return (
      <div className="flex flex-col gap-3 p-6">
        <p className="text-sm text-muted">Create a project to start your Logbook.</p>
        <CreateProjectForm />
      </div>
    );
  }

  // key: switching projects starts a fresh view (and flushes unsaved edits of the old one).
  return <LogbookView key={current.id} project={current} />;
}

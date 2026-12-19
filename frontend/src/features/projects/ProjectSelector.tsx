"use client";

import { useState, type FormEvent } from "react";
import { errorMessage } from "@/lib/api-client";
import { Button } from "@/components/ui/Button";
import { Input } from "@/components/ui/Input";
import { useProjects } from "./ProjectProvider";

export function ProjectSelector() {
  const { projects, current, select } = useProjects();

  if (projects.length === 0) return <span className="text-sm text-muted">No project yet</span>;

  return (
    <select
      aria-label="Project"
      className="rounded-md border border-line bg-surface px-2 py-1 text-sm"
      value={current?.id ?? ""}
      onChange={(e) => select(Number(e.target.value))}
    >
      {projects.map((p) => (
        <option key={p.id} value={p.id}>
          {p.name}
        </option>
      ))}
    </select>
  );
}

/** Small inline form to create a project (used on the dashboard and when none exists). */
export function CreateProjectForm() {
  const { create } = useProjects();
  const [name, setName] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [busy, setBusy] = useState(false);

  async function submit(event: FormEvent) {
    event.preventDefault();
    if (!name.trim()) return;
    setBusy(true);
    setError(null);
    try {
      await create(name.trim());
      setName("");
    } catch (e) {
      setError(errorMessage(e));
    } finally {
      setBusy(false);
    }
  }

  return (
    <form onSubmit={submit} className="flex flex-wrap items-center gap-2">
      <Input placeholder="New project name" value={name} maxLength={120} onChange={(e) => setName(e.target.value)} />
      <Button type="submit" disabled={busy || !name.trim()}>
        Create project
      </Button>
      {error && <p className="w-full text-sm text-red-600">{error}</p>}
    </form>
  );
}

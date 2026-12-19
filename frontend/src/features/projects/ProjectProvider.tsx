"use client";

import { createContext, useCallback, useContext, useEffect, useState, type ReactNode } from "react";
import { errorMessage } from "@/lib/api-client";
import { projectsApi } from "./api";
import type { Project } from "./types";

const STORAGE_KEY = "devpilot.projectId";

type ProjectState = {
  projects: Project[];
  current: Project | null;
  select: (id: number) => void;
  create: (name: string) => Promise<void>;
  error: string | null;
};

const ProjectContext = createContext<ProjectState | null>(null);

function rememberedId(): number | null {
  try {
    const value = Number(localStorage.getItem(STORAGE_KEY));
    return Number.isInteger(value) && value > 0 ? value : null;
  } catch {
    return null;
  }
}

function remember(id: number) {
  try {
    localStorage.setItem(STORAGE_KEY, String(id));
  } catch {
    // Storage can be blocked (private mode); selection then lasts for this page only.
  }
}

/** Loads the user's projects and keeps the selected one (remembered per browser). */
export function ProjectProvider({ children }: { children: ReactNode }) {
  const [projects, setProjects] = useState<Project[]>([]);
  const [currentId, setCurrentId] = useState<number | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    projectsApi
      .list()
      .then((list) => {
        setProjects(list);
        const saved = rememberedId();
        setCurrentId(list.find((p) => p.id === saved)?.id ?? list[0]?.id ?? null);
      })
      .catch((e: unknown) => setError(errorMessage(e)));
  }, []);

  const select = useCallback((id: number) => {
    setCurrentId(id);
    remember(id);
  }, []);

  const create = useCallback(
    async (name: string) => {
      const project = await projectsApi.create(name);
      setProjects((list) => [...list, project].sort((a, b) => a.name.localeCompare(b.name)));
      select(project.id);
    },
    [select],
  );

  const current = projects.find((p) => p.id === currentId) ?? null;

  return (
    <ProjectContext.Provider value={{ projects, current, select, create, error }}>{children}</ProjectContext.Provider>
  );
}

export function useProjects(): ProjectState {
  const ctx = useContext(ProjectContext);
  if (!ctx) throw new Error("useProjects must be used inside <ProjectProvider>.");
  return ctx;
}

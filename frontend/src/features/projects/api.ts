import { api } from "@/lib/api-client";
import type { Project } from "./types";

export const projectsApi = {
  list: () => api<Project[]>("/projects"),
  create: (name: string) => api<Project>("/projects", { method: "POST", body: { name } }),
};

import { api } from "@/lib/api-client";
import type { User } from "./types";

export const authApi = {
  /** `login` is an email address or a mobile number. */
  login: (login: string, password: string) =>
    api<User>("/auth/login", { method: "POST", body: { login, password } }),
  me: () => api<User>("/auth/me"),
  logout: () => api<void>("/auth/logout", { method: "POST" }),
  health: () => api<{ status: string; database: string }>("/health"),
};

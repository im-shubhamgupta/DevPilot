import { api } from "@/lib/api-client";
import type { ConfidentialInfo, LoginLog, LoginLogStatus, SystemAbout } from "./types";

/** Admin-only Settings endpoints (backend `SettingsController`, `LoginLogController`). */
export const settingsApi = {
  about: (signal?: AbortSignal) => api<SystemAbout>("/admin/settings", { signal }),
  /** Throws ApiError: 422 wrong password, 429 TOO_MANY_ATTEMPTS. */
  unlock: (password: string) =>
    api<{ unlocked_until: string }>("/admin/settings/unlock", { method: "POST", body: { password } }),
  /** Throws ApiError 403 SETTINGS_LOCKED when the unlock has ended. */
  confidential: (signal?: AbortSignal) => api<ConfidentialInfo>("/admin/settings/confidential", { signal }),
  lock: () => api<void>("/admin/settings/lock", { method: "POST" }),
  /** 50 rows per page, newest first. */
  loginLogs: (page: number, status: LoginLogStatus | null, signal?: AbortSignal) => {
    const query = new URLSearchParams({ page: String(page) });
    if (status) query.set("status", status);
    return api<LoginLog[]>(`/admin/login-logs?${query}`, { signal });
  },
};

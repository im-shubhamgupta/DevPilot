"use client";

import { useEffect, useState } from "react";
import { Button } from "@/components/ui/Button";
import { errorMessage } from "@/lib/api-client";
import { settingsApi } from "../api";
import type { LoginLog, LoginLogStatus } from "../types";
import { Section } from "./SettingsPage";

const PAGE_SIZE = 50; // matches the backend

const dateTime = new Intl.DateTimeFormat(undefined, { dateStyle: "medium", timeStyle: "short" });
const time = new Intl.DateTimeFormat(undefined, { timeStyle: "short" });

/** 3725 → "1h 2m", 95 → "1m 35s". */
function formatDuration(seconds: number): string {
  const h = Math.floor(seconds / 3600);
  const m = Math.floor((seconds % 3600) / 60);
  const s = seconds % 60;
  if (h > 0) return `${h}h ${m}m`;
  if (m > 0) return `${m}m ${s}s`;
  return `${s}s`;
}

/** "Mozilla/5.0 (X11; Linux x86_64) ... Chrome/152..." → "Chrome · Linux". */
function shortBrowser(agent: string | null): string {
  if (!agent) return "—";
  const browser = /Edg\//.test(agent)
    ? "Edge"
    : /Firefox\//.test(agent)
      ? "Firefox"
      : /Chrome\//.test(agent)
        ? "Chrome"
        : /Safari\//.test(agent)
          ? "Safari"
          : "Other";
  const os = /Windows/.test(agent) ? "Windows" : /Android/.test(agent) ? "Android" : /iPhone|iPad|Mac OS/.test(agent) ? "Apple" : /Linux/.test(agent) ? "Linux" : "";
  return os ? `${browser} · ${os}` : browser;
}

/** Every login attempt and how long each session lasted. */
export function LoginLogSection() {
  const [rows, setRows] = useState<LoginLog[] | null>(null);
  const [page, setPage] = useState(1);
  const [status, setStatus] = useState<LoginLogStatus | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    const controller = new AbortController();
    settingsApi
      .loginLogs(page, status, controller.signal)
      .then((data) => {
        setRows(data);
        setError(null);
      })
      .catch((e: unknown) => {
        if (e instanceof DOMException && e.name === "AbortError") return;
        setError(errorMessage(e));
      });
    return () => controller.abort();
  }, [page, status]);

  return (
    <Section title="Login log" hint="Every login attempt, newest first. Duration is until logout, or until the last activity if the browser was just closed.">
      <div className="mb-3 flex items-center gap-2 text-sm">
        <label className="flex items-center gap-2">
          Show
          <select
            value={status ?? ""}
            onChange={(e) => {
              setPage(1);
              setStatus((e.target.value || null) as LoginLogStatus | null);
            }}
            className="rounded-md border border-line bg-surface px-2 py-1"
          >
            <option value="">All attempts</option>
            <option value="success">Successful</option>
            <option value="failed">Failed</option>
          </select>
        </label>
      </div>

      {error && (
        <p role="alert" className="mb-2 text-sm text-red-600">
          {error}
        </p>
      )}
      {!rows && !error && <p className="text-sm text-muted">Loading…</p>}
      {rows && rows.length === 0 && <p className="text-sm text-muted">{page > 1 ? "No older attempts." : "No login attempts yet."}</p>}

      {rows && rows.length > 0 && (
        <div className="overflow-x-auto">
          <table className="w-full min-w-[640px] text-left text-sm">
            <thead className="border-b border-line text-xs text-muted">
              <tr>
                <th className="py-2 pr-3 font-medium">Login time</th>
                <th className="py-2 pr-3 font-medium">User</th>
                <th className="py-2 pr-3 font-medium">Result</th>
                <th className="py-2 pr-3 font-medium">Stayed</th>
                <th className="py-2 pr-3 font-medium">Ended</th>
                <th className="py-2 pr-3 font-medium">IP · Browser</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-line">
              {rows.map((r) => (
                <tr key={r.id}>
                  <td className="py-2 pr-3 whitespace-nowrap">{dateTime.format(new Date(r.logged_in_at))}</td>
                  <td className="py-2 pr-3">
                    <span className="block">{r.user?.name ?? "Unknown"}</span>
                    <span className="block text-xs text-muted">{r.email}</span>
                  </td>
                  <td className="py-2 pr-3">
                    <span
                      className={`rounded-full px-2 py-0.5 text-xs ${r.status === "success" ? "bg-accent/15 text-accent" : "bg-red-500/15 text-red-600"}`}
                    >
                      {r.status === "success" ? "Success" : "Failed"}
                    </span>
                  </td>
                  <td className="py-2 pr-3 whitespace-nowrap">{r.duration_seconds === null ? "—" : formatDuration(r.duration_seconds)}</td>
                  <td className="py-2 pr-3 whitespace-nowrap text-xs">
                    {r.status !== "success"
                      ? "—"
                      : r.logged_out_at
                        ? `Logged out ${time.format(new Date(r.logged_out_at))}`
                        : `Last seen ${r.last_activity_at ? time.format(new Date(r.last_activity_at)) : "—"}`}
                  </td>
                  <td className="py-2 pr-3 text-xs">
                    <span className="block">{r.ip_address ?? "—"}</span>
                    <span className="block text-muted">{shortBrowser(r.user_agent)}</span>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      )}

      {rows && (page > 1 || rows.length === PAGE_SIZE) && (
        <div className="mt-3 flex items-center gap-2 text-sm">
          <Button variant="secondary" disabled={page === 1} onClick={() => setPage((p) => p - 1)}>
            Newer
          </Button>
          <span className="text-muted">Page {page}</span>
          <Button variant="secondary" disabled={rows.length < PAGE_SIZE} onClick={() => setPage((p) => p + 1)}>
            Older
          </Button>
        </div>
      )}
    </Section>
  );
}

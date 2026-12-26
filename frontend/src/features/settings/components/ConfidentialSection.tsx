"use client";

import { useEffect, useRef, useState, type FormEvent } from "react";
import { Button } from "@/components/ui/Button";
import { Input } from "@/components/ui/Input";
import { ApiError, errorMessage } from "@/lib/api-client";
import { settingsApi } from "../api";
import type { ConfidentialInfo } from "../types";
import { InfoList, Section } from "./SettingsPage";

const pathLabels: Record<string, string> = {
  application: "Application folder",
  storage: "Storage folder",
  logbook_vaults: "Logbook vaults",
  logs: "Log files",
};

/**
 * Database connection and server paths, hidden until the admin re-enters their password.
 * Values live only in component state: never in browser storage. They are hidden again when
 * the unlock time ends, when the user presses Hide, or when they leave the page.
 */
export function ConfidentialSection() {
  const [info, setInfo] = useState<ConfidentialInfo | null>(null);
  const [password, setPassword] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [now, setNow] = useState(() => Date.now());
  const unlocked = useRef(false);

  const endsAt = info ? Date.parse(info.unlocked_until) : 0;
  const secondsLeft = Math.max(0, Math.ceil((endsAt - now) / 1000));

  // Countdown; hides the values when the unlock ends.
  useEffect(() => {
    if (!info) return;
    const timer = window.setInterval(() => {
      const t = Date.now();
      setNow(t);
      if (t >= endsAt) setInfo(null);
    }, 1000);
    return () => window.clearInterval(timer);
  }, [info, endsAt]);

  // Leaving the page locks it on the server too.
  useEffect(
    () => () => {
      if (unlocked.current) void settingsApi.lock().catch(() => undefined);
    },
    [],
  );

  async function unlock(event: FormEvent) {
    event.preventDefault();
    setBusy(true);
    setError(null);
    try {
      await settingsApi.unlock(password);
      unlocked.current = true;
      setPassword("");
      setNow(Date.now());
      setInfo(await settingsApi.confidential());
    } catch (e) {
      setError(e instanceof ApiError && e.status === 422 ? "The password is incorrect." : errorMessage(e));
    } finally {
      setBusy(false);
    }
  }

  function hide() {
    setInfo(null);
    unlocked.current = false;
    void settingsApi.lock().catch(() => undefined);
  }

  if (!info) {
    return (
      <Section title="Confidential details" hint="Database connection and server paths. Enter your login password to show them for 5 minutes.">
        <form onSubmit={unlock} className="flex flex-wrap items-center gap-2">
          <Input
            type="password"
            autoComplete="current-password"
            required
            maxLength={255}
            placeholder="Your password"
            aria-label="Your password"
            value={password}
            onChange={(e) => setPassword(e.target.value)}
            className="w-64 max-w-full"
          />
          <Button type="submit" disabled={busy}>
            {busy ? "Checking…" : "Show"}
          </Button>
        </form>
        {error && (
          <p role="alert" className="mt-2 text-sm text-red-600">
            {error}
          </p>
        )}
        <p className="mt-2 text-xs text-muted">Passwords and secret keys are never shown here. Every attempt is logged.</p>
      </Section>
    );
  }

  const minutes = Math.floor(secondsLeft / 60);
  const seconds = String(secondsLeft % 60).padStart(2, "0");

  return (
    <Section title="Confidential details">
      <div className="mb-3 flex flex-wrap items-center gap-2 text-sm">
        <span className="text-muted" role="timer">
          Hides in {minutes}:{seconds}
        </span>
        <Button variant="secondary" onClick={hide} className="ml-auto">
          Hide now
        </Button>
      </div>
      <InfoList
        rows={[
          { label: "Database host", value: <Copyable text={info.database.host} /> },
          { label: "Database port", value: <Copyable text={info.database.port} /> },
          { label: "Database name", value: <Copyable text={info.database.name} /> },
          { label: "Database user", value: <Copyable text={info.database.username} /> },
          ...Object.entries(info.paths).map(([key, path]) => ({
            label: pathLabels[key] ?? key,
            value: <Copyable text={path} />,
          })),
        ]}
      />
    </Section>
  );
}

function Copyable({ text }: { text: string }) {
  const [copied, setCopied] = useState(false);

  async function copy() {
    try {
      await navigator.clipboard.writeText(text);
      setCopied(true);
      window.setTimeout(() => setCopied(false), 1500);
    } catch {
      // Clipboard blocked: the value is still visible to select by hand.
    }
  }

  return (
    <span className="flex items-start gap-2">
      <code className="min-w-0 break-all font-mono text-xs">{text || "—"}</code>
      {text && (
        <button type="button" onClick={copy} className="shrink-0 rounded px-1 text-xs text-accent hover:bg-hover" aria-label={`Copy ${text}`}>
          {copied ? "Copied" : "Copy"}
        </button>
      )}
    </span>
  );
}

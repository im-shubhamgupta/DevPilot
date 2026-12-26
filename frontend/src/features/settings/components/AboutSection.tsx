"use client";

import nextPackage from "next/package.json";
import { useEffect, useState, version as reactVersion } from "react";
import { errorMessage } from "@/lib/api-client";
import appPackage from "../../../../package.json";
import { settingsApi } from "../api";
import type { SystemAbout } from "../types";
import { InfoList, Section } from "./SettingsPage";

/** Versions of every part, read live: frontend from the bundle, backend and database from the API. */
export function AboutSection() {
  const [about, setAbout] = useState<SystemAbout | null>(null);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    const controller = new AbortController();
    settingsApi
      .about(controller.signal)
      .then(setAbout)
      .catch((e: unknown) => {
        if (e instanceof DOMException && e.name === "AbortError") return;
        setError(errorMessage(e));
      });
    return () => controller.abort();
  }, []);

  const backendRows = about
    ? [
        { label: "Backend", value: `${about.backend} ${about.laravel}` },
        { label: "PHP", value: about.php },
        { label: "Database", value: `${about.database.engine} ${about.database.version}` },
        { label: "Environment", value: about.environment },
        { label: "Debug mode", value: about.debug ? "On (development only)" : "Off" },
        { label: "Time zone", value: about.timezone },
      ]
    : [];

  return (
    <Section title="About this software" hint="Read from the running system.">
      <InfoList
        rows={[
          { label: "DevPilot", value: appPackage.version },
          { label: "Frontend", value: `Next.js ${nextPackage.version} · React ${reactVersion}` },
          ...backendRows,
        ]}
      />
      {!about && <p className="mt-2 text-sm text-muted">{error ?? "Loading backend details…"}</p>}
    </Section>
  );
}

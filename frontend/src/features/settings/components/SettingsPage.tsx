"use client";

import type { ReactNode } from "react";
import { useAuth } from "@/features/auth/AuthProvider";
import { AboutSection } from "./AboutSection";
import { ConfidentialSection } from "./ConfidentialSection";
import { LoginLogSection } from "./LoginLogSection";
import { PreferencesSection } from "./PreferencesSection";

/** Settings: preferences for everyone; system details, confidential values and the login log for admins. */
export function SettingsPage() {
  const { user } = useAuth();

  return (
    <div className="mx-auto flex max-w-4xl flex-col gap-6 p-4 sm:p-6">
      <h1 className="text-2xl font-semibold">Settings</h1>
      <PreferencesSection />
      {user?.is_admin && (
        <>
          <AboutSection />
          <ConfidentialSection />
          <LoginLogSection />
        </>
      )}
    </div>
  );
}

/** Card with a heading, shared by the sections. */
export function Section({ title, hint, children }: { title: string; hint?: string; children: ReactNode }) {
  return (
    <section className="rounded-xl border border-line bg-surface p-4 sm:p-5">
      <h2 className="font-medium">{title}</h2>
      {hint && <p className="mb-3 text-sm text-muted">{hint}</p>}
      <div className={hint ? "" : "mt-3"}>{children}</div>
    </section>
  );
}

/** Two-column label/value list. */
export function InfoList({ rows }: { rows: { label: string; value: ReactNode }[] }) {
  return (
    <dl className="grid grid-cols-1 gap-x-6 gap-y-2 text-sm sm:grid-cols-[12rem_1fr]">
      {rows.map((r) => (
        <div key={r.label} className="contents">
          <dt className="text-muted">{r.label}</dt>
          <dd className="min-w-0 break-words">{r.value}</dd>
        </div>
      ))}
    </dl>
  );
}

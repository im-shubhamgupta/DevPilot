"use client";

import { useSyncExternalStore } from "react";
import { readTheme, saveTheme, subscribeTheme, THEMES } from "@/features/theme/theme";
import { PREFERENCES, savePreference, usePreference, type Preference } from "../preferences";
import { Section } from "./SettingsPage";

/** On/off switches and the theme. Saved in this browser and applied at once. */
export function PreferencesSection() {
  const theme = useSyncExternalStore(subscribeTheme, readTheme, () => "system" as const);

  return (
    <Section title="Preferences" hint="Saved in this browser. Changes apply immediately.">
      <div className="flex flex-col divide-y divide-line">
        <div className="flex flex-wrap items-center justify-between gap-3 py-3">
          <div>
            <p className="text-sm font-medium">Theme</p>
            <p className="text-xs text-muted">System follows your computer&apos;s light/dark setting.</p>
          </div>
          <div className="flex rounded-md border border-line text-sm" role="radiogroup" aria-label="Theme">
            {THEMES.map((t) => (
              <button
                key={t.value}
                type="button"
                role="radio"
                aria-checked={theme === t.value}
                onClick={() => saveTheme(t.value)}
                className={`px-3 py-1 ${theme === t.value ? "bg-accent text-white" : "hover:bg-hover"}`}
              >
                {t.label}
              </button>
            ))}
          </div>
        </div>
        {PREFERENCES.map((p) => (
          <Switch key={p.key} pref={p.key} label={p.label} hint={p.hint} />
        ))}
      </div>
    </Section>
  );
}

function Switch({ pref, label, hint }: { pref: Preference; label: string; hint: string }) {
  const on = usePreference(pref);

  return (
    <div className="flex items-center justify-between gap-3 py-3">
      <div>
        <p className="text-sm font-medium">{label}</p>
        <p className="text-xs text-muted">{hint}</p>
      </div>
      <button
        type="button"
        role="switch"
        aria-checked={on}
        aria-label={label}
        onClick={() => savePreference(pref, !on)}
        className={`relative h-6 w-11 shrink-0 rounded-full transition-colors ${on ? "bg-accent" : "bg-line"}`}
      >
        <span
          aria-hidden
          className={`absolute top-0.5 h-5 w-5 rounded-full bg-white shadow transition-[left] ${on ? "left-[22px]" : "left-0.5"}`}
        />
      </button>
    </div>
  );
}

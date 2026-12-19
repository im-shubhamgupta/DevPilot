"use client";

import { useVoiceTyping, VOICE_LANGUAGES } from "./useVoiceTyping";

type Props = {
  /** Receives each finished spoken phrase. */
  onText: (text: string) => void;
};

/** Mic button + language picker. Shows what is being heard and any error. */
export function VoiceTypingControl({ onText }: Props) {
  const voice = useVoiceTyping(onText);

  if (!voice.supported) {
    return (
      <span className="shrink-0 text-xs text-muted" title="Voice typing works in Chrome and Edge.">
        Mic not supported
      </span>
    );
  }

  return (
    <div className="flex shrink-0 items-center gap-1 text-xs">
      {voice.listening && voice.interim && (
        <span className="hidden max-w-48 truncate italic text-muted md:inline" aria-live="polite">
          {voice.interim}
        </span>
      )}
      {voice.error && (
        <span className="max-w-56 truncate text-red-600" role="alert" title={voice.error}>
          {voice.error}
        </span>
      )}
      <select
        value={voice.language}
        onChange={(e) => voice.setLanguage(e.target.value)}
        aria-label="Voice typing language"
        className="rounded-md border border-line bg-transparent px-1 py-1"
      >
        {VOICE_LANGUAGES.map((l) => (
          <option key={l.code} value={l.code}>
            {l.label}
          </option>
        ))}
      </select>
      <button
        type="button"
        onClick={voice.toggle}
        aria-pressed={voice.listening}
        aria-label={voice.listening ? "Stop voice typing" : "Start voice typing"}
        title={voice.listening ? "Stop voice typing" : "Start voice typing"}
        className={`flex items-center gap-1 rounded-md border px-2 py-1 ${
          voice.listening ? "animate-pulse border-red-600 bg-red-600 text-white" : "border-line hover:bg-hover"
        }`}
      >
        <svg aria-hidden="true" viewBox="0 0 24 24" className="h-3.5 w-3.5" fill="none" stroke="currentColor" strokeWidth="2">
          <rect x="9" y="3" width="6" height="11" rx="3" />
          <path d="M5 11a7 7 0 0 0 14 0M12 18v3" strokeLinecap="round" />
        </svg>
        {voice.listening ? "Listening…" : "Mic"}
      </button>
    </div>
  );
}

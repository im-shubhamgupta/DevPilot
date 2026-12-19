"use client";

import { useCallback, useEffect, useRef, useState, useSyncExternalStore } from "react";

/*
 * Voice typing with the browser's built-in Web Speech API (decision D-014).
 * Works in Chrome and Edge, needs HTTPS or localhost, and those browsers send
 * the audio to their own speech service. Replace this hook to switch to a
 * self-hosted engine (for example Whisper) without changing the callers.
 */

// TypeScript's DOM types ship the result types but not the recognizer itself.
type Recognizer = {
  lang: string;
  continuous: boolean;
  interimResults: boolean;
  onresult: ((event: { resultIndex: number; results: SpeechRecognitionResultList }) => void) | null;
  onerror: ((event: { error: string }) => void) | null;
  onend: (() => void) | null;
  start: () => void;
  stop: () => void;
  abort: () => void;
};
type RecognizerConstructor = new () => Recognizer;

export const VOICE_LANGUAGES = [
  { code: "en-IN", label: "English (India)" },
  { code: "hi-IN", label: "हिन्दी (Hindi)" },
  { code: "en-US", label: "English (US)" },
] as const;

const LANGUAGE_KEY = "devpilot.voice.lang";

const errorText: Record<string, string> = {
  "not-allowed": "Microphone permission was denied. Allow it in the browser's site settings.",
  "service-not-allowed": "Voice typing is blocked by the browser. It needs HTTPS or localhost.",
  "audio-capture": "No microphone was found.",
  network: "Voice typing needs an internet connection.",
  "language-not-supported": "This language is not supported by the browser.",
};

function recognizerConstructor(): RecognizerConstructor | null {
  if (typeof window === "undefined") return null;
  const w = window as unknown as { SpeechRecognition?: RecognizerConstructor; webkitSpeechRecognition?: RecognizerConstructor };
  return w.SpeechRecognition ?? w.webkitSpeechRecognition ?? null;
}

function readLanguage(): string {
  try {
    const saved = localStorage.getItem(LANGUAGE_KEY);
    if (VOICE_LANGUAGES.some((l) => l.code === saved)) return saved as string;
  } catch {
    // Storage blocked (private mode): fall back to the default.
  }
  return VOICE_LANGUAGES[0].code;
}

const noopSubscribe = () => () => {};

/**
 * Speech-to-text for an editor.
 *
 * @param onText Called with each finished phrase (already trimmed). Not called for interim guesses.
 * @returns `supported` (false on the server and in browsers without the API), `listening`,
 *   `interim` (the phrase being spoken, for display), `error` (readable message or null),
 *   `language` / `setLanguage`, and `toggle` / `stop`.
 *
 * Chrome ends recognition after a pause; while the user has the mic switched on it is
 * restarted automatically. A permission or device error switches the mic off.
 */
export function useVoiceTyping(onText: (text: string) => void) {
  const supported = useSyncExternalStore(noopSubscribe, () => recognizerConstructor() !== null, () => false);
  const [listening, setListening] = useState(false);
  const [interim, setInterim] = useState("");
  const [error, setError] = useState<string | null>(null);
  const [language, setLanguageState] = useState<string>(VOICE_LANGUAGES[0].code);

  const recognizer = useRef<Recognizer | null>(null);
  const wanted = useRef(false); // the user wants the mic on
  const onTextRef = useRef(onText);

  useEffect(() => {
    onTextRef.current = onText;
  });

  useEffect(() => {
    // Read after mount so server and client render the same first frame.
    // eslint-disable-next-line react-hooks/set-state-in-effect
    setLanguageState(readLanguage());
  }, []);

  const stop = useCallback(() => {
    wanted.current = false;
    recognizer.current?.stop();
  }, []);

  const start = useCallback(() => {
    const Ctor = recognizerConstructor();
    if (!Ctor) {
      setError("Voice typing is not supported in this browser. Use Chrome or Edge.");
      return;
    }

    recognizer.current?.abort();
    const rec = new Ctor();
    rec.lang = language;
    rec.continuous = true;
    rec.interimResults = true;

    rec.onresult = (event) => {
      let pending = "";
      for (let i = event.resultIndex; i < event.results.length; i++) {
        const result = event.results[i];
        const text = result[0]?.transcript ?? "";
        if (result.isFinal) {
          if (text.trim()) onTextRef.current(text.trim());
        } else {
          pending += text;
        }
      }
      setInterim(pending);
    };
    rec.onerror = (event) => {
      // "no-speech" and "aborted" are normal pauses; onend restarts if still wanted.
      if (event.error === "no-speech" || event.error === "aborted") return;
      wanted.current = false;
      setError(errorText[event.error] ?? "Voice typing stopped because of an error.");
    };
    rec.onend = () => {
      setInterim("");
      if (wanted.current && recognizer.current === rec) {
        try {
          rec.start();
          return;
        } catch {
          wanted.current = false;
        }
      }
      if (recognizer.current === rec) setListening(false);
    };

    recognizer.current = rec;
    wanted.current = true;
    setError(null);
    try {
      rec.start();
      setListening(true);
    } catch {
      wanted.current = false;
      setError("Could not start the microphone.");
    }
  }, [language]);

  const toggle = useCallback(() => (wanted.current ? stop() : start()), [start, stop]);

  const setLanguage = useCallback(
    (code: string) => {
      if (!VOICE_LANGUAGES.some((l) => l.code === code)) return;
      setLanguageState(code);
      try {
        localStorage.setItem(LANGUAGE_KEY, code);
      } catch {
        // Not remembered; still used for this page.
      }
      // A running recognizer keeps its language, so stop it; the user starts again.
      if (wanted.current) stop();
    },
    [stop],
  );

  // Release the microphone when the editor closes.
  useEffect(
    () => () => {
      wanted.current = false;
      recognizer.current?.abort();
      recognizer.current = null;
    },
    [],
  );

  return { supported, listening, interim, error, language, setLanguage, toggle, stop };
}

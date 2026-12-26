"use client";

import { useEffect, useRef, useState, type MouseEvent } from "react";

/**
 * Copy text to the clipboard. The Clipboard API works only on https/localhost, so plain http
 * (http://devpilot.in) falls back to a hidden textarea + execCommand. Returns false when both fail.
 */
async function copyText(text: string): Promise<boolean> {
  try {
    if (navigator.clipboard && window.isSecureContext) {
      await navigator.clipboard.writeText(text);
      return true;
    }
  } catch {
    // fall through to the older way
  }
  const area = document.createElement("textarea");
  area.value = text;
  area.setAttribute("readonly", "");
  area.style.position = "fixed";
  area.style.opacity = "0";
  document.body.appendChild(area);
  area.select();
  try {
    return document.execCommand("copy");
  } catch {
    return false;
  } finally {
    area.remove();
  }
}

/**
 * A commit id shown short (8 characters); one click copies the full 40-character id, so it can be checked
 * with `git show <id>`. Safe inside clickable rows: the click does not reach the row. If copying is blocked,
 * a prompt shows the id to copy by hand.
 */
export function CommitId({ sha, className = "" }: { sha: string; className?: string }) {
  const [copied, setCopied] = useState(false);
  const timer = useRef<number | undefined>(undefined);

  useEffect(() => () => window.clearTimeout(timer.current), []);

  function onClick(event: MouseEvent<HTMLButtonElement>) {
    event.preventDefault();
    event.stopPropagation();
    void copyText(sha).then((ok) => {
      if (!ok) {
        window.prompt("Copy the commit id:", sha);
        return;
      }
      setCopied(true);
      window.clearTimeout(timer.current);
      timer.current = window.setTimeout(() => setCopied(false), 1500);
    });
  }

  return (
    <button
      type="button"
      onClick={onClick}
      title={`${sha}\nClick to copy the full commit id`}
      aria-label={`Copy commit id ${sha}`}
      className={`inline-flex items-center gap-1 rounded px-1 font-mono text-xs hover:bg-hover hover:text-accent ${className}`}
    >
      {sha.slice(0, 8)}
      {copied ? (
        <span className="font-sans text-green-600" role="status">
          Copied
        </span>
      ) : (
        <svg aria-hidden viewBox="0 0 20 20" className="h-3.5 w-3.5 opacity-60" fill="none" stroke="currentColor" strokeWidth="1.6">
          <rect x="7" y="7" width="9" height="9" rx="1.5" />
          <path d="M13 7V5.5A1.5 1.5 0 0 0 11.5 4h-6A1.5 1.5 0 0 0 4 5.5v6A1.5 1.5 0 0 0 5.5 13H7" />
        </svg>
      )}
    </button>
  );
}

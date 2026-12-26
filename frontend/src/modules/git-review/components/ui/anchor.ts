"use client";

import { useEffect, type CSSProperties } from "react";

/**
 * Fixed-position style that places a popup under `el` (or above it when there is no room below).
 * Fixed positioning keeps the popup visible inside scrolling or resizable panels.
 *
 * @param height  Expected popup height in px, used to decide above/below.
 * @param width   Popup width in px; defaults to the anchor's width. Kept inside the window.
 */
export function anchorStyle(el: HTMLElement, height: number, width?: number): CSSProperties {
  const r = el.getBoundingClientRect();
  const w = width ?? r.width;
  const left = Math.max(8, Math.min(r.left, window.innerWidth - w - 8));
  const below = window.innerHeight - r.bottom;
  const above = below < height + 8 && r.top > below;
  return above
    ? { position: "fixed", left, width: w, bottom: window.innerHeight - r.top + 4, maxHeight: Math.max(160, r.top - 16) }
    : { position: "fixed", left, width: w, top: r.bottom + 4, maxHeight: Math.max(160, below - 16) };
}

/** While `open`, call `reposition` when any container scrolls or the window resizes. */
export function useReposition(open: boolean, reposition: () => void): void {
  useEffect(() => {
    if (!open) return;
    window.addEventListener("scroll", reposition, true);
    window.addEventListener("resize", reposition);
    return () => {
      window.removeEventListener("scroll", reposition, true);
      window.removeEventListener("resize", reposition);
    };
  }, [open, reposition]);
}

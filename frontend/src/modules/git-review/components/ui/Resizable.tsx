"use client";

import { useRef, useState, type CSSProperties, type KeyboardEvent, type PointerEvent, type ReactNode } from "react";
import { usePersistentNumber } from "./usePersistentNumber";

const STEP = 24;

type DragStart = { pointer: number; size: number; limit: number };

/** Shared drag logic: pointer drag, arrow keys, Home/End, double-click to reset. Sizes in px. */
function useDragSize(storageKey: string, initial: number, min: number, max: number) {
  const [saved, save] = usePersistentNumber(storageKey, initial);
  const [dragging, setDragging] = useState<number | null>(null);
  const start = useRef<DragStart | null>(null);

  const clamp = (value: number, limit = Infinity) => Math.max(min, Math.min(value, max, limit));
  const size = dragging ?? clamp(saved);

  return {
    size,
    dragging: dragging !== null,
    begin(event: PointerEvent<HTMLElement>, pointer: number, limit: number) {
      event.currentTarget.setPointerCapture(event.pointerId);
      start.current = { pointer, size, limit };
      setDragging(size);
    },
    move(pointer: number) {
      if (start.current) setDragging(clamp(start.current.size + pointer - start.current.pointer, start.current.limit));
    },
    end() {
      if (start.current && dragging !== null) save(dragging);
      start.current = null;
      setDragging(null);
    },
    key(event: KeyboardEvent<HTMLElement>, back: string, forward: string, limit: number) {
      const next =
        event.key === back ? size - STEP : event.key === forward ? size + STEP : event.key === "Home" ? min : event.key === "End" ? max : null;
      if (next === null) return;
      event.preventDefault();
      save(clamp(next, limit));
    },
    reset: () => save(initial),
  };
}

const handleLine =
  "relative shrink-0 touch-none outline-none after:absolute after:bg-line hover:after:bg-accent focus-visible:after:bg-accent";

/**
 * Two panes side by side; drag the line between them (or focus it and use ←/→) to resize the first pane.
 * Double-click the line to reset. The size is remembered per `storageKey`. Below the `md` breakpoint the panes stack.
 */
export function ResizableSplit(props: {
  storageKey: string;
  label: string;
  initial: number;
  min: number;
  max: number;
  /** Space always left for the second pane, in px. */
  minSecond?: number;
  first: ReactNode;
  second: ReactNode;
  className?: string;
  firstClassName?: string;
  secondClassName?: string;
}) {
  const { storageKey, label, initial, min, max, minSecond = 240 } = props;
  const drag = useDragSize(storageKey, initial, min, max);
  const box = useRef<HTMLDivElement>(null);
  const limit = () => (box.current?.clientWidth ?? Infinity) - minSecond;

  return (
    <div
      ref={box}
      className={`flex min-h-0 min-w-0 flex-col md:flex-row ${drag.dragging ? "cursor-col-resize select-none" : ""} ${props.className ?? ""}`}
      style={{ "--split-size": `${drag.size}px` } as CSSProperties}
    >
      <div className={`min-w-0 shrink-0 md:w-[var(--split-size)] ${props.firstClassName ?? ""}`}>{props.first}</div>
      <div
        role="separator"
        aria-orientation="vertical"
        aria-label={label}
        aria-valuenow={Math.round(drag.size)}
        aria-valuemin={min}
        aria-valuemax={max}
        tabIndex={0}
        title="Drag to resize · double-click to reset"
        onPointerDown={(e) => drag.begin(e, e.clientX, limit())}
        onPointerMove={(e) => drag.move(e.clientX)}
        onPointerUp={drag.end}
        onLostPointerCapture={drag.end}
        onKeyDown={(e) => drag.key(e, "ArrowLeft", "ArrowRight", limit())}
        onDoubleClick={drag.reset}
        className={`${handleLine} hidden w-2 cursor-col-resize md:block after:inset-y-0 after:left-1/2 after:w-px hover:after:w-0.5 focus-visible:after:w-0.5`}
      />
      <div className={`min-w-0 flex-1 ${props.secondClassName ?? ""}`}>{props.second}</div>
    </div>
  );
}

/**
 * A box whose height the user sets by dragging its bottom edge (or ↑/↓ on the handle). Remembered per `storageKey`.
 */
export function ResizableHeight(props: {
  storageKey: string;
  label: string;
  initial: number;
  min: number;
  max: number;
  children: ReactNode;
  className?: string;
}) {
  const drag = useDragSize(props.storageKey, props.initial, props.min, props.max);

  return (
    <div className={`flex min-h-0 flex-col ${drag.dragging ? "cursor-row-resize select-none" : ""}`}>
      <div className={`min-h-0 overflow-hidden ${props.className ?? ""}`} style={{ height: drag.size }}>
        {props.children}
      </div>
      <div
        role="separator"
        aria-orientation="horizontal"
        aria-label={props.label}
        aria-valuenow={Math.round(drag.size)}
        aria-valuemin={props.min}
        aria-valuemax={props.max}
        tabIndex={0}
        title="Drag to resize · double-click to reset"
        onPointerDown={(e) => drag.begin(e, e.clientY, Infinity)}
        onPointerMove={(e) => drag.move(e.clientY)}
        onPointerUp={drag.end}
        onLostPointerCapture={drag.end}
        onKeyDown={(e) => drag.key(e, "ArrowUp", "ArrowDown", Infinity)}
        onDoubleClick={drag.reset}
        className={`${handleLine} h-3 cursor-row-resize after:inset-x-0 after:top-1/2 after:h-px hover:after:h-0.5 focus-visible:after:h-0.5`}
      />
    </div>
  );
}

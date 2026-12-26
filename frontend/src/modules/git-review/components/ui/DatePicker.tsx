"use client";

import { useCallback, useEffect, useId, useRef, useState, type CSSProperties, type KeyboardEvent } from "react";
import { anchorStyle, useReposition } from "./anchor";

const WEEKDAYS = ["Su", "Mo", "Tu", "We", "Th", "Fr", "Sa"];

const pad = (n: number) => String(n).padStart(2, "0");
const toIso = (y: number, m: number, d: number) => `${y}-${pad(m + 1)}-${pad(d)}`;

/** Today (minus `daysAgo`) as YYYY-MM-DD in the browser's local time. */
export function localIsoDate(daysAgo = 0): string {
  const d = new Date();
  d.setDate(d.getDate() - daysAgo);
  return toIso(d.getFullYear(), d.getMonth(), d.getDate());
}

/** True for a real calendar date written as YYYY-MM-DD. */
function isIsoDate(text: string): boolean {
  const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(text);
  if (!m) return false;
  const d = new Date(Number(m[1]), Number(m[2]) - 1, Number(m[3]));
  return d.getFullYear() === Number(m[1]) && d.getMonth() === Number(m[2]) - 1 && d.getDate() === Number(m[3]);
}

function pretty(iso: string): string {
  if (!isIsoDate(iso)) return "";
  const [y, m, d] = iso.split("-").map(Number);
  return new Date(y, m - 1, d).toLocaleDateString(undefined, { weekday: "short", day: "numeric", month: "short", year: "numeric" });
}

/**
 * Date field with a calendar popup. Type YYYY-MM-DD or pick a day; quick buttons for today and yesterday.
 * `value` is always a valid YYYY-MM-DD; invalid typing is undone when the field loses focus.
 */
export function DatePicker(props: { label: string; value: string; onChange: (value: string) => void; hint?: string }) {
  const { value, onChange } = props;
  const id = useId();
  const [open, setOpen] = useState(false);
  const [text, setText] = useState<string | null>(null);
  const [view, setView] = useState({ year: 0, month: 0 });
  const root = useRef<HTMLDivElement>(null);
  const field = useRef<HTMLDivElement>(null);
  const [position, setPosition] = useState<CSSProperties>({});

  const reposition = useCallback(() => {
    if (field.current) setPosition(anchorStyle(field.current, 330, 256));
  }, []);
  useReposition(open, reposition);

  useEffect(() => {
    if (!open) return;
    const onDown = (event: MouseEvent) => {
      if (!root.current?.contains(event.target as Node)) setOpen(false);
    };
    document.addEventListener("mousedown", onDown);
    return () => document.removeEventListener("mousedown", onDown);
  }, [open]);

  function show() {
    if (open) return;
    const [y, m] = (isIsoDate(value) ? value : localIsoDate()).split("-").map(Number);
    setView({ year: y, month: m - 1 });
    reposition();
    setOpen(true);
  }

  function pick(iso: string) {
    onChange(iso);
    setText(null);
    setOpen(false);
  }

  function commitText() {
    if (text !== null && isIsoDate(text)) onChange(text);
    setText(null);
  }

  function onKeyDown(event: KeyboardEvent<HTMLInputElement>) {
    if (event.key === "Enter") {
      event.preventDefault();
      commitText();
      setOpen(false);
    } else if (event.key === "Escape") {
      setText(null);
      setOpen(false);
    } else if (event.key === "ArrowDown") {
      event.preventDefault();
      show();
    }
  }

  function shiftMonth(delta: number) {
    setView((v) => {
      const d = new Date(v.year, v.month + delta, 1);
      return { year: d.getFullYear(), month: d.getMonth() };
    });
  }

  const today = localIsoDate();
  const firstWeekday = new Date(view.year, view.month, 1).getDay();
  const daysInMonth = new Date(view.year, view.month + 1, 0).getDate();
  const cells: (number | null)[] = [...Array(firstWeekday).fill(null), ...Array.from({ length: daysInMonth }, (_, i) => i + 1)];
  const monthName = new Date(view.year, view.month, 1).toLocaleDateString(undefined, { month: "long", year: "numeric" });

  return (
    <div ref={root} className="relative flex min-w-0 flex-col gap-1 text-sm">
      <label htmlFor={`${id}-input`} className="text-muted">
        {props.label}
      </label>
      <div ref={field} className="relative">
        <input
          id={`${id}-input`}
          value={text ?? value}
          placeholder="YYYY-MM-DD"
          autoComplete="off"
          aria-describedby={`${id}-pretty`}
          aria-invalid={text !== null && !isIsoDate(text)}
          onFocus={show}
          onClick={show}
          onChange={(e) => setText(e.target.value)}
          onBlur={commitText}
          onKeyDown={onKeyDown}
          className="w-full rounded-md border border-line bg-surface py-1.5 pl-2 pr-9 text-sm outline-none focus:border-accent aria-[invalid=true]:border-red-500"
        />
        <button
          type="button"
          aria-label={`Open calendar for ${props.label}`}
          onMouseDown={(e) => e.preventDefault()}
          onClick={() => (open ? setOpen(false) : show())}
          className="absolute inset-y-0 right-0 flex w-9 items-center justify-center text-muted hover:text-inherit"
        >
          <svg aria-hidden viewBox="0 0 20 20" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth="1.6">
            <rect x="3" y="4.5" width="14" height="12.5" rx="2" />
            <path d="M3 8.5h14M7 2.5v4M13 2.5v4" />
          </svg>
        </button>
        {open && (
          <div
            role="dialog"
            aria-label={`${props.label} calendar`}
            onMouseDown={(e) => e.preventDefault()}
            style={position}
            className="z-50 overflow-auto rounded-md border border-line bg-surface p-2 shadow-xl"
          >
            <div className="mb-2 flex items-center justify-between">
              <button type="button" aria-label="Previous month" onClick={() => shiftMonth(-1)} className="rounded px-2 py-1 hover:bg-hover">
                ‹
              </button>
              <span className="font-medium">{monthName}</span>
              <button type="button" aria-label="Next month" onClick={() => shiftMonth(1)} className="rounded px-2 py-1 hover:bg-hover">
                ›
              </button>
            </div>
            <div className="grid grid-cols-7 gap-0.5 text-center">
              {WEEKDAYS.map((w) => (
                <span key={w} className="py-1 text-xs text-muted">
                  {w}
                </span>
              ))}
              {cells.map((day, i) => {
                if (day === null) return <span key={`e${i}`} />;
                const iso = toIso(view.year, view.month, day);
                const isSelected = iso === value;
                return (
                  <button
                    key={iso}
                    type="button"
                    aria-label={pretty(iso)}
                    aria-pressed={isSelected}
                    onClick={() => pick(iso)}
                    className={`rounded py-1 text-sm ${isSelected ? "bg-accent font-medium text-white" : "hover:bg-hover"} ${iso === today && !isSelected ? "ring-1 ring-accent" : ""}`}
                  >
                    {day}
                  </button>
                );
              })}
            </div>
            <div className="mt-2 flex gap-2 border-t border-line pt-2">
              <button type="button" onClick={() => pick(today)} className="rounded px-2 py-1 text-xs hover:bg-hover">
                Today
              </button>
              <button type="button" onClick={() => pick(localIsoDate(1))} className="rounded px-2 py-1 text-xs hover:bg-hover">
                Yesterday
              </button>
              <button type="button" onClick={() => pick(localIsoDate(7))} className="rounded px-2 py-1 text-xs hover:bg-hover">
                7 days ago
              </button>
            </div>
          </div>
        )}
      </div>
      <span id={`${id}-pretty`} className="text-xs text-muted">
        {pretty(value)}
        {props.hint ? ` · ${props.hint}` : ""}
      </span>

    </div>
  );
}

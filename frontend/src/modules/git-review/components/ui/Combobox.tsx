"use client";

import { useCallback, useEffect, useId, useMemo, useRef, useState, type CSSProperties, type KeyboardEvent, type ReactNode } from "react";
import { anchorStyle, useReposition } from "./anchor";

export type ComboOption = { value: string; label: string; hint?: string };

const LIST_HEIGHT = 320;

/** Wrap every typed word found in `text` in a highlight. */
function highlight(text: string, words: string[]): ReactNode {
  if (words.length === 0) return text;
  const pattern = new RegExp(`(${words.map((w) => w.replace(/[.*+?^${}()|[\]\\]/g, "\\$&")).join("|")})`, "gi");
  return text.split(pattern).map((part, i) =>
    i % 2 === 1 ? (
      <mark key={i} className="rounded-sm bg-accent/25 text-inherit">
        {part}
      </mark>
    ) : (
      part
    ),
  );
}

/**
 * A dropdown you can type into to search. Every typed word must appear in the option's label or hint
 * (so "feat asha" finds Asha's feature branches). Keyboard: ↓/↑ move, Enter picks, Esc closes.
 * The list floats above the page, so it is never cut off by a scrolling panel.
 * `maxShown` limits how many matches are drawn (for very long lists). `allowCustom` lets the user
 * use typed text that is not in the list (Enter, or the "Use …" row); `value` may then be any text.
 * `clearable` shows an × button that sets the value to "" (for optional fields).
 */
export function Combobox(props: {
  label: string;
  value: string;
  options: ComboOption[];
  onChange: (value: string) => void;
  placeholder?: string;
  emptyText?: string;
  disabled?: boolean;
  maxShown?: number;
  allowCustom?: boolean;
  clearable?: boolean;
}) {
  const { options, value, onChange } = props;
  const id = useId();
  const [open, setOpen] = useState(false);
  /** null = nothing typed yet (all options shown, selected label kept in the field). */
  const [query, setQuery] = useState<string | null>(null);
  const [active, setActive] = useState(0);
  const [position, setPosition] = useState<CSSProperties>({});
  const root = useRef<HTMLDivElement>(null);
  const field = useRef<HTMLDivElement>(null);
  const list = useRef<HTMLUListElement>(null);
  const input = useRef<HTMLInputElement>(null);

  const selected = options.find((o) => o.value === value);
  const words = useMemo(() => (query ?? "").trim().toLowerCase().split(/\s+/).filter(Boolean), [query]);
  const filtered = useMemo(
    () =>
      words.length === 0
        ? options
        : options.filter((o) => {
            const text = `${o.label} ${o.hint ?? ""}`.toLowerCase();
            return words.every((w) => text.includes(w));
          }),
    [options, words],
  );

  const typed = (query ?? "").trim();
  const custom = props.allowCustom && typed !== "" && !options.some((o) => o.value === typed) ? typed : null;
  const shown = useMemo(() => {
    const list = props.maxShown === undefined ? filtered : filtered.slice(0, props.maxShown);
    return custom === null ? list : [{ value: custom, label: `Use “${custom}”` }, ...list];
  }, [filtered, props.maxShown, custom]);

  const reposition = useCallback(() => {
    if (field.current) setPosition(anchorStyle(field.current, LIST_HEIGHT));
  }, []);
  useReposition(open, reposition);

  const close = useCallback(() => {
    setOpen(false);
    setQuery(null);
  }, []);

  useEffect(() => {
    if (!open) return;
    const onDown = (event: MouseEvent) => {
      const target = event.target as Node;
      if (!root.current?.contains(target) && !list.current?.contains(target)) close();
    };
    document.addEventListener("mousedown", onDown);
    return () => document.removeEventListener("mousedown", onDown);
  }, [open, close]);

  useEffect(() => {
    if (open) list.current?.querySelector(`[data-index="${active}"]`)?.scrollIntoView({ block: "nearest" });
  }, [active, open]);

  function show() {
    if (open || props.disabled) return;
    reposition();
    setOpen(true);
    setQuery(null);
    const index = options.findIndex((o) => o.value === value);
    setActive(index >= 0 && (props.maxShown === undefined || index < props.maxShown) ? index : 0);
  }

  function choose(option: ComboOption) {
    onChange(option.value);
    close();
  }

  function onKeyDown(event: KeyboardEvent<HTMLInputElement>) {
    if (event.key === "ArrowDown" || event.key === "ArrowUp") {
      event.preventDefault();
      if (!open) return show();
      const step = event.key === "ArrowDown" ? 1 : -1;
      setActive((i) => Math.min(Math.max(i + step, 0), Math.max(shown.length - 1, 0)));
    } else if (event.key === "Enter" && open) {
      event.preventDefault();
      if (shown[active]) choose(shown[active]);
    } else if (event.key === "Escape" && open) {
      event.preventDefault();
      close();
    } else if (event.key === "Tab") {
      close();
    }
  }

  return (
    <div ref={root} className="flex min-w-0 flex-col gap-1 text-sm">
      <label htmlFor={`${id}-input`} className="text-muted">
        {props.label}
      </label>
      <div
        ref={field}
        className={`relative flex items-center rounded-md border bg-surface ${open ? "border-accent ring-2 ring-accent/20" : "border-line"} ${props.disabled ? "opacity-50" : ""}`}
      >
        <svg aria-hidden viewBox="0 0 20 20" className="ml-2 h-4 w-4 shrink-0 text-muted" fill="none" stroke="currentColor" strokeWidth="1.8">
          <circle cx="9" cy="9" r="5.5" />
          <path d="m13.5 13.5 3.5 3.5" />
        </svg>
        <input
          ref={input}
          id={`${id}-input`}
          role="combobox"
          aria-expanded={open}
          aria-controls={`${id}-list`}
          aria-autocomplete="list"
          aria-activedescendant={open && shown[active] ? `${id}-opt-${active}` : undefined}
          autoComplete="off"
          spellCheck={false}
          disabled={props.disabled}
          value={open && query !== null ? query : (selected?.label ?? (props.allowCustom ? value : ""))}
          placeholder={props.placeholder ?? "Search…"}
          onFocus={(e) => {
            show();
            e.currentTarget.select();
          }}
          onClick={show}
          onChange={(e) => {
            setQuery(e.target.value);
            setActive(0);
            if (!open) {
              reposition();
              setOpen(true);
            }
          }}
          onKeyDown={onKeyDown}
          className="min-w-0 flex-1 bg-transparent px-2 py-1.5 text-sm outline-none"
        />
        {props.clearable && value !== "" && !props.disabled && (
          <button
            type="button"
            aria-label={`Clear ${props.label}`}
            title="Clear"
            onMouseDown={(e) => e.preventDefault()}
            onClick={() => {
              onChange("");
              close();
            }}
            className="flex h-8 w-6 shrink-0 items-center justify-center text-muted hover:text-inherit"
          >
            <svg aria-hidden viewBox="0 0 20 20" className="h-4 w-4" fill="none" stroke="currentColor" strokeWidth="1.8">
              <path d="m6 6 8 8M14 6l-8 8" />
            </svg>
          </button>
        )}
        <button
          type="button"
          tabIndex={-1}
          aria-label={open ? "Close list" : "Open list"}
          disabled={props.disabled}
          onMouseDown={(e) => e.preventDefault()}
          onClick={() => {
            if (open) close();
            else {
              input.current?.focus();
              show();
            }
          }}
          className="flex h-8 w-8 shrink-0 items-center justify-center text-muted hover:text-inherit"
        >
          <svg aria-hidden viewBox="0 0 20 20" className={`h-4 w-4 transition-transform ${open ? "rotate-180" : ""}`} fill="none" stroke="currentColor" strokeWidth="1.8">
            <path d="m5 8 5 5 5-5" />
          </svg>
        </button>
      </div>

      {open && (
        <ul
          ref={list}
          id={`${id}-list`}
          role="listbox"
          aria-label={props.label}
          style={position}
          onMouseDown={(e) => e.preventDefault()}
          className="z-50 overflow-auto rounded-md border border-line bg-surface p-1 text-sm shadow-xl"
        >
          {words.length > 0 && filtered.length > 0 && (
            <li role="presentation" className="px-2 pb-1 pt-0.5 text-xs text-muted">
              {filtered.length} of {options.length}
              {props.maxShown !== undefined && filtered.length > props.maxShown ? ` · first ${props.maxShown} shown, type more to narrow` : ""}
            </li>
          )}
          {shown.length === 0 && (
            <li role="presentation" className="px-2 py-3 text-center text-muted">
              {props.emptyText ?? "No match"}
            </li>
          )}
          {shown.map((o, i) => {
            const isSelected = o.value === value;
            return (
              <li
                key={o.value}
                id={`${id}-opt-${i}`}
                data-index={i}
                role="option"
                aria-selected={isSelected}
                onMouseMove={() => i !== active && setActive(i)}
                onClick={() => choose(o)}
                className={`flex cursor-pointer items-center gap-2 rounded px-2 py-1.5 ${i === active ? "bg-hover" : ""}`}
              >
                <span className="min-w-0 flex-1">
                  <span className={`block truncate ${isSelected ? "font-medium text-accent" : ""}`}>{highlight(o.label, words)}</span>
                  {o.hint && <span className="block truncate text-xs text-muted">{highlight(o.hint, words)}</span>}
                </span>
                {isSelected && (
                  <svg aria-hidden viewBox="0 0 20 20" className="h-4 w-4 shrink-0 text-accent" fill="none" stroke="currentColor" strokeWidth="2">
                    <path d="m4.5 10.5 3.5 3.5 7.5-8" />
                  </svg>
                )}
              </li>
            );
          })}
        </ul>
      )}
    </div>
  );
}

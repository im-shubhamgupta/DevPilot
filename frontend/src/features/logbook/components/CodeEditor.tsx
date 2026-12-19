"use client";

import { defaultKeymap, history, historyKeymap, indentWithTab } from "@codemirror/commands";
import { markdown } from "@codemirror/lang-markdown";
import { defaultHighlightStyle, syntaxHighlighting } from "@codemirror/language";
import { highlightSelectionMatches, searchKeymap } from "@codemirror/search";
import { EditorState } from "@codemirror/state";
import { drawSelection, EditorView, keymap, placeholder } from "@codemirror/view";
import { useEffect, useRef, type RefObject } from "react";

const theme = EditorView.theme({
  "&": { height: "100%", fontSize: "15px", backgroundColor: "transparent" },
  "&.cm-focused": { outline: "none" },
  ".cm-scroller": { fontFamily: "var(--font-geist-mono), monospace", lineHeight: "1.65", padding: "16px 0" },
  ".cm-content": { maxWidth: "780px", margin: "0 auto", padding: "0 24px", caretColor: "var(--accent)" },
  ".cm-cursor": { borderLeftColor: "var(--accent)" },
  ".cm-selectionBackground, &.cm-focused .cm-selectionBackground": {
    backgroundColor: "color-mix(in srgb, var(--accent) 22%, transparent) !important",
  },
  ".cm-panels": { backgroundColor: "var(--surface)", color: "var(--foreground)" },
});

type Props = {
  /** Initial text. The editor is uncontrolled: remount it (React key) to load another note. */
  initialValue: string;
  onChange: (value: string) => void;
  onSave: () => void;
  /** Receives the live editor while mounted (null after unmount), for inserting text from outside. */
  viewRef?: RefObject<EditorView | null>;
};

/**
 * CodeMirror 6 Markdown editor. Only the visible lines are rendered,
 * so very long notes stay fast.
 */
export function CodeEditor({ initialValue, onChange, onSave, viewRef }: Props) {
  const host = useRef<HTMLDivElement>(null);
  const callbacks = useRef({ onChange, onSave });

  useEffect(() => {
    callbacks.current = { onChange, onSave };
  });

  useEffect(() => {
    if (!host.current) return;

    const view = new EditorView({
      parent: host.current,
      state: EditorState.create({
        doc: initialValue,
        extensions: [
          history(),
          drawSelection(),
          highlightSelectionMatches(),
          markdown(),
          syntaxHighlighting(defaultHighlightStyle, { fallback: true }),
          EditorView.lineWrapping,
          placeholder("Start writing… Use [[Note name]] to link and #tag to tag."),
          keymap.of([
            {
              key: "Mod-s",
              preventDefault: true,
              run: () => {
                callbacks.current.onSave();
                return true;
              },
            },
            indentWithTab,
            ...defaultKeymap,
            ...historyKeymap,
            ...searchKeymap,
          ]),
          EditorView.updateListener.of((update) => {
            if (update.docChanged) callbacks.current.onChange(update.state.doc.toString());
          }),
          theme,
        ],
      }),
    });
    view.focus();
    if (viewRef) viewRef.current = view;

    return () => {
      if (viewRef?.current === view) viewRef.current = null;
      view.destroy();
    };
    // initialValue is only read on mount by design (see Props).
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, []);

  return <div ref={host} className="h-full min-h-0" />;
}

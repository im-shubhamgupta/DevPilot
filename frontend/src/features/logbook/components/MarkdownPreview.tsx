"use client";

import { useMemo, type MouseEvent } from "react";
import { renderMarkdown } from "../markdown";

type Props = {
  source: string;
  knownLinks: Set<string>;
  onOpenLink: (target: string) => void;
  onOpenTag: (tag: string) => void;
};

export function MarkdownPreview({ source, knownLinks, onOpenLink, onOpenTag }: Props) {
  const html = useMemo(() => renderMarkdown(source, knownLinks), [source, knownLinks]);

  // One delegated handler instead of a listener per link.
  function handleClick(event: MouseEvent<HTMLDivElement>) {
    const el = (event.target as HTMLElement).closest<HTMLElement>("[data-target],[data-tag]");
    if (!el) return;
    event.preventDefault();
    if (el.dataset.target) onOpenLink(el.dataset.target);
    else if (el.dataset.tag) onOpenTag(el.dataset.tag);
  }

  return (
    <div
      className="markdown-body mx-auto max-w-[780px] px-6 py-4"
      onClick={handleClick}
      // Safe: renderMarkdown disables raw HTML and sanitises the output with DOMPurify.
      dangerouslySetInnerHTML={{ __html: html }}
    />
  );
}

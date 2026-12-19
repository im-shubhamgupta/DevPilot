import DOMPurify from "dompurify";
import MarkdownIt, { type StateCore, type StateInline } from "markdown-it";
import { linkKey } from "./tree";

/**
 * Markdown → safe HTML for the preview.
 * Raw HTML in notes is disabled, and the output is sanitised again with DOMPurify.
 * Adds Obsidian-style [[wiki links]], #tags and "- [ ]" task checkboxes.
 */

const md = new MarkdownIt({ html: false, linkify: true, breaks: false });

const TAG_RE = /^#([\p{L}_][\p{L}\p{N}_\-/]*)/u;
const TAG_BOUNDARY_RE = /[\p{L}\p{N}_/&#\])]/u;

function wikilink(state: StateInline, silent: boolean): boolean {
  const { src, pos } = state;
  if (src.charCodeAt(pos) !== 0x5b || src.charCodeAt(pos + 1) !== 0x5b) return false;
  const end = src.indexOf("]]", pos + 2);
  if (end === -1) return false;
  const inner = src.slice(pos + 2, end);
  if (!inner.trim() || /[\n[\]]/.test(inner)) return false;

  if (!silent) {
    const [target, alias] = inner.split("|", 2);
    const token = state.push("wikilink", "a", 0);
    token.meta = { target: target.trim(), label: (alias ?? target).trim() };
  }
  state.pos = end + 2;
  return true;
}

function hashtag(state: StateInline, silent: boolean): boolean {
  const { src, pos } = state;
  if (src.charCodeAt(pos) !== 0x23) return false;
  if (pos > 0 && TAG_BOUNDARY_RE.test(src[pos - 1])) return false;
  const match = TAG_RE.exec(src.slice(pos));
  if (!match) return false;

  if (!silent) {
    const token = state.push("hashtag", "span", 0);
    token.meta = { tag: match[1].replace(/\/+$/, "") };
  }
  state.pos += match[0].length;
  return true;
}

/** Turn list items starting with "[ ] " / "[x] " into read-only checkboxes. */
function taskLists(state: StateCore): void {
  const tokens = state.tokens;
  for (let i = 2; i < tokens.length; i++) {
    const inline = tokens[i];
    if (inline.type !== "inline" || tokens[i - 2]?.type !== "list_item_open") continue;
    const first = inline.children?.[0];
    const match = first?.type === "text" ? /^\[([ xX])\]\s/.exec(first.content) : null;
    if (!first || !match || !inline.children) continue;

    first.content = first.content.slice(match[0].length);
    const box = new state.Token("html_inline", "", 0);
    box.content = `<input type="checkbox" disabled${match[1] === " " ? "" : " checked"}>`;
    inline.children.unshift(box);
    tokens[i - 2].attrJoin("class", "task-item");
  }
}

md.inline.ruler.before("link", "wikilink", wikilink);
md.inline.ruler.before("emphasis", "hashtag", hashtag);
md.core.ruler.after("inline", "task_lists", taskLists);

const escape = md.utils.escapeHtml;

md.renderer.rules.wikilink = (tokens, idx, _options, env) => {
  const { target, label } = tokens[idx].meta as { target: string; label: string };
  const known = (env as { known?: Set<string> } | undefined)?.known;
  const missing = known && !known.has(linkKey(target)) ? " missing" : "";
  return `<a href="#" class="wikilink${missing}" data-target="${escape(target)}">${escape(label)}</a>`;
};

md.renderer.rules.hashtag = (tokens, idx) => {
  const { tag } = tokens[idx].meta as { tag: string };
  return `<span class="tag" data-tag="${escape(tag)}">#${escape(tag)}</span>`;
};

let hooked = false;

/**
 * Render a note to sanitised HTML. Browser only (DOMPurify needs the DOM).
 *
 * @param known Link keys of existing notes; links to other names get the "missing" style.
 */
export function renderMarkdown(source: string, known?: Set<string>): string {
  if (!hooked) {
    // External links open in a new tab without giving the target page access to DevPilot.
    DOMPurify.addHook("afterSanitizeAttributes", (node) => {
      if (node.tagName === "A" && /^https?:/i.test(node.getAttribute("href") ?? "")) {
        node.setAttribute("target", "_blank");
        node.setAttribute("rel", "noopener noreferrer");
      }
    });
    hooked = true;
  }

  // Strip YAML frontmatter from the preview.
  const body = source.replace(/^---\r?\n[\s\S]*?\r?\n---[ \t]*(\r?\n|$)/, "");

  return DOMPurify.sanitize(md.render(body, { known }), { ADD_ATTR: ["target"] });
}

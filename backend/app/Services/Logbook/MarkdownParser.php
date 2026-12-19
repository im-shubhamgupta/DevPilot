<?php

declare(strict_types=1);

namespace App\Services\Logbook;

/**
 * Extracts [[wiki links]] and #tags from a Markdown note.
 *
 * Pure and side-effect free, so it can be unit-tested without a database.
 * Code blocks and inline code are ignored, like in Obsidian.
 */
final class MarkdownParser
{
    public const MAX_TAG_LENGTH = 100;

    /**
     * @return array{links: list<string>, tags: list<string>}
     *                                                        links: unique lower-case target keys ("plan", "projects/plan");
     *                                                        tags: unique lower-case tags without "#" ("sprint/12").
     */
    public function parse(string $content): array
    {
        [$frontmatter, $body] = $this->splitFrontmatter($content);
        $body = $this->stripCode($body);

        return [
            'links' => $this->links($body),
            'tags' => array_values(array_unique([...$this->frontmatterTags($frontmatter), ...$this->inlineTags($body)])),
        ];
    }

    /**
     * Turn the inside of [[...]] into a lookup key: "Projects/Plan.md#Goals|the plan" → "projects/plan".
     * Returns '' when nothing usable is left.
     */
    public static function linkKey(string $target): string
    {
        $target = preg_split('/[|#^]/', $target, 2)[0] ?? '';
        $target = trim(str_replace('\\', '/', $target), " \t/");
        $target = preg_replace('/\.md$/i', '', $target) ?? '';
        $target = preg_replace('#/+#', '/', $target) ?? '';

        return mb_strtolower(mb_substr($target, 0, VaultPath::MAX_PATH_LENGTH));
    }

    /**
     * @return array{0: string, 1: string} [frontmatter without fences, remaining body]
     */
    private function splitFrontmatter(string $content): array
    {
        if (preg_match('/\A---\r?\n(.*?)\r?\n---[ \t]*(?:\r?\n|\z)/s', $content, $m) === 1) {
            return [$m[1], substr($content, strlen($m[0]))];
        }

        return ['', $content];
    }

    private function stripCode(string $body): string
    {
        // Fenced blocks (``` or ~~~), including an unclosed block that runs to the end.
        $body = preg_replace('/^[ \t]{0,3}(`{3,}|~{3,}).*?(?:^[ \t]{0,3}\1[ \t]*$|\z)/ms', '', $body) ?? $body;

        // Inline code spans.
        return preg_replace('/(`+)(?!`).+?(?<!`)\1(?!`)/s', '', $body) ?? $body;
    }

    /**
     * @return list<string>
     */
    private function links(string $body): array
    {
        preg_match_all('/!?\[\[([^\[\]\n]+?)\]\]/u', $body, $matches);

        $keys = array_filter(array_map(self::linkKey(...), $matches[1]), fn (string $k) => $k !== '');

        return array_values(array_unique($keys));
    }

    /**
     * @return list<string>
     */
    private function inlineTags(string $body): array
    {
        // A tag starts after a line start or whitespace/punctuation that is not part of a word or URL,
        // and must begin with a letter or underscore ("#123" is not a tag; "# Heading" has a space).
        preg_match_all('/(?<![\p{L}\p{N}_\/&#\]\)])#([\p{L}_][\p{L}\p{N}_\-\/]*)/u', $body, $matches);

        return $this->cleanTags($matches[1]);
    }

    /**
     * Supports `tags: a, b`, `tags: [a, b]` and a YAML list under `tags:`.
     *
     * @return list<string>
     */
    private function frontmatterTags(string $frontmatter): array
    {
        if ($frontmatter === '') {
            return [];
        }

        if (preg_match('/^tags?:[ \t]*(.*)$/mi', $frontmatter, $m, PREG_OFFSET_CAPTURE) !== 1) {
            return [];
        }

        $inline = trim($m[1][0]);

        if ($inline !== '') {
            $raw = preg_split('/[,\s]+/', trim($inline, '[] ')) ?: [];
        } else {
            $rest = substr($frontmatter, $m[0][1] + strlen($m[0][0]));
            preg_match_all('/^\s*-\s*(.+)$/m', preg_split('/^\S/m', $rest, 2)[0] ?? '', $items);
            $raw = $items[1];
        }

        return $this->cleanTags(array_map(fn (string $t) => trim($t, " \t\"'#"), $raw));
    }

    /**
     * @param  array<int, string>  $tags
     * @return list<string>
     */
    private function cleanTags(array $tags): array
    {
        $clean = [];

        foreach ($tags as $tag) {
            $tag = mb_strtolower(trim($tag, '/'));

            if ($tag !== '' && mb_strlen($tag) <= self::MAX_TAG_LENGTH && preg_match('/^[\p{L}_]/u', $tag) === 1) {
                $clean[] = $tag;
            }
        }

        return array_values(array_unique($clean));
    }
}

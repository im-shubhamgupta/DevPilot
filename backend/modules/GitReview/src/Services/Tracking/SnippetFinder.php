<?php

declare(strict_types=1);

namespace Modules\GitReview\Services\Tracking;

/**
 * Finds a pasted code snippet inside a file's text (pure logic, no Git).
 * Spaces, tabs and blank lines are ignored, so a snippet copied with other indentation still matches.
 */
final class SnippetFinder
{
    /** Most places reported for one snippet. */
    public const MAX_MATCHES = 20;

    /**
     * Where the snippet appears in the file. Line numbers start at 1. `partial` is true when the whole
     * snippet was not found and the matches are only places of its longest line. An empty snippet gives no matches.
     *
     * @param  string  $file  Whole file text.
     * @param  string  $snippet  Pasted code (one or more lines).
     * @return array{matches: list<array{start: int, end: int}>, partial: bool}
     */
    public static function find(string $file, string $snippet): array
    {
        $wanted = array_values(array_filter(array_map(self::normalize(...), preg_split('/\R/', $snippet) ?: []), fn (string $l) => $l !== ''));
        if ($wanted === []) {
            return ['matches' => [], 'partial' => false];
        }

        $lines = [];
        foreach (preg_split('/\R/', $file) ?: [] as $i => $text) {
            $norm = self::normalize($text);
            if ($norm !== '') {
                $lines[] = [$i + 1, $norm];
            }
        }

        $matches = self::search($lines, $wanted);
        if ($matches !== [] || count($wanted) === 1) {
            return ['matches' => $matches, 'partial' => false];
        }

        return ['matches' => self::search($lines, [self::longestLine($snippet)]), 'partial' => true];
    }

    /**
     * The longest non-blank line of the snippet, trimmed: the most telling text to search history for.
     */
    public static function longestLine(string $snippet): string
    {
        $best = '';
        foreach (preg_split('/\R/', $snippet) ?: [] as $line) {
            $line = trim($line);
            if (mb_strlen($line) > mb_strlen($best)) {
                $best = $line;
            }
        }

        return $best;
    }

    private static function normalize(string $line): string
    {
        return (string) preg_replace('/\s+/u', ' ', trim($line));
    }

    /**
     * @param  list<array{0: int, 1: string}>  $lines  [line number, normalized text] of non-blank file lines.
     * @param  list<string>  $wanted  Normalized non-blank snippet lines.
     * @return list<array{start: int, end: int}>
     */
    private static function search(array $lines, array $wanted): array
    {
        $matches = [];
        $size = count($wanted);
        for ($i = 0; $i + $size <= count($lines) && count($matches) < self::MAX_MATCHES; $i++) {
            for ($j = 0; $j < $size; $j++) {
                if ($lines[$i + $j][1] !== $wanted[$j]) {
                    continue 2;
                }
            }
            $matches[] = ['start' => $lines[$i][0], 'end' => $lines[$i + $size - 1][0]];
            $i += $size - 1;
        }

        return $matches;
    }
}

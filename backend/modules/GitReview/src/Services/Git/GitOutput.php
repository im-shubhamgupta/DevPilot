<?php

declare(strict_types=1);

namespace Modules\GitReview\Services\Git;

/**
 * Pure parsers for Git's text output. No Git calls, so they are unit-tested directly.
 */
final class GitOutput
{
    /** Commit fields for `--format`, separated by 0x1F, each commit starting with 0x1E. */
    public const COMMIT_FORMAT = '--format=%x1e%H%x1f%P%x1f%an%x1f%ae%x1f%cI%x1f%s';

    /**
     * Undo Git's C-style quoting of unusual paths ("a\"b.txt" -> a"b.txt). Plain paths are returned unchanged.
     */
    public static function unquotePath(string $path): string
    {
        if (strlen($path) >= 2 && $path[0] === '"' && str_ends_with($path, '"')) {
            return stripcslashes(substr($path, 1, -1));
        }

        return $path;
    }

    /**
     * Parse `--format=COMMIT_FORMAT` output, optionally followed by `--numstat` or `--name-status` lines per commit.
     *
     * @return list<array{sha: string, parents: list<string>, author: string, email: string,
     *                    committed_at: string, subject: string, lines: list<string>}>
     *                    `lines` are the file lines that followed the commit (empty lines dropped).
     */
    public static function commits(string $output): array
    {
        $commits = [];
        foreach (explode("\x1e", $output) as $record) {
            if (trim($record) === '') {
                continue;
            }
            $rows = explode("\n", $record);
            $fields = explode("\x1f", array_shift($rows));
            if (count($fields) !== 6) {
                continue;
            }
            [$sha, $parents, $author, $email, $date, $subject] = $fields;

            $commits[] = [
                'sha' => $sha,
                'parents' => $parents === '' ? [] : explode(' ', $parents),
                'author' => $author,
                'email' => $email,
                'committed_at' => $date,
                'subject' => $subject,
                'lines' => array_values(array_filter($rows, fn (string $row) => $row !== '')),
            ];
        }

        return $commits;
    }

    /**
     * Parse `git blame --porcelain` output into one entry per line.
     *
     * @return list<array{number: int, text: string, sha: string, author: string, email: string,
     *                    authored_at: string|null, summary: string, boundary: bool}>
     *                    `boundary` is true when the line is older than the blame's --since (not changed in the period).
     */
    public static function blame(string $output): array
    {
        $info = [];
        $lines = [];
        $sha = null;
        $number = 0;
        foreach (explode("\n", $output) as $row) {
            if (str_starts_with($row, "\t")) {
                if ($sha !== null) {
                    $lines[] = ['sha' => $sha, 'number' => $number, 'text' => substr($row, 1)];
                }

                continue;
            }
            if (preg_match('/^([0-9a-f]{40}) \d+ (\d+)/', $row, $m)) {
                [$sha, $number] = [$m[1], (int) $m[2]];
                $info[$sha] ??= [];

                continue;
            }
            if ($sha !== null && $row !== '') {
                [$key, $value] = array_pad(explode(' ', $row, 2), 2, '');
                $info[$sha][$key] = $value;
            }
        }

        return array_map(function (array $line) use ($info): array {
            $meta = $info[$line['sha']];
            $time = isset($meta['author-time']) && ctype_digit($meta['author-time'])
                ? gmdate('Y-m-d\TH:i:s\Z', (int) $meta['author-time'])
                : null;

            return [
                'number' => $line['number'],
                'text' => $line['text'],
                'sha' => $line['sha'],
                'author' => $meta['author'] ?? '',
                'email' => trim($meta['author-mail'] ?? '', '<>'),
                'authored_at' => $time,
                'summary' => $meta['summary'] ?? '',
                'boundary' => array_key_exists('boundary', $meta),
            ];
        }, $lines);
    }

    /**
     * Combine `--numstat` lines and `--name-status` lines (same diff, renames off) into one list per file.
     *
     * @param  list<string>  $numstat  "12\t3\tpath" ("-\t-\tpath" for binary files).
     * @param  list<string>  $nameStatus  "M\tpath" (A added, M modified, D deleted, T type changed).
     * @return list<array{path: string, status: string, additions: int, deletions: int, binary: bool}>
     */
    public static function changedFiles(array $numstat, array $nameStatus): array
    {
        $status = [];
        foreach ($nameStatus as $line) {
            $parts = explode("\t", $line, 2);
            if (count($parts) === 2) {
                $status[self::unquotePath($parts[1])] = $parts[0][0] ?? 'M';
            }
        }

        $files = [];
        foreach ($numstat as $line) {
            $parts = explode("\t", $line, 3);
            if (count($parts) !== 3) {
                continue;
            }
            $path = self::unquotePath($parts[2]);
            $binary = $parts[0] === '-';
            $files[] = [
                'path' => $path,
                'status' => $status[$path] ?? 'M',
                'additions' => $binary ? 0 : (int) $parts[0],
                'deletions' => $binary ? 0 : (int) $parts[1],
                'binary' => $binary,
            ];
        }

        return $files;
    }

    /**
     * Parse a unified diff of one file into hunks with old/new line numbers.
     *
     * @param  int  $maxLines  Stop after this many diff lines and set `truncated`.
     * @return array{binary: bool, truncated: bool, hunks: list<array{header: string,
     *                    lines: list<array{type: 'context'|'add'|'del', old: int|null, new: int|null, text: string}>}>}
     */
    public static function unifiedDiff(string $diff, int $maxLines): array
    {
        $result = ['binary' => false, 'truncated' => false, 'hunks' => []];
        $hunk = null;
        $old = $new = 0;
        $count = 0;

        foreach (explode("\n", $diff) as $line) {
            if (preg_match('/^@@ -(\d+)(?:,\d+)? \+(\d+)(?:,\d+)? @@ ?(.*)$/', $line, $m)) {
                if ($hunk !== null) {
                    $result['hunks'][] = $hunk;
                }
                $old = (int) $m[1];
                $new = (int) $m[2];
                $hunk = ['header' => $m[3], 'lines' => []];

                continue;
            }
            if ($hunk === null) {
                if (str_starts_with($line, 'Binary files ') || str_starts_with($line, 'GIT binary patch')) {
                    $result['binary'] = true;
                }

                continue;
            }
            if ($line === '' || $line[0] === '\\') {
                continue; // end of output, or "\ No newline at end of file"
            }
            if (++$count > $maxLines) {
                $result['truncated'] = true;
                break;
            }

            $text = substr($line, 1);
            $hunk['lines'][] = match ($line[0]) {
                '+' => ['type' => 'add', 'old' => null, 'new' => $new++, 'text' => $text],
                '-' => ['type' => 'del', 'old' => $old++, 'new' => null, 'text' => $text],
                default => ['type' => 'context', 'old' => $old++, 'new' => $new++, 'text' => $text],
            };
        }

        if ($hunk !== null) {
            $result['hunks'][] = $hunk;
        }

        return $result;
    }
}

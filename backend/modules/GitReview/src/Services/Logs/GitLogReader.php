<?php

declare(strict_types=1);

namespace Modules\GitReview\Services\Logs;

use Carbon\CarbonImmutable;

/**
 * Reads the Git audit log written by GitRunner (storage/logs/git-review-YYYY-MM-DD.log), newest entry first.
 * Only the end of a large file is read, so a busy day never slows the page.
 */
class GitLogReader
{
    /** Bytes read from the end of a day's file. */
    private const TAIL_BYTES = 4 * 1024 * 1024;

    private const LINE = '/^\[(?<time>[^\]]+)\] [\w.-]+\.(?<level>[A-Z]+): (?<message>.*?) (?<context>\{.*\})\s*$/';

    /**
     * @param  string  $directory  Folder holding the log files (storage/logs).
     * @param  string  $timezone  Time zone the log times are written in (app.timezone).
     */
    public function __construct(
        private readonly string $directory,
        private readonly string $timezone,
    ) {}

    /**
     * Days that have a log file, newest first.
     *
     * @return list<string> Y-m-d dates.
     */
    public function dates(): array
    {
        $dates = [];
        foreach (glob($this->directory.'/git-review-*.log') ?: [] as $file) {
            if (preg_match('/git-review-(\d{4}-\d{2}-\d{2})\.log$/', $file, $m)) {
                $dates[] = $m[1];
            }
        }
        rsort($dates);

        return $dates;
    }

    /**
     * Entries of one day, newest first. `truncated` is true when older entries were left out;
     * a missing file gives no entries.
     *
     * @param  string  $date  Y-m-d (already validated, so it cannot point outside the folder).
     * @param  string|null  $repo  Only entries for this absolute repository path; null for all.
     * @param  int  $limit  Most entries returned.
     * @return array{entries: list<array<string, mixed>>, truncated: bool}
     */
    public function read(string $date, ?string $repo, int $limit): array
    {
        $file = $this->directory.'/git-review-'.$date.'.log';
        if (! is_file($file) || ! is_readable($file)) {
            return ['entries' => [], 'truncated' => false];
        }

        [$lines, $cut] = $this->tail($file);
        $entries = [];
        foreach (array_reverse($lines) as $line) {
            $entry = $this->parse($line);
            if ($entry === null || ($repo !== null && $entry['repo'] !== $repo)) {
                continue;
            }
            if (count($entries) === $limit) {
                return ['entries' => $entries, 'truncated' => true];
            }
            $entries[] = $entry;
        }

        return ['entries' => $entries, 'truncated' => $cut];
    }

    /**
     * One log line as an entry, or null when the line is not a Git audit line.
     *
     * @return array{time: string, level: string, result: string, repo: string, args: list<string>, user_id: mixed,
     *               duration_ms: int, exit_code: int|null, output_bytes: int|null, error: string|null}|null
     */
    public function parse(string $line): ?array
    {
        if (! preg_match(self::LINE, $line, $m) || ! str_starts_with($m['message'], 'git ')) {
            return null;
        }
        $context = json_decode($m['context'], true);
        if (! is_array($context) || ! isset($context['args']) || ! is_array($context['args'])) {
            return null;
        }

        try {
            $time = CarbonImmutable::parse($m['time'], $this->timezone)->toIso8601String();
        } catch (\Throwable) {
            return null;
        }

        return [
            'time' => $time,
            'level' => strtolower($m['level']),
            'result' => (string) ($context['result'] ?? substr($m['message'], 4)),
            'repo' => (string) ($context['repo'] ?? ''),
            'args' => array_values(array_map('strval', $context['args'])),
            'user_id' => $context['user_id'] ?? null,
            'duration_ms' => (int) ($context['duration_ms'] ?? 0),
            'exit_code' => isset($context['exit_code']) ? (int) $context['exit_code'] : null,
            'output_bytes' => isset($context['output_bytes']) ? (int) $context['output_bytes'] : null,
            'error' => isset($context['error']) ? (string) $context['error'] : null,
        ];
    }

    /**
     * Last lines of the file, at most TAIL_BYTES.
     *
     * @return array{0: list<string>, 1: bool} lines, and whether the start of the file was skipped.
     */
    private function tail(string $file): array
    {
        $size = (int) filesize($file);
        $handle = fopen($file, 'rb');
        if ($handle === false) {
            return [[], false];
        }
        $cut = $size > self::TAIL_BYTES;
        if ($cut) {
            fseek($handle, -self::TAIL_BYTES, SEEK_END);
        }
        $data = (string) stream_get_contents($handle);
        fclose($handle);

        $lines = explode("\n", $data);
        if ($cut) {
            array_shift($lines); // first line is partial
        }

        return [array_values(array_filter($lines, fn (string $l) => $l !== '')), $cut];
    }
}

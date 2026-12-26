<?php

declare(strict_types=1);

namespace Modules\GitReview\Services\Tracking;

use Modules\GitReview\Exceptions\GitReviewException;
use Modules\GitReview\Services\Git\CommitResolver;
use Modules\GitReview\Services\Git\GitOutput;
use Modules\GitReview\Services\Git\GitRunner;
use Modules\GitReview\Services\Git\HistoryReader;

/**
 * Tracking: search the history of one branch or of all branches (docs/modules/git-review/plan.md §10.12).
 * Every user value reaches Git as a literal: --fixed-strings for author/message, -S (no regex) for code,
 * ':(literal)' for paths. Nothing is saved.
 */
class TrackingService
{
    /** Most commits read when listing authors. */
    private const AUTHOR_SCAN_LIMIT = 20000;

    /** Most files listed for the file picker. */
    private const MAX_FILES = 100000;

    /** Most diff lines kept per commit in a line history. */
    private const MAX_HISTORY_LINES = 400;

    /** Most snippet places blamed in one request. */
    private const MAX_BLAMED = 5;

    public function __construct(
        private readonly GitRunner $git,
        private readonly CommitResolver $resolver,
        private readonly int $maxCommits,
    ) {}

    /**
     * Commits matching every given filter, with their files and a summary by author and by file.
     *
     * @param  array{ref: string|null, since: string, until: string, author: string|null, path: string|null,
     *               text: string|null, message: string|null, merges: bool}  $q  ref null = all branches (local and remote);
     *                                                                           dates are Y-m-d; text = code added or removed (exact).
     * @return array<string, mixed> commits, authors, files, totals, truncated.
     *
     * @throws GitReviewException REF_NOT_FOUND, GIT_TIMEOUT (narrow the search), Git errors.
     */
    public function commits(string $repoPath, array $q): array
    {
        $base = ['log', GitOutput::COMMIT_FORMAT, '--max-count='.($this->maxCommits + 1), ...$this->filters($repoPath, $q)];
        $tail = [...$this->revisions($repoPath, $q['ref']), '--', ...$this->pathspec($q['path'])];

        $commits = GitOutput::commits($this->git->run($repoPath, [...$base, ...$tail]));
        $truncated = count($commits) > $this->maxCommits;
        $commits = array_slice($commits, 0, $this->maxCommits);

        $files = [];
        if ($commits !== []) {
            $numstat = GitOutput::commits($this->git->run($repoPath, [...$base, '--numstat', ...HistoryReader::DIFF_SAFETY, ...$tail]));
            $names = array_column(GitOutput::commits($this->git->run($repoPath, [...$base, '--name-status', ...HistoryReader::DIFF_SAFETY, ...$tail])), 'lines', 'sha');
            foreach ($numstat as $commit) {
                $files[$commit['sha']] = GitOutput::changedFiles($commit['lines'], $names[$commit['sha']] ?? []);
            }
        }

        $list = [];
        foreach ($commits as $commit) {
            unset($commit['lines']);
            $commit['is_merge'] = count($commit['parents']) > 1;
            $commit['files'] = $files[$commit['sha']] ?? [];
            $commit['diff_from'] = $commit['parents'][0] ?? CommitResolver::EMPTY_TREE;
            $list[] = $commit;
        }

        return [
            'commits' => $list,
            'authors' => $this->byAuthor($list),
            'files' => $this->byFile($list),
            'totals' => [
                'commits' => count($list),
                'files' => count(array_unique(array_merge([], ...array_map(fn (array $c) => array_column($c['files'], 'path'), $list)))),
                'additions' => array_sum(array_map(fn (array $c) => array_sum(array_column($c['files'], 'additions')), $list)),
                'deletions' => array_sum(array_map(fn (array $c) => array_sum(array_column($c['files'], 'deletions')), $list)),
            ],
            'truncated' => $truncated,
        ];
    }

    /**
     * People who made commits in the period, most commits first (for the author picker).
     *
     * @param  string|null  $ref  null = all branches.
     * @return list<array{name: string, email: string, commits: int}>
     *
     * @throws GitReviewException REF_NOT_FOUND, Git errors.
     */
    public function authors(string $repoPath, ?string $ref, string $since, string $until): array
    {
        $output = $this->git->run($repoPath, [
            'log', '--format=%aN%x1f%aE', '--max-count='.self::AUTHOR_SCAN_LIMIT, '--no-merges',
            '--since='.$this->resolver->dayBoundary($since, false), '--until='.$this->resolver->dayBoundary($until, true),
            ...$this->revisions($repoPath, $ref), '--',
        ]);

        $authors = [];
        foreach (explode("\n", $output) as $row) {
            if (! str_contains($row, "\x1f")) {
                continue;
            }
            [$name, $email] = explode("\x1f", $row, 2);
            $key = strtolower($email);
            $authors[$key] ??= ['name' => $name, 'email' => $email, 'commits' => 0];
            $authors[$key]['commits']++;
        }
        $authors = array_values($authors);
        usort($authors, fn (array $a, array $b) => $b['commits'] <=> $a['commits'] ?: strcmp($a['name'], $b['name']));

        return $authors;
    }

    /**
     * Files and folders on a branch now (for the file picker).
     *
     * @return array{files: list<string>, folders: list<string>, truncated: bool}
     *
     * @throws GitReviewException REF_NOT_FOUND, Git errors.
     */
    public function files(string $repoPath, string $ref): array
    {
        $this->resolver->assertRefExists($repoPath, $ref);
        $paths = array_values(array_filter(explode("\0", $this->git->run($repoPath, ['ls-tree', '-r', '-z', '--name-only', $ref]))));
        $truncated = count($paths) > self::MAX_FILES;
        $paths = array_slice($paths, 0, self::MAX_FILES);

        $folders = [];
        foreach ($paths as $path) {
            for ($dir = dirname($path); $dir !== '.' && ! isset($folders[$dir]); $dir = dirname($dir)) {
                $folders[$dir] = true;
            }
        }
        $folders = array_keys($folders);
        sort($folders);

        return ['files' => $paths, 'folders' => $folders, 'truncated' => $truncated];
    }

    /**
     * Who wrote a pasted piece of code on a branch, and how those lines changed over the period.
     * Without a file only the pickaxe search runs, over the whole branch.
     *
     * - matches: each place the snippet is found now, with git blame per line. Lines not changed in the
     *   period are marked `boundary` (older than the period).
     * - history: `git log -L` of the first place: every commit in the period that changed those lines, with its diff.
     * - pickaxe: commits in the period that added or removed the snippet's longest line (also finds deleted code),
     *   each with the files where that line was added or removed.
     *
     * @param  array{ref: string, path: string|null, snippet: string, since: string, until: string}  $q
     * @return array<string, mixed>
     *
     * @throws GitReviewException REF_NOT_FOUND, GIT_TIMEOUT, Git errors. A file missing on the branch is not an error:
     *                            `file_exists` is false and only the pickaxe search runs (finds deleted code).
     */
    public function code(string $repoPath, array $q): array
    {
        $this->resolver->assertRefExists($repoPath, $q['ref']);
        $since = '--since='.$this->resolver->dayBoundary($q['since'], false);
        $until = '--until='.$this->resolver->dayBoundary($q['until'], true);

        $content = null;
        if ($q['path'] !== null) {
            try {
                $content = $this->git->run($repoPath, ['cat-file', 'blob', $q['ref'].':'.$q['path']]);
            } catch (GitReviewException $e) {
                if ($e->errorCode !== 'GIT_FAILED') {
                    throw $e;
                }
            }
        }

        $found = $content === null ? ['matches' => [], 'partial' => false] : SnippetFinder::find($content, $q['snippet']);
        $matches = [];
        foreach (array_slice($found['matches'], 0, self::MAX_BLAMED) as $match) {
            $lines = GitOutput::blame($this->git->run($repoPath, [
                'blame', '--porcelain', '-w', $since, '-L', $match['start'].','.$match['end'], $q['ref'], '--', $q['path'],
            ]));
            $matches[] = [...$match, 'lines' => $lines, 'authors' => $this->lineAuthors($lines)];
        }

        $history = [];
        if ($matches !== []) {
            $first = $matches[0];
            $raw = GitOutput::commits($this->git->run($repoPath, [
                'log', GitOutput::COMMIT_FORMAT, '--no-ext-diff', '--no-textconv', $since, $until,
                '-L', $first['start'].','.$first['end'].':'.$q['path'], $q['ref'],
            ]));
            foreach ($raw as $commit) {
                $diff = array_values(array_filter($commit['lines'], fn (string $l) => preg_match('/^(@@|[ +-])/', $l) === 1 && ! preg_match('/^(\+\+\+|---) /', $l)));
                unset($commit['lines']);
                $history[] = [...$commit, 'diff' => array_slice($diff, 0, self::MAX_HISTORY_LINES), 'diff_truncated' => count($diff) > self::MAX_HISTORY_LINES];
            }
        }

        $needle = SnippetFinder::longestLine($q['snippet']);
        // With -S, --name-status lists only the files where the text was added or removed.
        $pickaxe = $needle === '' ? [] : array_map(function (array $c): array {
            $c['files'] = array_values(array_filter(array_map(
                fn (string $line) => str_contains($line, "\t") ? GitOutput::unquotePath(substr($line, strrpos($line, "\t") + 1)) : null,
                $c['lines'],
            )));
            unset($c['lines']);

            return $c;
        }, GitOutput::commits($this->git->run($repoPath, [
            'log', GitOutput::COMMIT_FORMAT, '--no-merges', '--name-status', ...HistoryReader::DIFF_SAFETY, '--max-count='.$this->maxCommits,
            $since, $until, '-S'.$needle, $q['ref'], '--', ...$this->pathspec($q['path']),
        ])));

        return [
            'ref' => $q['ref'],
            'path' => $q['path'],
            'file_exists' => $q['path'] !== null && $content !== null,
            'partial' => $found['partial'],
            'match_count' => count($found['matches']),
            'matches' => $matches,
            'history' => $history,
            'pickaxe' => ['text' => $needle, 'commits' => $pickaxe],
        ];
    }

    /**
     * @return list<string> log options for the filters.
     */
    private function filters(string $repoPath, array $q): array
    {
        $args = [
            '--since='.$this->resolver->dayBoundary($q['since'], false),
            '--until='.$this->resolver->dayBoundary($q['until'], true),
            '--fixed-strings',
        ];
        if (! $q['merges']) {
            $args[] = '--no-merges';
        }
        if ($q['author'] !== null) {
            $args[] = '--author='.$q['author'];
        }
        if ($q['message'] !== null) {
            $args[] = '--grep='.$q['message'];
        }
        if ($q['text'] !== null) {
            $args[] = '-S'.$q['text'];
        } else {
            // Names and messages ignore case; code text (-S) must match exactly.
            $args[] = '--regexp-ignore-case';
        }

        return $args;
    }

    /**
     * @return list<string> one validated branch, or every local and remote branch.
     */
    private function revisions(string $repoPath, ?string $ref): array
    {
        if ($ref === null) {
            return ['--branches', '--remotes'];
        }
        $this->resolver->assertRefExists($repoPath, $ref);

        return [$ref];
    }

    /**
     * @return list<string>
     */
    private function pathspec(?string $path): array
    {
        return $path === null ? [] : [':(literal)'.$path];
    }

    /**
     * @param  list<array<string, mixed>>  $commits
     * @return list<array{name: string, email: string, commits: int, additions: int, deletions: int}>
     */
    private function byAuthor(array $commits): array
    {
        $authors = [];
        foreach ($commits as $c) {
            $key = strtolower($c['email']);
            $authors[$key] ??= ['name' => $c['author'], 'email' => $c['email'], 'commits' => 0, 'additions' => 0, 'deletions' => 0];
            $authors[$key]['commits']++;
            $authors[$key]['additions'] += array_sum(array_column($c['files'], 'additions'));
            $authors[$key]['deletions'] += array_sum(array_column($c['files'], 'deletions'));
        }
        $authors = array_values($authors);
        usort($authors, fn (array $a, array $b) => $b['commits'] <=> $a['commits'] ?: strcmp($a['name'], $b['name']));

        return $authors;
    }

    /**
     * @param  list<array<string, mixed>>  $commits  Newest first.
     * @return list<array{path: string, commits: int, additions: int, deletions: int, last_changed_at: string, authors: list<string>}>
     */
    private function byFile(array $commits): array
    {
        $files = [];
        foreach ($commits as $c) {
            foreach ($c['files'] as $f) {
                $files[$f['path']] ??= ['path' => $f['path'], 'commits' => 0, 'additions' => 0, 'deletions' => 0, 'last_changed_at' => $c['committed_at'], 'authors' => []];
                $files[$f['path']]['commits']++;
                $files[$f['path']]['additions'] += $f['additions'];
                $files[$f['path']]['deletions'] += $f['deletions'];
                $files[$f['path']]['authors'][$c['author']] = true;
            }
        }
        $files = array_map(fn (array $f) => [...$f, 'authors' => array_keys($f['authors'])], array_values($files));
        usort($files, fn (array $a, array $b) => $b['commits'] <=> $a['commits'] ?: strcmp($a['path'], $b['path']));

        return $files;
    }

    /**
     * @param  list<array<string, mixed>>  $lines  Blame lines.
     * @return list<array{name: string, email: string, lines: int, older: bool}> `older` = lines from before the period.
     */
    private function lineAuthors(array $lines): array
    {
        $authors = [];
        foreach ($lines as $l) {
            $key = $l['boundary'] ? '(older)' : strtolower($l['email']);
            $authors[$key] ??= ['name' => $l['boundary'] ? 'Older than the period' : $l['author'], 'email' => $l['boundary'] ? '' : $l['email'], 'lines' => 0, 'older' => $l['boundary']];
            $authors[$key]['lines']++;
        }
        $authors = array_values($authors);
        usort($authors, fn (array $a, array $b) => $b['lines'] <=> $a['lines']);

        return $authors;
    }
}

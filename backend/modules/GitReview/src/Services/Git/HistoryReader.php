<?php

declare(strict_types=1);

namespace Modules\GitReview\Services\Git;

use Modules\GitReview\Exceptions\GitReviewException;

/**
 * Reads commit lists and file changes. Diff options always include --no-ext-diff and
 * --no-textconv so a repository's own config can never run an external program.
 */
class HistoryReader
{
    private const DIFF_SAFETY = ['--no-renames', '--no-ext-diff', '--no-textconv'];

    public function __construct(private readonly GitRunner $git) {}

    /**
     * Commits in a range, newest first.
     *
     * @param  list<string>  $range  e.g. ['<base>..<head>'] or ['<head>'].
     * @param  int  $limit  Most commits to return; `truncated` is true when there were more.
     * @param  bool  $withFiles  Also return each commit's changed files (for merges: against the first parent).
     * @param  string|null  $since  Only commits made at or after this moment (Git date, e.g. "2026-12-01 00:00:00 +0530").
     * @return array{commits: list<array{sha: string, parents: list<string>, author: string, email: string,
     *                    committed_at: string, subject: string, is_merge: bool,
     *                    files: list<array{path: string, status: string, additions: int, deletions: int, binary: bool}>}>,
     *               truncated: bool}
     *
     * @throws GitReviewException on Git errors.
     */
    public function commits(string $repoPath, array $range, bool $firstParent, bool $noMerges, int $limit, bool $withFiles, ?string $since = null): array
    {
        $base = ['log', GitOutput::COMMIT_FORMAT, '--max-count='.($limit + 1)];
        if ($since !== null) {
            $base[] = '--since='.$since;
        }
        if ($firstParent) {
            $base[] = '--first-parent';
        }
        if ($noMerges) {
            $base[] = '--no-merges';
        }
        $tail = [...$range, '--'];

        $commits = GitOutput::commits($this->git->run($repoPath, [...$base, ...$tail]));
        $truncated = count($commits) > $limit;
        $commits = array_slice($commits, 0, $limit);

        $files = [];
        if ($withFiles && $commits !== []) {
            $numstat = GitOutput::commits($this->git->run($repoPath, [...$base, '--numstat', ...self::DIFF_SAFETY, ...$tail]));
            $names = GitOutput::commits($this->git->run($repoPath, [...$base, '--name-status', ...self::DIFF_SAFETY, ...$tail]));
            $nameLines = array_column($names, 'lines', 'sha');
            foreach ($numstat as $commit) {
                $files[$commit['sha']] = GitOutput::changedFiles($commit['lines'], $nameLines[$commit['sha']] ?? []);
            }
        }

        $list = [];
        foreach ($commits as $commit) {
            unset($commit['lines']);
            $commit['is_merge'] = count($commit['parents']) > 1;
            $commit['files'] = $files[$commit['sha']] ?? [];
            $list[] = $commit;
        }

        return ['commits' => $list, 'truncated' => $truncated];
    }

    /**
     * Changed files of each given (non-merge) commit against its parent.
     *
     * @param  list<string>  $shas  Full commit hashes.
     * @return array<string, list<array{path: string, status: string, additions: int, deletions: int, binary: bool}>> by commit hash.
     *
     * @throws GitReviewException on Git errors.
     */
    public function filesOf(string $repoPath, array $shas): array
    {
        if ($shas === []) {
            return [];
        }
        $base = ['log', '--no-walk=unsorted', GitOutput::COMMIT_FORMAT];
        $numstat = GitOutput::commits($this->git->run($repoPath, [...$base, '--numstat', ...self::DIFF_SAFETY, ...$shas, '--']));
        $names = array_column(GitOutput::commits($this->git->run($repoPath, [...$base, '--name-status', ...self::DIFF_SAFETY, ...$shas, '--'])), 'lines', 'sha');

        $files = [];
        foreach ($numstat as $commit) {
            $files[$commit['sha']] = GitOutput::changedFiles($commit['lines'], $names[$commit['sha']] ?? []);
        }

        return $files;
    }

    /**
     * Number of merge commits on the first-parent line of a range.
     *
     * @param  list<string>  $range
     *
     * @throws GitReviewException on Git errors.
     */
    public function countMerges(string $repoPath, array $range): int
    {
        return (int) trim($this->git->run($repoPath, ['rev-list', '--count', '--first-parent', '--merges', ...$range, '--']));
    }

    /**
     * Files that differ between two commits.
     *
     * @return list<array{path: string, status: string, additions: int, deletions: int, binary: bool}>
     *
     * @throws GitReviewException on Git errors.
     */
    public function changedFiles(string $repoPath, string $from, string $to): array
    {
        $numstat = $this->git->run($repoPath, ['diff', '--numstat', ...self::DIFF_SAFETY, $from, $to, '--']);
        $names = $this->git->run($repoPath, ['diff', '--name-status', ...self::DIFF_SAFETY, $from, $to, '--']);

        return GitOutput::changedFiles(
            array_values(array_filter(explode("\n", $numstat))),
            array_values(array_filter(explode("\n", $names))),
        );
    }

    /**
     * The diff of one file between two commits, parsed into hunks.
     *
     * @param  string  $path  File path, matched literally (no wildcards).
     * @return array{binary: bool, truncated: bool, hunks: list<array<string, mixed>>} See GitOutput::unifiedDiff().
     *
     * @throws GitReviewException on Git errors.
     */
    public function fileDiff(string $repoPath, string $from, string $to, string $path, int $maxLines): array
    {
        $diff = $this->git->run($repoPath, [
            'diff', '--no-color', '-U3', ...self::DIFF_SAFETY, $from, $to, '--', ':(literal)'.$path,
        ]);

        return GitOutput::unifiedDiff($diff, $maxLines);
    }
}

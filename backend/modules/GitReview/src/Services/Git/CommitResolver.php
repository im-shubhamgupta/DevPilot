<?php

declare(strict_types=1);

namespace Modules\GitReview\Services\Git;

use Carbon\CarbonImmutable;
use Modules\GitReview\Exceptions\GitReviewException;

/**
 * Finds commits: a branch's commit at a date, a common ancestor, or a commit by hash.
 */
class CommitResolver
{
    /** Git's built-in empty tree: the "before" side when a branch had no commit yet. */
    public const EMPTY_TREE = '4b825dc642cb6eb9a060e54bf8d69288fbee4904';

    public function __construct(
        private readonly GitRunner $git,
        private readonly string $timezone,
    ) {}

    /**
     * The branch's newest commit (on its own line, first parent) at the end of $date,
     * or null when the branch had no commit by then.
     *
     * @param  string  $ref  Full ref, e.g. refs/heads/dev_master (already validated).
     * @param  string  $date  Y-m-d, read in the configured time zone; the whole day counts.
     * @return array{sha: string, parents: list<string>, author: string, email: string, committed_at: string, subject: string}|null
     *
     * @throws GitReviewException REF_NOT_FOUND when the branch does not exist; Git errors.
     */
    public function atEndOfDay(string $repoPath, string $ref, string $date): ?array
    {
        $this->assertRefExists($repoPath, $ref);

        $before = $this->dayBoundary($date, true);
        $commits = GitOutput::commits($this->git->run($repoPath, [
            'log', '-1', '--first-parent', '--before='.$before, GitOutput::COMMIT_FORMAT, $ref, '--',
        ]));

        if ($commits === []) {
            return null;
        }
        unset($commits[0]['lines']);

        return $commits[0];
    }

    /**
     * A day's start or end as a Git date in the configured time zone, e.g. "2026-12-01 00:00:00 +0530".
     *
     * @param  string  $date  Y-m-d.
     */
    public function dayBoundary(string $date, bool $end): string
    {
        $day = CarbonImmutable::createFromFormat('!Y-m-d', $date, $this->timezone);

        return ($end ? $day->endOfDay() : $day->startOfDay())->format('Y-m-d H:i:s O');
    }

    /**
     * Newest common ancestor of two commits, or null when they share no history.
     *
     * @throws GitReviewException on Git errors other than "no common ancestor".
     */
    public function mergeBase(string $repoPath, string $a, string $b): ?string
    {
        try {
            $sha = trim($this->git->run($repoPath, ['merge-base', $a, $b]));
        } catch (GitReviewException $e) {
            if ($e->errorCode === 'GIT_FAILED' && $e->getMessage() === 'Git command failed.') {
                return null; // merge-base exits 1 without a message when there is no common ancestor
            }
            throw $e;
        }

        return $sha === '' ? null : $sha;
    }

    /**
     * Make sure $sha is a commit (or the empty tree) in this repository.
     *
     * @throws GitReviewException COMMIT_NOT_FOUND.
     */
    public function assertCommit(string $repoPath, string $sha): void
    {
        if ($sha === self::EMPTY_TREE) {
            return;
        }
        try {
            $type = trim($this->git->run($repoPath, ['cat-file', '-t', $sha]));
        } catch (GitReviewException) {
            throw GitReviewException::commitNotFound($sha);
        }
        if ($type !== 'commit') {
            throw GitReviewException::commitNotFound($sha);
        }
    }

    /**
     * Make sure a full branch ref (refs/heads/… or refs/remotes/…) exists.
     *
     * @throws GitReviewException REF_NOT_FOUND.
     */
    public function assertRefExists(string $repoPath, string $ref): void
    {
        $found = trim($this->git->run($repoPath, ['for-each-ref', '--format=%(refname)', $ref]));
        if ($found !== $ref) {
            throw GitReviewException::refNotFound($ref);
        }
    }
}

<?php

declare(strict_types=1);

namespace Modules\GitReview\Services\Git;

use Carbon\CarbonImmutable;
use Modules\GitReview\Exceptions\GitReviewException;

/**
 * Lists the local and remote-tracking branches of a repository with their last commit.
 */
class BranchLister
{
    public function __construct(private readonly GitRunner $git) {}

    /**
     * Branches newest first. Remote "HEAD" pointers (origin/HEAD) are skipped.
     *
     * @param  string  $repoPath  Absolute repository path from RepoPath::resolve().
     * @return list<array{name: string, ref: string, type: 'local'|'remote', sha: string,
     *                    last_commit_at: string, author: string, subject: string}>
     *                    `last_commit_at` is the commit date in ISO 8601.
     *
     * @throws GitReviewException when Git fails (see GitRunner::run()).
     */
    public function list(string $repoPath): array
    {
        $output = $this->git->run($repoPath, [
            'for-each-ref',
            '--format=%(refname)%00%(objectname)%00%(committerdate:unix)%00%(authorname)%00%(subject)',
            'refs/heads/',
            'refs/remotes/',
        ]);

        $branches = [];
        foreach (explode("\n", trim($output)) as $line) {
            $fields = explode("\0", $line);
            if (count($fields) !== 5) {
                continue;
            }
            [$ref, $sha, $time, $author, $subject] = $fields;

            $local = str_starts_with($ref, 'refs/heads/');
            $name = substr($ref, $local ? strlen('refs/heads/') : strlen('refs/remotes/'));
            if (! $local && str_ends_with($name, '/HEAD')) {
                continue;
            }

            $branches[] = [
                'name' => $name,
                'ref' => $ref,
                'type' => $local ? 'local' : 'remote',
                'sha' => $sha,
                'last_commit_at' => CarbonImmutable::createFromTimestamp((int) $time)->toIso8601String(),
                'author' => $author,
                'subject' => $subject,
            ];
        }

        usort($branches, fn (array $a, array $b) => strcmp($b['last_commit_at'], $a['last_commit_at']) ?: strcmp($a['name'], $b['name']));

        return $branches;
    }
}

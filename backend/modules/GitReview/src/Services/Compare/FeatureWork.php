<?php

declare(strict_types=1);

namespace Modules\GitReview\Services\Compare;

/**
 * Finds the commits written for one feature branch (pure logic on commit lists; no Git calls).
 *
 * Walk the feature's first-parent line from its tip:
 * - a normal commit is feature work;
 * - a merge that brings the base branch in ("sync": its other parent is on the base line, or its
 *   message names the base branch) is skipped with everything it brought;
 * - any other merge (a teammate's pull of the same branch, a sub-branch) is followed: its other
 *   side is feature work too.
 * The walk stops at commits on the base branch's own line. Merges on the base line whose message
 * names the feature ("Merge pull request … from org/feature-x") are followed too, so work that was
 * merged into the base earlier and then continued is still counted.
 *
 * Lists are in walk order (newest first on each line).
 *
 * Known limit: a branch merged into the base by fast-forward (no merge commit) cannot be told apart.
 */
final class FeatureWork
{
    /**
     * @param  list<array{sha: string, parents: list<string>, subject: string}>  $graph  Commits reachable from the feature tip in the date range.
     * @param  list<array{sha: string, parents: list<string>, subject: string}>  $baseLine  The base branch's first-parent line in the date range.
     * @param  string  $baseName  Short base branch name, e.g. "dev_master".
     * @param  string  $featureName  Short feature branch name, e.g. "feature-mp-registration".
     * @param  string  $tip  Feature tip commit.
     * @return array{work: list<array<string, mixed>>, sync_merges: list<array<string, mixed>>, followed_merges: list<array<string, mixed>>}
     */
    public static function collect(array $graph, array $baseLine, string $baseName, string $featureName, string $tip): array
    {
        $commits = array_column($graph, null, 'sha');
        $onBase = array_fill_keys(array_column($baseLine, 'sha'), true);

        $work = $sync = $followed = [];
        $stack = [$tip];

        foreach ($baseLine as $commit) {
            if (count($commit['parents']) > 1 && self::mentions($featureName, $commit['subject'])) {
                $followed[] = $commit;
                array_push($stack, ...array_slice($commit['parents'], 1));
            }
        }

        $seen = [];
        while ($stack !== []) {
            $sha = array_pop($stack);
            while ($sha !== null && isset($commits[$sha]) && ! isset($seen[$sha]) && ! isset($onBase[$sha])) {
                $seen[$sha] = true;
                $commit = $commits[$sha];
                $others = array_slice($commit['parents'], 1);

                if ($others === []) {
                    $work[] = $commit;
                } elseif (self::mentions($baseName, $commit['subject']) || array_filter($others, fn (string $p) => isset($onBase[$p])) !== []) {
                    $sync[] = $commit;
                } else {
                    $followed[] = $commit;
                    array_push($stack, ...$others);
                }

                $sha = $commit['parents'][0] ?? null;
            }
        }

        return ['work' => $work, 'sync_merges' => $sync, 'followed_merges' => $followed];
    }

    /**
     * Short branch name from a full ref: refs/heads/x -> x, refs/remotes/origin/x -> x.
     */
    public static function shortName(string $ref): string
    {
        if (str_starts_with($ref, 'refs/heads/')) {
            return substr($ref, strlen('refs/heads/'));
        }
        if (str_starts_with($ref, 'refs/remotes/')) {
            $rest = substr($ref, strlen('refs/remotes/'));

            return str_contains($rest, '/') ? substr($rest, strpos($rest, '/') + 1) : $rest;
        }

        return $ref;
    }

    /**
     * True when $subject names the branch as a whole word ("origin/dev_master" counts; "dev_master2" does not).
     */
    public static function mentions(string $branch, string $subject): bool
    {
        return $branch !== '' && preg_match('/(?<![\w.-])'.preg_quote($branch, '/').'(?![\w.-])/', $subject) === 1;
    }
}

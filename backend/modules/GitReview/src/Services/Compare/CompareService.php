<?php

declare(strict_types=1);

namespace Modules\GitReview\Services\Compare;

use Carbon\CarbonImmutable;
use Modules\GitReview\Exceptions\GitReviewException;
use Modules\GitReview\Services\Git\CommitResolver;
use Modules\GitReview\Services\Git\HistoryReader;

/**
 * Compares branches by date (docs/modules/git-review/plan.md §10.2).
 *
 * - snapshot: base branch at the end of one day vs head branch at the end of another day.
 *   Changes are counted from their common ancestor, like a pull request.
 * - range: what came into one branch between two days.
 *
 * Scope "feature" (snapshot only) lists every commit written for the feature branch between the two
 * days, by anyone, without the base branch's work brought in by sync merges (see FeatureWork).
 * Scope "own" keeps only the branch's own commits: first-parent line, no merge commits,
 * chosen authors. Scope "all" shows every changed file.
 */
class CompareService
{
    /** Most commits read to walk the history in feature scope. */
    private const GRAPH_LIMIT = 5000;

    public function __construct(
        private readonly CommitResolver $commits,
        private readonly HistoryReader $history,
        private readonly int $maxCommits,
    ) {}

    /**
     * Run a compare. Range mode arrives as base_ref = head_ref = the branch,
     * base_date = first day, head_date = last day. `authors` null = the main author.
     *
     * @param  array{mode: 'snapshot'|'range', base_ref: string, base_date: string, head_ref: string, head_date: string,
     *               scope: 'feature'|'own'|'all', first_parent: bool, no_merges: bool, authors: list<string>|null}  $input
     * @return array<string, mixed> Shape in docs/modules/git-review/plan.md §10.11.
     *
     * @throws GitReviewException REF_NOT_FOUND, NO_COMMIT_AT_DATE, NO_COMMON_HISTORY, Git errors.
     */
    public function compare(string $repoPath, array $input): array
    {
        if ($input['scope'] === 'feature') {
            return $this->feature($repoPath, $input);
        }

        [$base, $head, $diffFrom] = $input['mode'] === 'range'
            ? $this->resolveRange($repoPath, $input)
            : $this->resolveSnapshot($repoPath, $input);

        $range = $base === null ? [$head['sha']] : [$base['sha'].'..'.$head['sha']];
        $warnings = [];

        if ($input['scope'] === 'all') {
            $log = $this->history->commits($repoPath, $range, false, false, $this->maxCommits, false);
            $files = $this->history->changedFiles($repoPath, $diffFrom, $head['sha']);
            $authors = $this->authorSummary($log['commits']);
            $selected = [];
            $commits = $log['commits'];
        } else {
            $log = $this->history->commits($repoPath, $range, $input['first_parent'], $input['no_merges'], $this->maxCommits, true);
            $authors = $this->authorSummary($log['commits']);
            $selected = $input['authors'] ?? array_slice(array_column($authors, 'email'), 0, 1);
            $wanted = array_map('strtolower', $selected);
            $commits = array_values(array_filter($log['commits'], fn (array $c) => in_array(strtolower($c['email']), $wanted, true)));
            $files = $this->combineFiles($commits);

            $hidden = count($log['commits']) - count($commits);
            if ($hidden > 0) {
                $warnings[] = "{$hidden} commit(s) by other authors on this branch's own line are hidden by the author filter (for example a fast-forward sync). Pick more authors to see them.";
            }
            if ($input['first_parent']) {
                $merges = $this->history->countMerges($repoPath, $range);
                if ($merges > 0) {
                    $warnings[] = "{$merges} merge commit(s) bring other work into this branch; their content is not shown. Conflict fixes made inside a merge are not shown yet.";
                }
            }
        }

        if ($log['truncated']) {
            $warnings[] = "Only the newest {$this->maxCommits} commits are listed.";
        }

        foreach ($commits as &$commit) {
            $commit['diff_from'] = $commit['parents'][0] ?? CommitResolver::EMPTY_TREE;
        }
        unset($commit);

        return [
            'mode' => $input['mode'],
            'scope' => $input['scope'],
            'base' => $base,
            'head' => $head,
            'diff_from' => $diffFrom,
            'filters' => [
                'first_parent' => $input['scope'] === 'own' && $input['first_parent'],
                'no_merges' => $input['scope'] === 'own' && $input['no_merges'],
                'authors' => array_values($selected),
            ],
            'authors' => $authors,
            'commits' => $commits,
            'files' => $files,
            'warnings' => $warnings,
        ];
    }

    /**
     * Feature scope: commits written for head_ref from the start of base_date to the end of head_date,
     * by anyone; `authors` null = everyone.
     *
     * @return array<string, mixed>
     *
     * @throws GitReviewException NO_COMMIT_AT_DATE, Git errors.
     */
    private function feature(string $repoPath, array $input): array
    {
        $head = $this->commits->atEndOfDay($repoPath, $input['head_ref'], $input['head_date'])
            ?? throw GitReviewException::noCommitAtDate($input['head_ref'], $input['head_date']);
        $base = $this->commits->atEndOfDay($repoPath, $input['base_ref'], $input['head_date'])
            ?? throw GitReviewException::noCommitAtDate($input['base_ref'], $input['head_date']);
        $since = $this->commits->dayBoundary($input['base_date'], false);

        $graph = $this->history->commits($repoPath, [$head['sha']], false, false, self::GRAPH_LIMIT, false, $since);
        $baseLine = $this->history->commits($repoPath, [$base['sha']], true, false, self::GRAPH_LIMIT, false, $since);
        $baseName = FeatureWork::shortName($input['base_ref']);
        $walk = FeatureWork::collect($graph['commits'], $baseLine['commits'], $baseName, FeatureWork::shortName($input['head_ref']), $head['sha']);

        $work = $walk['work'];
        usort($work, fn (array $a, array $b) => strcmp($b['committed_at'], $a['committed_at']));
        $warnings = [];
        if ($graph['truncated'] || $baseLine['truncated']) {
            $warnings[] = 'The history is too long to read in full; pick a shorter date range.';
        }
        if (count($work) > $this->maxCommits) {
            $warnings[] = "Only the newest {$this->maxCommits} commits are listed.";
            $work = array_slice($work, 0, $this->maxCommits);
        }

        $authors = $this->authorSummary($work);
        $selected = $input['authors'] ?? array_column($authors, 'email');
        $wanted = array_map('strtolower', $selected);
        $commits = array_values(array_filter($work, fn (array $c) => in_array(strtolower($c['email']), $wanted, true)));

        $files = $this->history->filesOf($repoPath, array_column($commits, 'sha'));
        foreach ($commits as &$commit) {
            $commit['files'] = $files[$commit['sha']] ?? [];
            $commit['diff_from'] = $commit['parents'][0] ?? CommitResolver::EMPTY_TREE;
        }
        unset($commit);

        if ($walk['sync_merges'] !== []) {
            $warnings[] = count($walk['sync_merges'])." merge(s) of {$baseName} into the feature were skipped: they bring other work, not this feature's.";
        }
        if ($walk['followed_merges'] !== []) {
            $warnings[] = count($walk['followed_merges']).' other merge(s) were followed (teammates\' pulls or this feature merged earlier), so their commits are counted.';
        }

        return [
            'mode' => 'snapshot',
            'scope' => 'feature',
            'base' => $base,
            'head' => $head,
            'diff_from' => $this->commits->mergeBase($repoPath, $base['sha'], $head['sha']) ?? CommitResolver::EMPTY_TREE,
            'filters' => ['first_parent' => false, 'no_merges' => true, 'authors' => array_values($selected)],
            'authors' => $authors,
            'commits' => $commits,
            'files' => $this->combineFiles($commits),
            'warnings' => $warnings,
        ];
    }

    /**
     * @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: string} base, head, diff start
     */
    private function resolveSnapshot(string $repoPath, array $input): array
    {
        $base = $this->commits->atEndOfDay($repoPath, $input['base_ref'], $input['base_date'])
            ?? throw GitReviewException::noCommitAtDate($input['base_ref'], $input['base_date']);
        $head = $this->commits->atEndOfDay($repoPath, $input['head_ref'], $input['head_date'])
            ?? throw GitReviewException::noCommitAtDate($input['head_ref'], $input['head_date']);

        $common = $this->commits->mergeBase($repoPath, $base['sha'], $head['sha'])
            ?? throw GitReviewException::noCommonHistory();

        return [$base, $head, $common];
    }

    /**
     * Range: base = the branch just before the first day (null if it did not exist yet), head = end of the last day.
     *
     * @return array{0: array<string, mixed>|null, 1: array<string, mixed>, 2: string}
     */
    private function resolveRange(string $repoPath, array $input): array
    {
        $dayBefore = CarbonImmutable::createFromFormat('!Y-m-d', $input['base_date'])->subDay()->format('Y-m-d');
        $base = $this->commits->atEndOfDay($repoPath, $input['base_ref'], $dayBefore);
        $head = $this->commits->atEndOfDay($repoPath, $input['base_ref'], $input['head_date'])
            ?? throw GitReviewException::noCommitAtDate($input['base_ref'], $input['head_date']);

        return [$base, $head, $base['sha'] ?? CommitResolver::EMPTY_TREE];
    }

    /**
     * Authors of the given commits with their commit counts, most commits first.
     *
     * @param  list<array<string, mixed>>  $commits
     * @return list<array{email: string, name: string, commits: int}>
     */
    private function authorSummary(array $commits): array
    {
        $authors = [];
        foreach ($commits as $commit) {
            $key = strtolower($commit['email']);
            $authors[$key] ??= ['email' => $commit['email'], 'name' => $commit['author'], 'commits' => 0];
            $authors[$key]['commits']++;
        }
        $authors = array_values($authors);
        usort($authors, fn (array $a, array $b) => $b['commits'] <=> $a['commits'] ?: strcmp($a['name'], $b['name']));

        return $authors;
    }

    /**
     * One entry per file across the selected commits (newest first): line counts are summed;
     * status is A if the oldest change added it, D if the newest change deleted it, else M.
     *
     * @param  list<array<string, mixed>>  $commits
     * @return list<array{path: string, status: string, additions: int, deletions: int, binary: bool}>
     */
    private function combineFiles(array $commits): array
    {
        $files = [];
        foreach (array_reverse($commits) as $commit) {
            foreach ($commit['files'] as $file) {
                $path = $file['path'];
                if (! isset($files[$path])) {
                    $files[$path] = $file;

                    continue;
                }
                $files[$path]['additions'] += $file['additions'];
                $files[$path]['deletions'] += $file['deletions'];
                $files[$path]['binary'] = $files[$path]['binary'] || $file['binary'];
                $files[$path]['status'] = $file['status'] === 'D' ? 'D' : ($files[$path]['status'] === 'A' ? 'A' : 'M');
            }
        }
        ksort($files, SORT_NATURAL);

        return array_values($files);
    }
}

<?php

declare(strict_types=1);

namespace Modules\GitReview\Tests\Unit;

use Modules\GitReview\Services\Compare\FeatureWork;
use PHPUnit\Framework\TestCase;

/**
 * Feature-work walk on hand-made commit graphs (no Git).
 *
 *   dev_master: b0 ─ b1 ─ M1(merge PR from feature-x: f1 f2) ─ b2 ─ b3
 *   feature-x:  f1 ─ f2 ─ (merged) ─ f3 ─ S(sync of b3) ─ f4 ─ P(teammate's pull of t1) ─ f5
 */
class FeatureWorkTest extends TestCase
{
    /** @return array{sha: string, parents: list<string>, subject: string} */
    private static function c(string $sha, array $parents, string $subject = 'work'): array
    {
        return ['sha' => $sha, 'parents' => $parents, 'subject' => $subject];
    }

    public function test_counts_feature_commits_skips_sync_follows_teammates_and_earlier_merge(): void
    {
        $graph = [
            self::c('f5', ['P']),
            self::c('P', ['f4', 't1'], "Merge branch 'feature-x' of github.com:org/shop into feature-x"),
            self::c('t1', ['S']),
            self::c('f4', ['S']),
            self::c('S', ['f3', 'b3'], "Merge branch 'dev_master' into feature-x"),
            self::c('b3', ['b2']),
            self::c('b2', ['M1']),
            self::c('f3', ['M1']),
            self::c('M1', ['b1', 'f2'], 'Merge pull request #7 from org/feature-x'),
            self::c('f2', ['f1']),
            self::c('f1', ['b0']),
            self::c('b1', ['b0']),
            self::c('b0', []),
        ];
        $baseLine = [self::c('b3', ['b2']), self::c('b2', ['M1']), $graph[8], self::c('b1', ['b0']), self::c('b0', [])];

        $walk = FeatureWork::collect($graph, $baseLine, 'dev_master', 'feature-x', 'f5');

        $work = array_column($walk['work'], 'sha');
        sort($work);
        $this->assertSame(['f1', 'f2', 'f3', 'f4', 'f5', 't1'], $work);
        $this->assertSame(['S'], array_column($walk['sync_merges'], 'sha'));
        $this->assertEqualsCanonicalizing(['M1', 'P'], array_column($walk['followed_merges'], 'sha'));
    }

    public function test_sync_merge_found_by_parent_even_without_branch_name_in_message(): void
    {
        $graph = [self::c('f2', ['S']), self::c('S', ['f1', 'b1'], 'Merge'), self::c('b1', ['b0']), self::c('f1', ['b0']), self::c('b0', [])];
        $baseLine = [self::c('b1', ['b0']), self::c('b0', [])];

        $walk = FeatureWork::collect($graph, $baseLine, 'dev_master', 'feature-x', 'f2');

        $this->assertSame(['f2', 'f1'], array_column($walk['work'], 'sha'));
        $this->assertSame(['S'], array_column($walk['sync_merges'], 'sha'));
    }

    public function test_stops_at_the_start_of_the_date_window(): void
    {
        // f0 is older than the window, so it is not in the graph.
        $walk = FeatureWork::collect([self::c('f1', ['f0'])], [], 'dev_master', 'feature-x', 'f1');

        $this->assertSame(['f1'], array_column($walk['work'], 'sha'));
    }

    public function test_branch_names(): void
    {
        $this->assertSame('feature-x', FeatureWork::shortName('refs/remotes/origin/feature-x'));
        $this->assertSame('team/feature-x', FeatureWork::shortName('refs/heads/team/feature-x'));
        $this->assertTrue(FeatureWork::mentions('dev_master', "Merge remote-tracking branch 'origin/dev_master' into x"));
        $this->assertFalse(FeatureWork::mentions('dev_master', 'Merge branch dev_master2'));
        $this->assertFalse(FeatureWork::mentions('feature-x', 'Merge branch feature-x-old'));
    }
}

<?php

declare(strict_types=1);

namespace Modules\GitReview\Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Testing\TestResponse;
use Modules\GitReview\Models\Repository;
use Modules\GitReview\Tests\Support\GitFixture;
use PHPUnit\Framework\Attributes\Group;

/**
 * The 1st/10th/20th scenario from docs/modules/git-review/plan.md §10.2 on a real throwaway repository.
 *
 *   dev_master: init(1st) ─ M1(10th, merges f1 f2) ─ C(13th, Ravi) ─ D(14th, Meena) ─ E(22nd)
 *   feature:    f1 f2 ─ (fast-forward to M1) ─ f3(12th) ─ S(15th, sync merge of C D) ─ f4(18th)
 *
 * Review dev_master@10th → feature@20th: "own" = f3, f4; "all" = f3, C, D, S, f4.
 */
#[Group('git')]
class CompareTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    private Repository $repo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/gr-compare-'.bin2hex(random_bytes(4));
        config(['git-review.repos_root' => $this->root, 'git-review.timezone' => 'Asia/Kolkata']);

        $git = GitFixture::create($this->root.'/Shop');
        $git->commit('README.md', "shop\n", 'init', '2026-12-01 10:00:00 +0530', 'Ravi');
        $git->branch('feature');
        $git->checkout('feature');
        $git->commit('signup.php', "<?php // v1\n", 'f1', '2026-12-03 10:00:00 +0530');
        $git->commit('signup.php', "<?php // v2\n", 'f2', '2026-12-05 10:00:00 +0530');
        $git->checkout('dev_master');
        $git->merge('feature', 'M1 merge feature', '2026-12-10 12:00:00 +0530', 'Ravi');
        $git->checkout('feature');
        $git->merge('dev_master', 'ff', '2026-12-10 12:00:00 +0530', 'Asha', fastForward: true);
        $git->commit('profile.php', "<?php\n// name\n", 'f3', '2026-12-12 10:00:00 +0530');
        $git->checkout('dev_master');
        $git->commit('cart.php', "<?php // cart\n", 'C', '2026-12-13 10:00:00 +0530', 'Ravi');
        $git->commit('pay.php', "<?php // pay\n", 'D', '2026-12-14 10:00:00 +0530', 'Meena');
        $git->checkout('feature');
        $git->merge('dev_master', 'S sync', '2026-12-15 10:00:00 +0530');
        $git->commit('profile.php', "<?php\n// name\n// photo\n", 'f4', '2026-12-18 10:00:00 +0530');
        $git->checkout('dev_master');
        $git->commit('late.php', "<?php\n", 'E', '2026-12-22 10:00:00 +0530', 'Ravi');

        $this->repo = Repository::query()->create(['name' => 'Shop', 'path' => 'Shop']);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function compare(array $query): TestResponse
    {
        return $this->actingAs(new GenericUser(['id' => 1]))
            ->getJson("/api/git-review/v1/repositories/{$this->repo->id}/compare?".http_build_query($query));
    }

    /** @return array<string, string> */
    private function snapshot(): array
    {
        return ['mode' => 'snapshot', 'base_ref' => 'refs/heads/dev_master', 'base_date' => '2026-12-10',
            'head_ref' => 'refs/heads/feature', 'head_date' => '2026-12-20'];
    }

    public function test_own_changes_show_only_the_owners_commits(): void
    {
        $res = $this->compare($this->snapshot())->assertOk();

        $this->assertSame(['f4', 'f3'], array_column($res->json('data.commits'), 'subject'));
        $this->assertSame('M1 merge feature', $res->json('data.base.subject'));
        $this->assertSame('f4', $res->json('data.head.subject'));
        $this->assertSame(['asha@example.test'], $res->json('data.filters.authors'));
        $this->assertSame([['path' => 'profile.php', 'status' => 'A', 'additions' => 3, 'deletions' => 0, 'binary' => false]], $res->json('data.files'));
        $this->assertStringContainsString('1 merge commit', implode(' ', $res->json('data.warnings')));
    }

    public function test_feature_work_counts_the_whole_feature_without_synced_base_work(): void
    {
        $res = $this->compare(['base_date' => '2026-12-01', 'scope' => 'feature'] + $this->snapshot())->assertOk();

        // f1, f2 were merged into dev_master (M1) and the branch went on: still this feature's work. C, D came by sync: not.
        $this->assertSame(['f4', 'f3', 'f2', 'f1'], array_column($res->json('data.commits'), 'subject'));
        $this->assertSame(['profile.php', 'signup.php'], array_column($res->json('data.files'), 'path'));
        $this->assertSame(['asha@example.test'], $res->json('data.filters.authors'));
        $this->assertStringContainsString('1 merge(s) of dev_master', implode(' ', $res->json('data.warnings')));
    }

    public function test_all_changes_include_work_from_others(): void
    {
        $res = $this->compare($this->snapshot() + ['scope' => 'all'])->assertOk();

        $subjects = array_column($res->json('data.commits'), 'subject');
        sort($subjects);
        $this->assertSame(['C', 'D', 'S sync', 'f3', 'f4'], $subjects);
        $this->assertSame(['cart.php', 'pay.php', 'profile.php'], array_column($res->json('data.files'), 'path'));
    }

    public function test_range_shows_what_came_into_a_branch_and_filters_by_author(): void
    {
        $range = ['mode' => 'range', 'ref' => 'refs/heads/dev_master', 'from' => '2026-12-13', 'to' => '2026-12-14'];

        $all = $this->compare($range + ['scope' => 'all'])->assertOk();
        $this->assertSame(['D', 'C'], array_column($all->json('data.commits'), 'subject'));

        $meena = $this->compare($range + ['authors' => ['meena@example.test']])->assertOk();
        $this->assertSame(['D'], array_column($meena->json('data.commits'), 'subject'));
        $this->assertStringContainsString('1 commit(s) by other authors', implode(' ', $meena->json('data.warnings')));
    }

    public function test_file_diff_of_an_own_commit(): void
    {
        $f4 = $this->compare($this->snapshot())->json('data.commits.0');

        $diff = $this->actingAs(new GenericUser(['id' => 1]))
            ->getJson("/api/git-review/v1/repositories/{$this->repo->id}/diff?".http_build_query([
                'from' => $f4['diff_from'], 'to' => $f4['sha'], 'path' => 'profile.php',
            ]))
            ->assertOk();

        $lines = $diff->json('data.hunks.0.lines');
        $this->assertSame(['type' => 'add', 'old' => null, 'new' => 3, 'text' => '// photo'], end($lines));
    }

    public function test_date_before_the_branch_existed_is_reported(): void
    {
        $this->compare(['base_date' => '2026-11-01'] + $this->snapshot())
            ->assertUnprocessable()
            ->assertJsonPath('code', 'NO_COMMIT_AT_DATE');
    }

    public function test_unknown_branch_is_reported(): void
    {
        $this->compare(['head_ref' => 'refs/heads/nope'] + $this->snapshot())
            ->assertUnprocessable()
            ->assertJsonPath('code', 'REF_NOT_FOUND');
    }
}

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
 * Tracking on a throwaway repository:
 *
 *   dev_master: init(1st, Ravi) ─ cart(5th, Ravi)
 *   feature:    (from init) ─ user v1(3rd, Asha) ─ user v2(12th, Meena: name line changed) ─ pay(15th, Asha)
 */
#[Group('git')]
class TrackingTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    private Repository $repo;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/gr-track-'.bin2hex(random_bytes(4));
        config(['git-review.repos_root' => $this->root, 'git-review.timezone' => 'Asia/Kolkata']);

        $git = GitFixture::create($this->root.'/Shop');
        $git->commit('README.md', "shop\n", 'init', '2026-12-01 10:00:00 +0530', 'Ravi');
        $git->branch('feature');
        $git->commit('cart.php', "<?php // cart\n", 'cart', '2026-12-05 10:00:00 +0530', 'Ravi');
        $git->checkout('feature');
        $git->commit('app/User.php', "<?php\nclass User\n{\n    public function name()\n    {\n        return 'x';\n    }\n}\n", 'user v1', '2026-12-03 10:00:00 +0530', 'Asha');
        $git->commit('app/User.php', "<?php\nclass User\n{\n    public function name()\n    {\n        return \$this->name;\n    }\n}\n", 'user v2', '2026-12-12 10:00:00 +0530', 'Meena');
        $git->commit('app/Pay.php', "<?php // pay\n", 'pay', '2026-12-15 10:00:00 +0530', 'Asha');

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
    private function track(string $what, array $query): TestResponse
    {
        return $this->actingAs(new GenericUser(['id' => 1]))
            ->getJson("/api/git-review/v1/repositories/{$this->repo->id}/tracking/{$what}?".http_build_query($query + ['since' => '2026-12-01', 'until' => '2026-12-20']));
    }

    public function test_a_persons_commits_and_files_on_all_branches(): void
    {
        $res = $this->track('commits', ['author' => 'asha'])->assertOk();

        $this->assertSame(['pay', 'user v1'], array_column($res->json('data.commits'), 'subject'));
        $this->assertSame(['app/Pay.php', 'app/User.php'], array_column($res->json('data.files'), 'path'));
        $this->assertSame(2, $res->json('data.totals.commits'));
    }

    public function test_one_branch_and_a_date_range(): void
    {
        $res = $this->track('commits', ['ref' => 'refs/heads/dev_master', 'since' => '2026-12-04'])->assertOk();

        $this->assertSame(['cart'], array_column($res->json('data.commits'), 'subject'));
    }

    public function test_a_files_changes_and_code_text(): void
    {
        $file = $this->track('commits', ['path' => 'app/User.php'])->assertOk();
        $this->assertSame(['user v2', 'user v1'], array_column($file->json('data.commits'), 'subject'));
        $this->assertSame(['Meena', 'Asha'], array_column($file->json('data.authors'), 'name'));

        $folder = $this->track('commits', ['path' => 'app/'])->assertOk();
        $this->assertSame(3, $folder->json('data.totals.commits'));

        $text = $this->track('commits', ['text' => '$this->name'])->assertOk();
        $this->assertSame(['user v2'], array_column($text->json('data.commits'), 'subject'));
    }

    public function test_authors_and_files_pickers(): void
    {
        $this->track('authors', [])->assertOk()->assertJsonPath('data.0.name', 'Asha')->assertJsonCount(3, 'data');

        $files = $this->actingAs(new GenericUser(['id' => 1]))
            ->getJson("/api/git-review/v1/repositories/{$this->repo->id}/tracking/files?ref=refs/heads/feature")
            ->assertOk();
        $this->assertSame(['README.md', 'app/Pay.php', 'app/User.php'], $files->json('data.files'));
        $this->assertSame(['app'], $files->json('data.folders'));
    }

    public function test_who_wrote_a_piece_of_code(): void
    {
        $res = $this->actingAs(new GenericUser(['id' => 1]))
            ->postJson("/api/git-review/v1/repositories/{$this->repo->id}/tracking/code", [
                'ref' => 'refs/heads/feature', 'path' => 'app/User.php',
                'snippet' => "public function name()\n{\n  return \$this->name;\n}",
                'since' => '2026-12-01', 'until' => '2026-12-20',
            ])
            ->assertOk();

        $this->assertSame(4, $res->json('data.matches.0.start'));
        $this->assertSame(['Asha', 'Asha', 'Meena', 'Asha'], array_column($res->json('data.matches.0.lines'), 'author'));
        $this->assertSame(['user v2', 'user v1'], array_column($res->json('data.history'), 'subject'));
        $this->assertSame('return $this->name;', $res->json('data.pickaxe.text'));
        $this->assertSame(['user v2'], array_column($res->json('data.pickaxe.commits'), 'subject'));
    }

    public function test_who_wrote_without_a_file_searches_the_whole_branch(): void
    {
        $res = $this->actingAs(new GenericUser(['id' => 1]))
            ->postJson("/api/git-review/v1/repositories/{$this->repo->id}/tracking/code", [
                'ref' => 'refs/heads/feature', 'snippet' => 'return $this->name;', 'since' => '2026-12-01', 'until' => '2026-12-20',
            ])
            ->assertOk()
            ->assertJsonPath('data.file_exists', false)
            ->assertJsonCount(0, 'data.matches');

        $this->assertSame(['user v2'], array_column($res->json('data.pickaxe.commits'), 'subject'));
        $this->assertSame(['app/User.php'], $res->json('data.pickaxe.commits.0.files'));
    }

    public function test_unknown_branch_is_reported(): void
    {
        $this->track('commits', ['ref' => 'refs/heads/nope'])->assertUnprocessable()->assertJsonPath('code', 'REF_NOT_FOUND');
    }
}

<?php

declare(strict_types=1);

namespace Modules\GitReview\Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\File;
use Modules\GitReview\Models\Repository;
use Modules\GitReview\Tests\Support\GitFixture;
use PHPUnit\Framework\Attributes\Group;

/**
 * Builds a real throwaway Git repository in a temp folder.
 * Run on its own with: php artisan test --group=git
 */
#[Group('git')]
class BranchListTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/gr-branches-'.bin2hex(random_bytes(4));
        config(['git-review.repos_root' => $this->root]);

        $repo = GitFixture::create($this->root.'/Shop');
        $repo->commit('README.md', "shop\n", 'Initial commit', '2026-12-01 10:00:00 +0530');
        $repo->branch('feature/registration');
        $repo->commit('app.php', "<?php\n", 'Base work', '2026-12-05 10:00:00 +0530', 'Ravi');
        $repo->checkout('feature/registration');
        $repo->commit('signup.php', "<?php\n", 'Add signup form', '2026-12-10 18:30:00 +0530', 'Asha');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    public function test_lists_branches_newest_first_with_last_commit(): void
    {
        $repo = Repository::query()->create(['name' => 'Shop', 'path' => 'Shop']);

        $this->actingAs(new GenericUser(['id' => 1]))
            ->getJson("/api/git-review/v1/repositories/{$repo->id}/branches")
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.name', 'feature/registration')
            ->assertJsonPath('data.0.ref', 'refs/heads/feature/registration')
            ->assertJsonPath('data.0.type', 'local')
            ->assertJsonPath('data.0.author', 'Asha')
            ->assertJsonPath('data.0.subject', 'Add signup form')
            ->assertJsonPath('data.0.last_commit_at', '2026-12-10T13:00:00+00:00')
            ->assertJsonPath('data.1.name', 'dev_master')
            ->assertJsonPath('data.1.author', 'Ravi');
    }

    public function test_a_deleted_folder_gives_a_clear_error(): void
    {
        $repo = Repository::query()->create(['name' => 'Gone', 'path' => 'Gone']);

        $this->actingAs(new GenericUser(['id' => 1]))
            ->getJson("/api/git-review/v1/repositories/{$repo->id}/branches")
            ->assertStatus(422)
            ->assertJsonPath('code', 'INVALID_REPO_PATH');
    }
}

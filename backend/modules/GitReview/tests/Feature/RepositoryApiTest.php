<?php

declare(strict_types=1);

namespace Modules\GitReview\Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\File;
use Modules\GitReview\Models\Repository;

/**
 * Uses fake repositories (folders with a ".git" folder); no Git command runs.
 */
class RepositoryApiTest extends TestCase
{
    use RefreshDatabase;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir().'/gr-api-'.bin2hex(random_bytes(4));
        mkdir($this->root.'/Shop/.git', 0777, true);
        mkdir($this->root.'/Blog/.git', 0777, true);
        mkdir($this->root.'/Notes', 0777, true);
        config(['git-review.repos_root' => $this->root]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->root);
        parent::tearDown();
    }

    private function user(): GenericUser
    {
        return new GenericUser(['id' => 7]);
    }

    public function test_requires_login(): void
    {
        $this->getJson('/api/git-review/v1/repositories')->assertUnauthorized();
    }

    public function test_adds_a_repository_and_lists_it(): void
    {
        $this->actingAs($this->user())
            ->postJson('/api/git-review/v1/repositories', ['path' => 'Shop', 'default_base_branch' => 'dev_master'])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Shop')
            ->assertJsonPath('data.path', 'Shop')
            ->assertJsonPath('data.default_base_branch', 'dev_master');

        $this->assertSame(7, Repository::query()->sole()->created_by);

        $this->actingAs($this->user())->getJson('/api/git-review/v1/repositories')
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    public function test_available_lists_repositories_not_yet_added(): void
    {
        Repository::query()->create(['name' => 'Shop', 'path' => 'Shop']);

        $this->actingAs($this->user())->getJson('/api/git-review/v1/repositories/available')
            ->assertOk()
            ->assertExactJson(['data' => ['Blog'], 'meta' => ['root_available' => true]]);
    }

    public function test_rejects_paths_outside_the_root_and_plain_folders(): void
    {
        $this->actingAs($this->user())
            ->postJson('/api/git-review/v1/repositories', ['path' => '../etc'])
            ->assertStatus(422)->assertJsonPath('code', 'INVALID_REPO_PATH');

        $this->actingAs($this->user())
            ->postJson('/api/git-review/v1/repositories', ['path' => 'Notes'])
            ->assertStatus(422)->assertJsonPath('code', 'NOT_A_GIT_REPO');

        $this->assertSame(0, Repository::query()->count());
    }

    public function test_rejects_an_invalid_base_branch_name(): void
    {
        $this->actingAs($this->user())
            ->postJson('/api/git-review/v1/repositories', ['path' => 'Shop', 'default_base_branch' => '--all'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('default_base_branch');
    }

    public function test_the_same_folder_cannot_be_added_twice(): void
    {
        Repository::query()->create(['name' => 'Shop', 'path' => 'Shop']);

        $this->actingAs($this->user())
            ->postJson('/api/git-review/v1/repositories', ['path' => 'Shop'])
            ->assertStatus(409)
            ->assertJsonPath('code', 'REPO_EXISTS');
    }

    public function test_removing_a_repository_keeps_its_folder(): void
    {
        $repo = Repository::query()->create(['name' => 'Shop', 'path' => 'Shop']);

        $this->actingAs($this->user())->deleteJson("/api/git-review/v1/repositories/{$repo->id}")->assertNoContent();

        $this->assertSame(0, Repository::query()->count());
        $this->assertDirectoryExists($this->root.'/Shop/.git');
    }
}

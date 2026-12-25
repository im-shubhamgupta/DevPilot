<?php

declare(strict_types=1);

namespace Modules\GitReview\Tests\Unit;

use Illuminate\Support\Facades\File;
use Modules\GitReview\Exceptions\GitReviewException;
use Modules\GitReview\Services\Git\RepoPath;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Uses fake repositories (folders with a ".git" folder); no Git command runs.
 */
class RepoPathTest extends TestCase
{
    private string $base;

    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->base = sys_get_temp_dir().'/gr-repopath-'.bin2hex(random_bytes(4));
        $this->root = $this->base.'/repos';
        mkdir($this->root.'/Shop/.git', 0777, true);
        mkdir($this->root.'/Blog/.git', 0777, true);
        mkdir($this->root.'/NotARepo', 0777, true);
        mkdir($this->base.'/outside/.git', 0777, true);
        symlink($this->base.'/outside', $this->root.'/Escape');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->base);
        parent::tearDown();
    }

    public function test_resolves_a_repository_inside_the_root(): void
    {
        $this->assertSame(realpath($this->root.'/Shop'), (new RepoPath($this->root))->resolve('Shop'));
    }

    #[DataProvider('badPaths')]
    public function test_rejects_paths_that_leave_the_root_or_are_malformed(string $path): void
    {
        $this->expectException(GitReviewException::class);
        (new RepoPath($this->root))->resolve($path);
    }

    /** @return array<string, array{string}> */
    public static function badPaths(): array
    {
        return [
            'parent dir' => ['../outside'],
            'absolute' => ['/etc'],
            'symlink out of root' => ['Escape'],
            'missing' => ['Nope'],
            'shell chars' => ['Shop;ls'],
            'empty' => [''],
        ];
    }

    public function test_rejects_a_folder_without_git_data(): void
    {
        try {
            (new RepoPath($this->root))->resolve('NotARepo');
            $this->fail('Expected NOT_A_GIT_REPO.');
        } catch (GitReviewException $e) {
            $this->assertSame('NOT_A_GIT_REPO', $e->errorCode);
        }
    }

    public function test_discovers_only_repositories_inside_the_root(): void
    {
        $paths = new RepoPath($this->root);

        $this->assertSame(['Blog', 'Shop'], $paths->discover());
        $this->assertTrue($paths->rootAvailable());
    }

    public function test_missing_root_is_reported_not_thrown_when_listing(): void
    {
        $paths = new RepoPath($this->base.'/missing');

        $this->assertSame([], $paths->discover());
        $this->assertFalse($paths->rootAvailable());
    }
}

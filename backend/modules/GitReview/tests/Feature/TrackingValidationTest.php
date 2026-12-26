<?php

declare(strict_types=1);

namespace Modules\GitReview\Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\Process;
use Modules\GitReview\Models\Repository;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Input checks for the Tracking tab. Invalid input is refused before any Git command runs.
 */
class TrackingValidationTest extends TestCase
{
    use RefreshDatabase;

    private Repository $repo;

    protected function setUp(): void
    {
        parent::setUp();
        Process::fake();
        $this->repo = Repository::query()->create(['name' => 'Shop', 'path' => 'Shop']);
    }

    public function test_login_is_required(): void
    {
        $base = "/api/git-review/v1/repositories/{$this->repo->id}/tracking";
        $this->getJson("{$base}/commits")->assertUnauthorized();
        $this->getJson("{$base}/authors")->assertUnauthorized();
        $this->getJson("{$base}/files")->assertUnauthorized();
        $this->postJson("{$base}/code")->assertUnauthorized();
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function badSearches(): array
    {
        $ok = ['since' => '2026-12-01', 'until' => '2026-12-20'];

        return [
            'no dates' => [[], 'since'],
            'end before start' => [['since' => '2026-12-20', 'until' => '2026-12-01'], 'until'],
            'short branch name' => [['ref' => 'dev_master'] + $ok, 'ref'],
            'option-like branch' => [['ref' => 'refs/heads/--all'] + $ok, 'ref'],
            'path escaping the repo' => [['path' => '../secret'] + $ok, 'path'],
            'absolute path' => [['path' => '/etc/passwd'] + $ok, 'path'],
            'option-like path' => [['path' => '--output=x'] + $ok, 'path'],
            'author with a line break' => [['author' => "a\nb"] + $ok, 'author'],
            'code text with a null byte' => [['text' => "a\0b"] + $ok, 'text'],
            'too long message' => [['message' => str_repeat('x', 201)] + $ok, 'message'],
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     */
    #[DataProvider('badSearches')]
    public function test_bad_search_is_refused(array $query, string $field): void
    {
        $this->actingAs(new GenericUser(['id' => 1]))
            ->getJson("/api/git-review/v1/repositories/{$this->repo->id}/tracking/commits?".http_build_query($query))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        Process::assertNothingRan();
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function badCode(): array
    {
        $ok = ['ref' => 'refs/heads/dev_master', 'path' => 'app/User.php', 'snippet' => 'return 1;', 'since' => '2026-01-01', 'until' => '2026-12-20'];

        return [
            'no branch' => [['ref' => null] + $ok, 'ref'],
            'path escaping the repo' => [['path' => 'a/../../x'] + $ok, 'path'],
            'empty code' => [['snippet' => "  \n "] + $ok, 'snippet'],
            'too many lines' => [['snippet' => str_repeat("x\n", 201)] + $ok, 'snippet'],
            'control characters' => [['snippet' => "a\x07b"] + $ok, 'snippet'],
        ];
    }

    /**
     * @param  array<string, mixed>  $body
     */
    #[DataProvider('badCode')]
    public function test_bad_code_search_is_refused(array $body, string $field): void
    {
        $this->actingAs(new GenericUser(['id' => 1]))
            ->postJson("/api/git-review/v1/repositories/{$this->repo->id}/tracking/code", $body)
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        Process::assertNothingRan();
    }

    public function test_file_list_needs_a_branch(): void
    {
        $this->actingAs(new GenericUser(['id' => 1]))
            ->getJson("/api/git-review/v1/repositories/{$this->repo->id}/tracking/files")
            ->assertUnprocessable()
            ->assertJsonValidationErrors('ref');
    }
}

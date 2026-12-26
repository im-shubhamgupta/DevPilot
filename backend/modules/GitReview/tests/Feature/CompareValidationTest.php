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
 * Input checks for compare and diff. Invalid input is refused before any Git command runs.
 */
class CompareValidationTest extends TestCase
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
        $this->getJson("/api/git-review/v1/repositories/{$this->repo->id}/compare?mode=snapshot")->assertUnauthorized();
        $this->getJson("/api/git-review/v1/repositories/{$this->repo->id}/diff")->assertUnauthorized();
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function badCompares(): array
    {
        $ok = ['mode' => 'snapshot', 'base_ref' => 'refs/heads/dev_master', 'base_date' => '2026-12-10', 'head_ref' => 'refs/heads/feature', 'head_date' => '2026-12-20'];

        return [
            'no mode' => [['base_ref' => 'refs/heads/x'], 'mode'],
            'unknown mode' => [['mode' => 'other'], 'mode'],
            'short branch name' => [['base_ref' => 'dev_master'] + $ok, 'base_ref'],
            'tag ref' => [['head_ref' => 'refs/tags/v1'] + $ok, 'head_ref'],
            'option-like branch' => [['head_ref' => 'refs/heads/--all'] + $ok, 'head_ref'],
            'bad date' => [['base_date' => '10-12-2026'] + $ok, 'base_date'],
            'impossible date' => [['head_date' => '2026-02-30'] + $ok, 'head_date'],
            'bad scope' => [['scope' => 'mine'] + $ok, 'scope'],
            'range end before start' => [['mode' => 'range', 'ref' => 'refs/heads/dev_master', 'from' => '2026-12-20', 'to' => '2026-12-10'], 'to'],
            'feature work in range mode' => [['mode' => 'range', 'ref' => 'refs/heads/feature', 'from' => '2026-12-01', 'to' => '2026-12-10', 'scope' => 'feature'], 'scope'],
            'range without branch' => [['mode' => 'range', 'from' => '2026-12-01', 'to' => '2026-12-10'], 'ref'],
        ];
    }

    /**
     * @param  array<string, mixed>  $query
     */
    #[DataProvider('badCompares')]
    public function test_bad_compare_input_is_refused(array $query, string $field): void
    {
        $this->actingAs(new GenericUser(['id' => 1]))
            ->getJson("/api/git-review/v1/repositories/{$this->repo->id}/compare?".http_build_query($query))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        Process::assertNothingRan();
    }

    /**
     * @return array<string, array{0: array<string, string>, 1: string}>
     */
    public static function badDiffs(): array
    {
        $sha = str_repeat('a', 40);

        return [
            'short hash' => [['from' => 'abc123', 'to' => $sha, 'path' => 'a.php'], 'from'],
            'branch instead of hash' => [['from' => $sha, 'to' => 'HEAD', 'path' => 'a.php'], 'to'],
            'no path' => [['from' => $sha, 'to' => $sha], 'path'],
            'control character in path' => [['from' => $sha, 'to' => $sha, 'path' => "a\nb.php"], 'path'],
        ];
    }

    /**
     * @param  array<string, string>  $query
     */
    #[DataProvider('badDiffs')]
    public function test_bad_diff_input_is_refused(array $query, string $field): void
    {
        $this->actingAs(new GenericUser(['id' => 1]))
            ->getJson("/api/git-review/v1/repositories/{$this->repo->id}/diff?".http_build_query($query))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        Process::assertNothingRan();
    }
}

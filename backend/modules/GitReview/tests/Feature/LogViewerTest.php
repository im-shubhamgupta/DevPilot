<?php

declare(strict_types=1);

namespace Modules\GitReview\Tests\Feature;

use Illuminate\Auth\GenericUser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Support\Facades\File;
use Modules\GitReview\Models\Repository;

/**
 * The Logs tab API reads the Git audit log files. Uses a temp log folder; no Git runs.
 */
class LogViewerTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/gr-logs-'.bin2hex(random_bytes(4));
        mkdir($this->dir.'/logs', 0777, true);
        mkdir($this->dir.'/repos/Shop/.git', 0777, true);
        config([
            'logging.channels.git-review.path' => $this->dir.'/logs/git-review.log',
            'git-review.repos_root' => $this->dir.'/repos',
            'git-review.log.viewer' => true,
            'app.timezone' => 'UTC',
        ]);

        $shop = $this->dir.'/repos/Shop';
        file_put_contents($this->dir.'/logs/git-review-2026-12-25.log', implode("\n", [
            '[2026-12-25 07:40:27] local.INFO: git ok {"user_id":1,"repo":"'.$shop.'","args":["log","-1"],"result":"ok","duration_ms":9,"exit_code":0,"output_bytes":120} ',
            'not a log line',
            '[2026-12-25 07:41:00] local.INFO: something else {"foo":1} ',
            '[2026-12-25 07:42:10] local.WARNING: git failed {"user_id":1,"repo":"/repos/Other","args":["diff","x"],"result":"failed","duration_ms":3,"exit_code":128,"error":"fatal: bad revision"} ',
            '[2026-12-25 07:43:00] local.WARNING: git refused {"user_id":2,"repo":"'.$shop.'","args":["push"],"result":"refused","duration_ms":0} ',
        ])."\n");
        file_put_contents($this->dir.'/logs/git-review-2026-12-24.log', '');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_lists_git_entries_newest_first(): void
    {
        $res = $this->actingAs(new GenericUser(['id' => 1]))
            ->getJson('/api/git-review/v1/logs?date=2026-12-25')
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('meta.dates', ['2026-12-25', '2026-12-24']);

        $this->assertSame(['refused', 'failed', 'ok'], array_column($res->json('data'), 'result'));
        $this->assertSame('2026-12-25T07:42:10+00:00', $res->json('data.1.time'));
        $this->assertSame('warning', $res->json('data.1.level'));
        $this->assertSame('fatal: bad revision', $res->json('data.1.error'));
        $this->assertSame(['log', '-1'], $res->json('data.2.args'));
        $this->assertSame(120, $res->json('data.2.output_bytes'));
    }

    public function test_filters_by_repository(): void
    {
        $repo = Repository::query()->create(['name' => 'Shop', 'path' => 'Shop']);

        $res = $this->actingAs(new GenericUser(['id' => 1]))
            ->getJson("/api/git-review/v1/logs?date=2026-12-25&repository={$repo->id}")
            ->assertOk();

        $this->assertSame(['refused', 'ok'], array_column($res->json('data'), 'result'));
    }

    public function test_day_without_a_file_is_empty(): void
    {
        $this->actingAs(new GenericUser(['id' => 1]))
            ->getJson('/api/git-review/v1/logs?date=2026-01-01')
            ->assertOk()
            ->assertJsonCount(0, 'data');
    }

    public function test_bad_input_and_access_rules(): void
    {
        $this->getJson('/api/git-review/v1/logs')->assertUnauthorized();

        $this->actingAs(new GenericUser(['id' => 1]))
            ->getJson('/api/git-review/v1/logs?date=../../etc/passwd')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('date');

        config(['git-review.log.viewer' => false]);
        $this->actingAs(new GenericUser(['id' => 1]))->getJson('/api/git-review/v1/logs')->assertNotFound();
    }
}

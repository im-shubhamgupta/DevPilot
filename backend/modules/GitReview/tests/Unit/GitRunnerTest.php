<?php

declare(strict_types=1);

namespace Modules\GitReview\Tests\Unit;

use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Modules\GitReview\Exceptions\GitReviewException;
use Modules\GitReview\Services\Git\GitRunner;
use Psr\Log\AbstractLogger;
use Stringable;

/**
 * Git is faked with Process::fake(); no real Git command runs.
 */
class GitRunnerTest extends TestCase
{
    /** @var list<array{level: string, message: string, context: array<string, mixed>}> */
    private array $logged = [];

    private function runner(int $maxBytes = 1000): GitRunner
    {
        $logged = &$this->logged;
        $logger = new class($logged) extends AbstractLogger
        {
            /** @param list<array<string, mixed>> $records */
            public function __construct(private array &$records) {}

            public function log($level, string|Stringable $message, array $context = []): void
            {
                $this->records[] = ['level' => (string) $level, 'message' => (string) $message, 'context' => $context];
            }
        };

        return new GitRunner('git', 5, $maxBytes, $logger);
    }

    public function test_every_command_is_audit_logged_without_its_output(): void
    {
        Process::fake(['*' => Process::result('secret source code')]);

        $this->runner()->run('/repos/Shop', ['log', '-1']);

        $this->assertCount(1, $this->logged);
        $record = $this->logged[0];
        $this->assertSame('info', $record['level']);
        $this->assertSame('/repos/Shop', $record['context']['repo']);
        $this->assertSame(['log', '-1'], $record['context']['args']);
        $this->assertSame('ok', $record['context']['result']);
        $this->assertSame(0, $record['context']['exit_code']);
        $this->assertArrayHasKey('duration_ms', $record['context']);
        $this->assertStringNotContainsString('secret source code', json_encode($record));
    }

    public function test_refused_and_failed_commands_are_logged_as_warnings(): void
    {
        Process::fake(['*' => Process::result(errorOutput: "fatal: bad revision 'x'", exitCode: 128)]);

        foreach ([['push'], ['log', 'x']] as $args) {
            try {
                $this->runner()->run('/repos/Shop', $args);
            } catch (GitReviewException) {
            }
        }

        $this->assertSame(['warning', 'warning'], array_column($this->logged, 'level'));
        $this->assertSame('refused', $this->logged[0]['context']['result']);
        $this->assertSame('failed', $this->logged[1]['context']['result']);
        $this->assertSame(128, $this->logged[1]['context']['exit_code']);
        $this->assertSame("fatal: bad revision 'x'", $this->logged[1]['context']['error']);
    }

    public function test_builds_an_argument_array_with_safety_options(): void
    {
        Process::fake(['*' => Process::result('ok')]);

        $this->assertSame('ok', trim($this->runner()->run('/repos/Shop', ['log', '-1'])));

        Process::assertRan(function (PendingProcess $process): bool {
            return $process->command === ['git', '-c', 'safe.directory=/repos/Shop', '-c', 'core.quotePath=false', '--no-pager', '-C', '/repos/Shop', 'log', '-1']
                && $process->environment['GIT_OPTIONAL_LOCKS'] === '0'
                && $process->environment['GIT_TERMINAL_PROMPT'] === '0'
                && $process->timeout === 5;
        });
    }

    public function test_refuses_commands_that_could_change_the_repository(): void
    {
        Process::fake();

        foreach (['checkout', 'push', 'fetch', 'commit', 'reset', ''] as $sub) {
            try {
                $this->runner()->run('/repos/Shop', [$sub]);
                $this->fail("\"{$sub}\" should be refused.");
            } catch (GitReviewException $e) {
                $this->assertSame('GIT_NOT_ALLOWED', $e->errorCode);
            }
        }

        Process::assertNothingRan();
    }

    public function test_git_failure_returns_the_first_error_line(): void
    {
        Process::fake(['*' => Process::result(errorOutput: "fatal: bad revision 'x'\nmore", exitCode: 128)]);

        try {
            $this->runner()->run('/repos/Shop', ['log', 'x']);
            $this->fail('Expected GIT_FAILED.');
        } catch (GitReviewException $e) {
            $this->assertSame('GIT_FAILED', $e->errorCode);
            $this->assertSame("Git error: fatal: bad revision 'x'", $e->getMessage());
        }
    }

    public function test_output_over_the_limit_is_rejected(): void
    {
        Process::fake(['*' => Process::result(str_repeat('x', 11))]);

        $this->expectExceptionObject(GitReviewException::outputTooLarge(10));
        $this->runner(10)->run('/repos/Shop', ['diff']);
    }
}

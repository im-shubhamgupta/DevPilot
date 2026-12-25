<?php

declare(strict_types=1);

namespace Modules\GitReview\Services\Git;

use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Process;
use Modules\GitReview\Exceptions\GitReviewException;
use Psr\Log\LoggerInterface;
use Psr\Log\NullLogger;

/**
 * The only place that runs Git. Read-only by design:
 * - arguments are passed as an array (never through a shell), so input cannot inject commands;
 * - only allow-listed subcommands run;
 * - GIT_OPTIONAL_LOCKS=0 stops Git from writing index refreshes, so read-only mounts work;
 * - every run has a timeout and an output size limit;
 * - every attempt is written to the audit log (who, repo, arguments, result, time). Output is never logged.
 */
class GitRunner
{
    /** Subcommands that only read the repository. */
    private const ALLOWED = ['rev-parse', 'rev-list', 'for-each-ref', 'log', 'show', 'diff', 'blame', 'cat-file', 'ls-tree'];

    public function __construct(
        private readonly string $binary,
        private readonly int $timeoutSeconds,
        private readonly int $maxOutputBytes,
        private readonly LoggerInterface $logger = new NullLogger,
    ) {}

    /**
     * Run one read-only Git subcommand inside a repository.
     *
     * @param  string  $repoPath  Absolute, already validated repository path (see RepoPath).
     * @param  list<string>  $args  Subcommand first, then its arguments, e.g. ['log', '-1', '--format=%H', 'refs/heads/main'].
     * @return string Standard output.
     *
     * @throws GitReviewException GIT_FAILED (non-zero exit), GIT_TIMEOUT, GIT_OUTPUT_TOO_LARGE,
     *                            or GIT_NOT_ALLOWED when the subcommand is not allow-listed.
     *                            Each outcome, refusals included, is logged before it is thrown.
     */
    public function run(string $repoPath, array $args): string
    {
        $subcommand = $args[0] ?? '';
        if (! in_array($subcommand, self::ALLOWED, true)) {
            $this->audit('warning', 'refused', $repoPath, $args, 0.0);
            throw new GitReviewException("Git subcommand \"{$subcommand}\" is not allowed.", 'GIT_NOT_ALLOWED', 500);
        }

        $command = [
            $this->binary,
            // The repo belongs to another OS user inside Docker; trust only this one path.
            '-c', 'safe.directory='.$repoPath,
            '-c', 'core.quotePath=false',
            '--no-pager',
            '-C', $repoPath,
            ...$args,
        ];

        $started = microtime(true);
        try {
            $result = Process::env([
                'GIT_TERMINAL_PROMPT' => '0',
                'GIT_OPTIONAL_LOCKS' => '0',
                'LC_ALL' => 'C',
            ])->timeout($this->timeoutSeconds)->run($command);
        } catch (ProcessTimedOutException) {
            $this->audit('warning', 'timeout', $repoPath, $args, $started);
            throw GitReviewException::timedOut($this->timeoutSeconds);
        }

        if ($result->failed()) {
            $this->audit('warning', 'failed', $repoPath, $args, $started, [
                'exit_code' => $result->exitCode(),
                'error' => strtok(trim($result->errorOutput()), "\n") ?: '',
            ]);
            throw GitReviewException::gitFailed($result->errorOutput());
        }

        $output = $result->output();
        if (strlen($output) > $this->maxOutputBytes) {
            $this->audit('warning', 'output_too_large', $repoPath, $args, $started, ['output_bytes' => strlen($output)]);
            throw GitReviewException::outputTooLarge($this->maxOutputBytes);
        }

        $this->audit('info', 'ok', $repoPath, $args, $started, ['exit_code' => 0, 'output_bytes' => strlen($output)]);

        return $output;
    }

    /**
     * Write one audit line. A logging failure never breaks the Git call.
     *
     * @param  list<string>  $args
     * @param  float  $started  microtime(true) at start, or 0.0 when nothing ran.
     * @param  array<string, mixed>  $extra
     */
    private function audit(string $level, string $result, string $repoPath, array $args, float $started, array $extra = []): void
    {
        try {
            $this->logger->log($level, 'git '.$result, [
                'user_id' => Auth::id(),
                'repo' => $repoPath,
                'args' => $args,
                'result' => $result,
                'duration_ms' => $started > 0 ? (int) round((microtime(true) - $started) * 1000) : 0,
                ...$extra,
            ]);
        } catch (\Throwable) {
            // Logging must not turn a successful read into an error.
        }
    }
}

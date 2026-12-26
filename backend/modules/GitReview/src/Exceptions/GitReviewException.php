<?php

declare(strict_types=1);

namespace Modules\GitReview\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Expected Git Review failure shown to the user (bad path, unknown branch, Git error, ...).
 * Rendered in the standard API error shape: { message, code }.
 */
class GitReviewException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $status = 422,
    ) {
        parent::__construct($message);
    }

    public static function invalidPath(string $reason): self
    {
        return new self($reason, 'INVALID_REPO_PATH', 422);
    }

    public static function notARepository(string $path): self
    {
        return new self("\"{$path}\" is not a Git repository.", 'NOT_A_GIT_REPO', 422);
    }

    public static function alreadyAdded(string $path): self
    {
        return new self("\"{$path}\" is already added.", 'REPO_EXISTS', 409);
    }

    public static function invalidRef(string $ref): self
    {
        return new self("\"{$ref}\" is not a valid branch name.", 'INVALID_REF', 422);
    }

    public static function refNotFound(string $ref): self
    {
        return new self("Branch \"{$ref}\" was not found in this repository.", 'REF_NOT_FOUND', 422);
    }

    public static function noCommitAtDate(string $ref, string $date): self
    {
        return new self("Branch \"{$ref}\" has no commit on or before {$date}.", 'NO_COMMIT_AT_DATE', 422);
    }

    public static function noCommonHistory(): self
    {
        return new self('The two branches have no common history, so they cannot be compared.', 'NO_COMMON_HISTORY', 422);
    }

    public static function commitNotFound(string $sha): self
    {
        return new self("Commit {$sha} was not found in this repository.", 'COMMIT_NOT_FOUND', 422);
    }

    public static function gitFailed(string $stderr): self
    {
        $first = trim(strtok($stderr, "\n") ?: '');

        return new self($first !== '' ? "Git error: {$first}" : 'Git command failed.', 'GIT_FAILED', 500);
    }

    public static function timedOut(int $seconds): self
    {
        return new self("Git took longer than {$seconds} seconds.", 'GIT_TIMEOUT', 504);
    }

    public static function outputTooLarge(int $maxBytes): self
    {
        return new self("Git output is larger than {$maxBytes} bytes. Narrow the selection.", 'GIT_OUTPUT_TOO_LARGE', 422);
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage(), 'code' => $this->errorCode], $this->status);
    }
}

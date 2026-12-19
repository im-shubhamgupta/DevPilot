<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Expected Logbook failure that is shown to the user (bad path, conflict, ...).
 * Rendered in the standard API error shape: { message, code, errors? }.
 */
class LogbookException extends RuntimeException
{
    /**
     * @param  array<string, mixed>  $details  Extra data for the client (e.g. the current hash on conflict).
     */
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $status = 422,
        public readonly array $details = [],
    ) {
        parent::__construct($message);
    }

    public static function invalidPath(string $reason): self
    {
        return new self($reason, 'INVALID_PATH', 422);
    }

    public static function pathExists(string $path): self
    {
        return new self("\"{$path}\" already exists.", 'PATH_EXISTS', 409);
    }

    public static function notFound(string $what): self
    {
        return new self("{$what} was not found.", 'NOT_FOUND', 404);
    }

    public static function conflict(string $currentHash): self
    {
        return new self(
            'This note was changed somewhere else after you opened it.',
            'NOTE_CONFLICT',
            409,
            ['current_hash' => $currentHash],
        );
    }

    public static function tooLarge(int $maxBytes): self
    {
        return new self("Notes can be at most {$maxBytes} bytes.", 'NOTE_TOO_LARGE', 422);
    }

    public function render(): JsonResponse
    {
        return response()->json(
            ['message' => $this->getMessage(), 'code' => $this->errorCode] + $this->details,
            $this->status,
        );
    }
}

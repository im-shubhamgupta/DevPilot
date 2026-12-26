<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;

/**
 * Expected failure on the Settings page (locked section, too many wrong passwords).
 * Rendered in the standard API error shape: { message, code, ... }.
 */
class SettingsException extends \RuntimeException
{
    /**
     * @param  array<string, mixed>  $details  Extra data for the client.
     * @param  array<string, string>  $headers
     */
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $status,
        public readonly array $details = [],
        public readonly array $headers = [],
    ) {
        parent::__construct($message);
    }

    public static function locked(): self
    {
        return new self('Enter your password to see confidential values.', 'SETTINGS_LOCKED', 403);
    }

    public static function sessionRequired(): self
    {
        return new self('Unlocking works only from the DevPilot web app.', 'SESSION_REQUIRED', 400);
    }

    public static function tooManyAttempts(int $retryAfterSeconds): self
    {
        $minutes = max(1, (int) ceil($retryAfterSeconds / 60));

        return new self(
            "Too many wrong passwords. Try again in {$minutes} minute(s).",
            'TOO_MANY_ATTEMPTS',
            429,
            ['retry_after' => $retryAfterSeconds],
            ['Retry-After' => (string) $retryAfterSeconds],
        );
    }

    public function render(): JsonResponse
    {
        return response()->json(
            ['message' => $this->getMessage(), 'code' => $this->errorCode] + $this->details,
            $this->status,
            $this->headers,
        );
    }
}

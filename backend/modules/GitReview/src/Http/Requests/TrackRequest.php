<?php

declare(strict_types=1);

namespace Modules\GitReview\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Modules\GitReview\Services\Git\RefName;

/**
 * Query for the tracking search (GET .../tracking/commits, /authors, /files).
 *
 * ref (optional; none = all branches), since/until (Y-m-d, required),
 * author, path, text (code added or removed), message (commit message), merges (bool).
 * Free text may not contain control characters; a path may not start with "-" or "/" or contain "..".
 */
class TrackRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ref' => ['sometimes', 'nullable', 'string', 'max:300', self::branchRule()],
            'since' => ['required', 'date_format:Y-m-d'],
            'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:since'],
            'author' => ['sometimes', 'nullable', 'string', 'max:200', self::singleLine()],
            'path' => ['sometimes', 'nullable', 'string', 'max:4096', self::pathRule()],
            'text' => ['sometimes', 'nullable', 'string', 'max:500', self::singleLine()],
            'message' => ['sometimes', 'nullable', 'string', 'max:200', self::singleLine()],
            'merges' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * Input for TrackingService::commits(); empty strings become null; a folder's trailing "/" is dropped.
     *
     * @return array{ref: string|null, since: string, until: string, author: string|null, path: string|null,
     *               text: string|null, message: string|null, merges: bool}
     */
    public function trackInput(): array
    {
        $text = fn (string $key): ?string => ($v = trim((string) $this->input($key))) === '' ? null : $v;

        return [
            'ref' => $text('ref'),
            'since' => (string) $this->input('since'),
            'until' => (string) $this->input('until'),
            'author' => $text('author'),
            'path' => ($p = rtrim((string) $text('path'), '/')) === '' ? null : $p,
            // Code is matched exactly, so only surrounding spaces are removed.
            'text' => $text('text'),
            'message' => $text('message'),
            'merges' => $this->boolean('merges'),
        ];
    }

    /** A full branch ref (refs/heads/… or refs/remotes/…). */
    public static function branchRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($value !== null && (! is_string($value) || ! RefName::isValidBranchRef($value))) {
                $fail('Choose a branch from the list.');
            }
        };
    }

    /** A repository-relative path: no control characters, no leading "-" or "/", no ".." part. */
    public static function pathRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null) {
                return;
            }
            if (! is_string($value) || preg_match('/[\x00-\x1F\x7F]/', $value) || str_starts_with($value, '-')
                || str_starts_with($value, '/') || in_array('..', explode('/', $value), true)) {
                $fail('Enter a file or folder path inside the repository, e.g. app/Models/User.php.');
            }
        };
    }

    /** Text on one line without control characters. */
    public static function singleLine(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($value !== null && (! is_string($value) || preg_match('/[\x00-\x1F\x7F]/', $value))) {
                $fail('Use one line of plain text.');
            }
        };
    }
}

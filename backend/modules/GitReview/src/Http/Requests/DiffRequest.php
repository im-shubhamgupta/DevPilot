<?php

declare(strict_types=1);

namespace Modules\GitReview\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Query for GET /repositories/{id}/diff: one file between two commits (full 40-character hashes).
 */
class DiffRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['required', 'string', 'regex:/^[0-9a-f]{40}$/'],
            'to' => ['required', 'string', 'regex:/^[0-9a-f]{40}$/'],
            // Matched literally by Git (no wildcards); control characters are refused.
            'path' => ['required', 'string', 'max:4096', 'not_regex:/[\x00-\x1f]/'],
        ];
    }
}

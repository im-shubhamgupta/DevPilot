<?php

declare(strict_types=1);

namespace Modules\GitReview\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Modules\GitReview\Services\Git\RefName;

class StoreRepositoryRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Folder relative to the repos root; RepoPath::resolve() does the full safety check.
            'path' => ['required', 'string', 'max:255'],
            'name' => ['nullable', 'string', 'max:120'],
            'default_base_branch' => ['nullable', 'string', 'max:255', function (string $attribute, mixed $value, Closure $fail): void {
                if (! RefName::isValid((string) $value)) {
                    $fail('This is not a valid branch name.');
                }
            }],
        ];
    }
}

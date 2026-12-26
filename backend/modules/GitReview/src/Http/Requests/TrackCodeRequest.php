<?php

declare(strict_types=1);

namespace Modules\GitReview\Http\Requests;

use Closure;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Body for POST .../tracking/code ("who wrote this code"): ref, path (optional; none = whole branch),
 * snippet (up to 200 lines), since, until.
 */
class TrackCodeRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'ref' => ['required', 'string', 'max:300', TrackRequest::branchRule()],
            'path' => ['sometimes', 'nullable', 'string', 'max:4096', TrackRequest::pathRule()],
            'snippet' => ['required', 'string', 'max:20000', function (string $attribute, mixed $value, Closure $fail): void {
                if (! is_string($value) || preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $value)) {
                    $fail('The code may contain only text, tabs and line breaks.');
                } elseif (substr_count($value, "\n") >= 200) {
                    $fail('Paste at most 200 lines.');
                } elseif (trim($value) === '') {
                    $fail('Paste some code.');
                }
            }],
            'since' => ['required', 'date_format:Y-m-d'],
            'until' => ['required', 'date_format:Y-m-d', 'after_or_equal:since'],
        ];
    }

    /**
     * @return array{ref: string, path: string|null, snippet: string, since: string, until: string}
     */
    public function codeInput(): array
    {
        return [
            'ref' => (string) $this->input('ref'),
            'path' => ($path = rtrim(trim((string) $this->input('path')), '/')) === '' ? null : $path,
            'snippet' => (string) $this->input('snippet'),
            'since' => (string) $this->input('since'),
            'until' => (string) $this->input('until'),
        ];
    }
}

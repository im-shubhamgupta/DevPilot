<?php

declare(strict_types=1);

namespace Modules\GitReview\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Query for GET /logs: date=Y-m-d (optional), repository=<id> (optional filter).
 */
class LogRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'date' => ['sometimes', 'date_format:Y-m-d'],
            'repository' => ['sometimes', 'integer', 'exists:gr_repositories,id'],
        ];
    }
}

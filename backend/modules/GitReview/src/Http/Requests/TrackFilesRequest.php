<?php

declare(strict_types=1);

namespace Modules\GitReview\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Query for GET .../tracking/files: ref (required, a full branch ref).
 */
class TrackFilesRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return ['ref' => ['required', 'string', 'max:300', TrackRequest::branchRule()]];
    }
}

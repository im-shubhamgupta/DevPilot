<?php

declare(strict_types=1);

namespace App\Http\Requests\V1\Logbook;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Used for moving notes ("path") and folders ("from" + "path").
 */
class MoveRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'from' => ['sometimes', 'required', 'string', 'max:500'],
            'path' => ['required', 'string', 'max:500'],
        ];
    }
}

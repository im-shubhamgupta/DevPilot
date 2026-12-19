<?php

declare(strict_types=1);

namespace App\Http\Requests\V1\Logbook;

use Illuminate\Foundation\Http\FormRequest;

class FolderRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'path' => ['required', 'string', 'max:500'],
        ];
    }
}

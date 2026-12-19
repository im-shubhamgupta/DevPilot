<?php

declare(strict_types=1);

namespace App\Http\Requests\V1\Logbook;

use Illuminate\Foundation\Http\FormRequest;

class UpdateNoteRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'content' => ['present', 'nullable', 'string'],
            'base_hash' => ['nullable', 'string', 'size:64'],
        ];
    }
}

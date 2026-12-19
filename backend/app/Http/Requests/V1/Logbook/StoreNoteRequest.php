<?php

declare(strict_types=1);

namespace App\Http\Requests\V1\Logbook;

use Illuminate\Foundation\Http\FormRequest;

class StoreNoteRequest extends FormRequest
{
    /**
     * Path safety is checked by VaultPath; the byte limit by EnsureNoteSize.
     *
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'path' => ['required', 'string', 'max:500'],
            'content' => ['nullable', 'string'],
        ];
    }
}

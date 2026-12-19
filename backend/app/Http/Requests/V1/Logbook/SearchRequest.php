<?php

declare(strict_types=1);

namespace App\Http\Requests\V1\Logbook;

use Illuminate\Foundation\Http\FormRequest;

class SearchRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'q' => ['nullable', 'string', 'max:200', 'required_without:tag'],
            'tag' => ['nullable', 'string', 'max:100'],
        ];
    }
}

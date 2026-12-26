<?php

declare(strict_types=1);

namespace App\Http\Requests\V1\Settings;

use Illuminate\Foundation\Http\FormRequest;

class UnlockSettingsRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'password' => ['required', 'string', 'max:255'],
        ];
    }
}

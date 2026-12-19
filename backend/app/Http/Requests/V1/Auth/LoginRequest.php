<?php

declare(strict_types=1);

namespace App\Http\Requests\V1\Auth;

use Illuminate\Foundation\Http\FormRequest;

/**
 * `login` is an email address or a mobile number. A mobile number is normalised to
 * digits with an optional leading "+" (spaces, dashes, dots and brackets are removed).
 */
class LoginRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $login = trim((string) $this->input('login'));

        if ($login !== '' && ! str_contains($login, '@')) {
            $login = (string) preg_replace('/[\s\-().]/', '', $login);
        }

        $this->merge(['login' => $login]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'login' => $this->usesEmail()
                ? ['required', 'string', 'email', 'max:255']
                : ['required', 'string', 'regex:/^\+?[0-9]{7,15}$/'],
            'password' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['login.regex' => 'Enter a valid email address or mobile number.'];
    }

    public function usesEmail(): bool
    {
        return str_contains((string) $this->input('login'), '@');
    }

    /**
     * Credentials for Auth::attempt(): matched on `email` or `mobile`.
     *
     * @return array{email?: string, mobile?: string, password: string}
     */
    public function credentials(): array
    {
        return [
            ($this->usesEmail() ? 'email' : 'mobile') => (string) $this->input('login'),
            'password' => (string) $this->input('password'),
        ];
    }
}

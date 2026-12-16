<?php

namespace App\Http\Requests\Auth;

use Illuminate\Foundation\Http\FormRequest;

class LoginRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'login' => ['required', 'string', 'max:255'],
            'password' => ['required', 'string'],
            'remember' => ['nullable', 'boolean'],
        ];
    }

    public function attributes(): array
    {
        return ['login' => __('app.auth.login_field'), 'password' => __('app.auth.password')];
    }

    /** "email" when what was typed looks like an email address, else "username". */
    public function loginColumn(): string
    {
        return filter_var($this->input('login'), FILTER_VALIDATE_EMAIL) ? 'email' : 'username';
    }

    /** @return array<string, string> */
    public function credentials(): array
    {
        $column = $this->loginColumn();
        $value = trim((string) $this->input('login'));

        // usernames and emails are both saved lowercased, and SQLite's = is case-sensitive
        return [$column => mb_strtolower($value), 'password' => (string) $this->input('password')];
    }
}

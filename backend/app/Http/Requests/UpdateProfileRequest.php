<?php

namespace App\Http\Requests;

use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateProfileRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'username' => mb_strtolower(trim((string) $this->input('username'))),
            'email' => mb_strtolower(trim((string) $this->input('email'))),
        ]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $id = $this->user()->id;

        return [
            'name' => ['required', 'string', 'max:100'],
            'username' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[a-z0-9_.]+$/', Rule::unique('users', 'username')->ignore($id)],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique('users', 'email')->ignore($id)],
            'institution' => ['nullable', 'string', 'max:100'],
            'major' => ['nullable', 'string', 'max:100'],
            'bio' => ['nullable', 'string', 'max:500'],
            'locale' => ['required', Rule::in(SetLocale::LOCALES)],
        ];
    }

    public function messages(): array
    {
        return ['username.regex' => __('app.auth.username_rule')];
    }

    public function attributes(): array
    {
        return [
            'name' => __('app.auth.name'),
            'username' => __('app.auth.username'),
            'email' => __('app.auth.email'),
            'institution' => __('app.profile.institution'),
            'major' => __('app.profile.major'),
            'bio' => __('app.profile.bio'),
            'locale' => __('app.profile.locale'),
        ];
    }
}

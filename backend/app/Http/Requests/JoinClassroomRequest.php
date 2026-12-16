<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/** A student types the class code the lecturer gave out. */
class JoinClassroomRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['code' => Str::upper(trim((string) $this->input('code')))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'alpha_num', 'max:12', 'exists:classrooms,code'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['code.exists' => __('app.classes.bad_code')];
    }
}

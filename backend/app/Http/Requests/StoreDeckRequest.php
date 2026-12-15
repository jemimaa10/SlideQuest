<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class StoreDeckRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'deck' => ['required', 'file', 'extensions:pptx', 'max:'.config('slidequest.max_upload_kb')],
            'title' => ['nullable', 'string', 'max:150'],
        ];
    }

    public function messages(): array
    {
        return ['deck.extensions' => __('app.decks.only_pptx')];
    }

    public function attributes(): array
    {
        return ['deck' => __('app.decks.file'), 'title' => __('app.decks.title')];
    }
}

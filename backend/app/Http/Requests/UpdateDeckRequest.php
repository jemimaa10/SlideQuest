<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The review form: the title and every item row. Items are checked again by PackValidator. */
class UpdateDeckRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $slide = ['nullable', 'integer', 'min:1'];

        return [
            'title' => ['required', 'string', 'max:150'],
            'action' => ['nullable', 'in:save,play'],
            'definitions' => ['array'],
            'definitions.*.term' => ['nullable', 'string', 'max:200'],
            'definitions.*.definition' => ['nullable', 'string', 'max:1000'],
            'definitions.*.slide' => $slide,
            'sequences' => ['array'],
            'sequences.*.title' => ['nullable', 'string', 'max:200'],
            'sequences.*.steps' => ['nullable', 'string', 'max:3000'],
            'sequences.*.slide' => $slide,
            'categories' => ['array'],
            'categories.*.groups' => ['nullable', 'string', 'max:3000'],
            'categories.*.slide' => $slide,
            'questions' => ['array'],
            'questions.*.question' => ['nullable', 'string', 'max:500'],
            'questions.*.answer' => ['nullable', 'string', 'max:200'],
            'questions.*.distractors' => ['nullable', 'string', 'max:1000'],
            'questions.*.slide' => $slide,
        ];
    }

    public function attributes(): array
    {
        return [
            'title' => __('app.decks.title'),
            '*.*.slide' => __('app.review.slide'),
        ];
    }
}

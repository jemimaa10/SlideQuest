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
            'deck' => ['required', 'file', 'extensions:pptx,pdf', 'max:'.config('slidequest.max_upload_kb')],
            'title' => ['nullable', 'string', 'max:150'],
        ];
    }

    /** No more than the daily number of uploads: each one uses the AI quota. */
    public function after(): array
    {
        return [function ($validator) {
            $limit = (int) config('slidequest.daily_upload_limit');
            $today = $this->user()->decks()->where('created_at', '>=', now()->startOfDay())->count();
            if ($limit > 0 && $today >= $limit) {
                $validator->errors()->add('deck', __('app.decks.daily_limit', ['limit' => $limit]));
            }
        }];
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

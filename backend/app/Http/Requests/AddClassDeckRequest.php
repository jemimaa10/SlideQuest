<?php

namespace App\Http\Requests;

use App\Models\Deck;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** The lecturer gives one of their own playable decks to the class. */
class AddClassDeckRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'deck_id' => ['required', 'integer', Rule::exists('decks', 'id')->where('user_id', $this->user()->id)],
        ];
    }

    public function after(): array
    {
        return [function ($validator) {
            if ($validator->errors()->isEmpty() && ! Deck::find($this->input('deck_id'))?->isPlayable()) {
                $validator->errors()->add('deck_id', __('app.play.not_playable'));
            }
        }];
    }
}

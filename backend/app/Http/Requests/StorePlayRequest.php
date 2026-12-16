<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Starting a game: which map to play the deck in. */
class StorePlayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['map' => ['required', 'string', Rule::in(array_keys(config('slidequest.maps')))]];
    }

    public function attributes(): array
    {
        return ['map' => __('app.maps.map')];
    }
}

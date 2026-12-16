<?php

namespace App\Http\Requests;

use App\Models\Play;
use Illuminate\Foundation\Http\FormRequest;

/**
 * The game's state after a computer: which computers are done, their results,
 * the questions already asked and where the player stands.
 */
class SaveProgressRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'done' => ['present', 'array', 'max:50'],
            'done.*' => ['string', 'regex:/^\d{1,4},\d{1,4}$/'],
            'results' => ['present', 'array', 'max:50'],
            'results.*.room' => ['required', 'string', 'max:60'],
            'results.*.mode' => ['required', 'string', 'in:'.implode(',', Play::MODES)],
            'results.*.correct' => ['required', 'integer', 'min:0', 'max:1000'],
            'results.*.total' => ['required', 'integer', 'min:0', 'max:1000'],
            'results.*.missed' => ['sometimes', 'array', 'max:100'],
            'results.*.missed.*.text' => ['nullable', 'string', 'max:300'],
            'results.*.missed.*.slide' => ['nullable', 'integer', 'min:0'],
            'used' => ['present', 'array', 'max:1000'],
            'used.*' => ['string', 'max:300'],
            'modes' => ['present', 'array', 'max:10'],
            'modes.*' => ['string', 'in:'.implode(',', Play::MODES)],
            'cell' => ['present', 'array', 'size:2'],
            'cell.*' => ['integer', 'min:0', 'max:9999'],
        ];
    }
}

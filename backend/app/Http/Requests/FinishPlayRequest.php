<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The result the game sends at the end: totals plus one row per computer played. */
class FinishPlayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'correct' => ['required', 'integer', 'min:0', 'max:10000'],
            'total' => ['required', 'integer', 'min:0', 'max:10000', 'gte:correct'],
            'results' => ['present', 'array', 'max:50'],
            'results.*.room' => ['required', 'string', 'max:60'],
            'results.*.mode' => ['required', 'string', 'in:mcq,term_match,order_up,sort,boss'],
            'results.*.correct' => ['required', 'integer', 'min:0'],
            'results.*.total' => ['required', 'integer', 'min:0'],
        ];
    }
}

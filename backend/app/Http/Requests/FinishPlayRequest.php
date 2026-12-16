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
            'results.*.mode' => ['required', 'string', 'in:'.implode(',', \App\Models\Play::MODES)],
            // one computer never has anywhere near 1000 questions; a row can't score more than it asked
            'results.*.correct' => ['required', 'integer', 'min:0', 'max:1000', 'lte:results.*.total'],
            'results.*.total' => ['required', 'integer', 'min:0', 'max:1000'],
            'results.*.missed' => ['sometimes', 'array', 'max:100'],
            'results.*.missed.*.text' => ['nullable', 'string', 'max:300'],
            'results.*.missed.*.slide' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * The score comes from the browser, so check it makes sense: the computers add
     * up to the totals, the totals fit the deck, and the game took some time.
     */
    public function after(): array
    {
        return [function ($validator) {
            $play = $this->route('play');
            if ($validator->errors()->isNotEmpty() || $play === null) {
                return;
            }
            $results = (array) $this->input('results', []);
            if ($results !== [] && (array_sum(array_column($results, 'correct')) !== (int) $this->input('correct')
                || array_sum(array_column($results, 'total')) !== (int) $this->input('total'))) {
                $validator->errors()->add('results', 'The results per computer do not add up to the totals.');
            }
            $most = count($play->deck->items()) * 4 + 20;
            if ((int) $this->input('total') > $most) {
                $validator->errors()->add('total', 'More questions than this deck can give.');
            }
            if ($play->created_at->diffInSeconds(now()) < (int) config('slidequest.min_play_seconds')) {
                $validator->errors()->add('total', 'This game was finished too quickly.');
            }
        }];
    }
}

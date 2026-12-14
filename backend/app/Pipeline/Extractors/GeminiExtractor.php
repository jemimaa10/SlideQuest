<?php

namespace App\Pipeline\Extractors;

use App\Pipeline\PipelineException;
use App\Pipeline\SlideCleaner;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Asks Gemini for game items, one request per chunk of slides. The response
 * is forced into a JSON schema, so it always parses; the content is still
 * checked by PackValidator.
 */
class GeminiExtractor implements Extractor
{
    public function __construct(
        private string $apiKey,
        private string $model,
        private string $baseUrl,
        private int $timeout = 90,
    ) {
    }

    public function name(): string
    {
        return 'gemini:'.$this->model;
    }

    public function extract(array $slides): array
    {
        $body = [
            'contents' => [['role' => 'user', 'parts' => [['text' => $this->prompt($slides)]]]],
            'generationConfig' => [
                'temperature' => 0.3,
                'responseMimeType' => 'application/json',
                'responseSchema' => self::schema(),
            ],
        ];

        try {
            $response = Http::withHeaders(['x-goog-api-key' => $this->apiKey])
                ->timeout($this->timeout)
                ->retry(3, 2000, fn ($e) => $this->shouldRetry($e), throw: false)
                ->post(rtrim($this->baseUrl, '/')."/models/{$this->model}:generateContent", $body);
        } catch (ConnectionException) {
            throw new PipelineException('Could not reach the Gemini API. Check the internet connection and try again.');
        }

        if ($response->failed()) {
            throw new PipelineException($this->errorMessage($response));
        }

        $text = $response->json('candidates.0.content.parts.0.text');
        if (! is_string($text)) {
            $reason = $response->json('promptFeedback.blockReason') ?? $response->json('candidates.0.finishReason') ?? 'no answer';
            throw new PipelineException("Gemini returned no items ({$reason}).");
        }

        $data = json_decode($text, true);
        if (! is_array($data)) {
            throw new PipelineException('Gemini returned something that is not JSON.');
        }

        return self::toItems($data);
    }

    /** Gemini's answer shape -> game pack items. */
    public static function toItems(array $data): array
    {
        $items = [];
        foreach ($data['definitions'] ?? [] as $d) {
            $items[] = ['type' => 'definition', 'term' => $d['term'] ?? '', 'definition' => $d['definition'] ?? '', 'slide' => $d['slide'] ?? null];
        }
        foreach ($data['sequences'] ?? [] as $s) {
            $items[] = ['type' => 'sequence', 'title' => $s['title'] ?? '', 'steps' => $s['steps'] ?? [], 'slide' => $s['slide'] ?? null];
        }
        foreach ($data['categories'] ?? [] as $c) {
            // the schema can't express a map, so groups come as [{name, items}]
            $groups = [];
            foreach ($c['groups'] ?? [] as $g) {
                if (isset($g['name'])) {
                    $groups[$g['name']] = $g['items'] ?? [];
                }
            }
            $items[] = ['type' => 'category', 'groups' => $groups, 'slide' => $c['slide'] ?? null];
        }
        foreach ($data['questions'] ?? [] as $q) {
            $items[] = ['type' => 'mcq', 'question' => $q['question'] ?? '', 'answer' => $q['answer'] ?? '', 'distractors' => $q['distractors'] ?? [], 'slide' => $q['slide'] ?? null];
        }

        return $items;
    }

    public static function schema(): array
    {
        $string = ['type' => 'STRING'];
        $slide = ['type' => 'INTEGER', 'description' => 'number from the [Slide N] marker the content comes from'];
        $list = fn (array $properties, array $required) => [
            'type' => 'ARRAY',
            'items' => ['type' => 'OBJECT', 'properties' => $properties, 'required' => $required],
        ];

        return [
            'type' => 'OBJECT',
            'properties' => [
                'definitions' => $list(['term' => $string, 'definition' => $string, 'slide' => $slide], ['term', 'definition', 'slide']),
                'sequences' => $list([
                    'title' => $string,
                    'steps' => ['type' => 'ARRAY', 'items' => $string],
                    'slide' => $slide,
                ], ['title', 'steps', 'slide']),
                'categories' => $list([
                    'groups' => [
                        'type' => 'ARRAY',
                        'items' => [
                            'type' => 'OBJECT',
                            'properties' => ['name' => $string, 'items' => ['type' => 'ARRAY', 'items' => $string]],
                            'required' => ['name', 'items'],
                        ],
                    ],
                    'slide' => $slide,
                ], ['groups', 'slide']),
                'questions' => $list([
                    'question' => $string,
                    'answer' => $string,
                    'distractors' => ['type' => 'ARRAY', 'items' => $string],
                    'slide' => $slide,
                ], ['question', 'answer', 'distractors', 'slide']),
            ],
            'required' => ['definitions', 'sequences', 'categories', 'questions'],
        ];
    }

    private function prompt(array $slides): string
    {
        $text = SlideCleaner::render($slides);

        return <<<PROMPT
You turn university lecture slides into study game content.
Use ONLY what the slides below say. Do not add facts from outside the slides.
Write in the same language as the slides (many decks mix Indonesian and English; keep each term as written).
Every item needs the number of the [Slide N] it comes from.

Return:
- definitions: key terms and a short definition (one sentence, under 25 words) taken from the slides.
- sequences: processes or ordered steps the slides list (algorithm steps, phases, layers), 3 to 8 steps each, in the correct order.
- categories: content that sorts items into 2 or 3 groups (types of X, X vs Y). Each item belongs to exactly one group.
- questions: multiple-choice questions about facts on the slides. The answer must be stated on the slides.
  Give 3 wrong options that are plausible: other terms or values from the same slides, never jokes.
Skip anything the slides do not support. Empty lists are fine. Keep it to at most 8 definitions,
3 sequences, 2 categories and 8 questions for this part of the deck.

Slides:
{$text}
PROMPT;
    }

    private function shouldRetry(mixed $exception): bool
    {
        if ($exception instanceof ConnectionException) {
            return true;
        }
        if ($exception instanceof RequestException) {
            $status = $exception->response->status();

            return $status === 429 || $status >= 500;
        }

        return false;
    }

    private function errorMessage(Response $response): string
    {
        $status = $response->status();
        $detail = $response->json('error.message') ?? '';
        $hint = match (true) {
            $status === 400 && str_contains(strtolower($detail), 'api key') => ' Check GEMINI_API_KEY in backend/.env.',
            $status === 403 => ' Check GEMINI_API_KEY in backend/.env.',
            $status === 404 => ' Check GEMINI_MODEL in backend/.env.',
            $status === 429 => ' The free quota may be used up; wait a bit and retry.',
            default => '',
        };

        return trim("Gemini request failed (HTTP {$status}). {$detail}{$hint}");
    }
}

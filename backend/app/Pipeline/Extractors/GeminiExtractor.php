<?php

namespace App\Pipeline\Extractors;

use App\Pipeline\PipelineException;
use App\Pipeline\SlideCleaner;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Throwable;

/**
 * Asks Gemini for game items, one request per chunk of slides. The response
 * is forced into a JSON schema, so it always parses; the content is still
 * checked by PackValidator.
 *
 * Built to be quick and to ride out a busy Gemini:
 *   - every chunk is sent at once (up to $concurrency at a time), not one by one
 *   - thinking is switched off (thinkingBudget 0) for models that allow it
 *   - a chunk that gets "busy" (503), "too many requests" (429) or no connection is
 *     sent again after a growing pause; after two tries it goes to the fallback model
 *   - a chunk that still fails does not sink the others: extractMany returns its error
 */
class GeminiExtractor implements Extractor
{
    /** Pause before each new round of retries, in milliseconds. */
    public const BACKOFF_MS = [3000, 8000, 15000];

    /** Rounds sent to the main model before the fallback model takes over. */
    private const MAIN_MODEL_ROUNDS = 2;

    /** Models that refused the thinking setting: it is left out for them from then on. */
    private array $noThinking = [];

    private bool $usedFallback = false;

    public function __construct(
        private string $apiKey,
        private string $model,
        private string $baseUrl,
        private int $timeout = 90,
        private ?string $fallbackModel = null,
        private ?int $thinkingBudget = 0,
        private int $concurrency = 4,
    ) {
    }

    public function name(): string
    {
        return 'gemini:'.$this->model.($this->usedFallback ? '+'.$this->fallbackModel : '');
    }

    public function extract(array $slides): array
    {
        $result = $this->extractMany([$slides])[0];
        if ($result instanceof PipelineException) {
            throw $result;
        }

        return $result;
    }

    /**
     * Every chunk at once. One entry per chunk, in order: its items, or the
     * PipelineException that says why that chunk failed.
     *
     * @param  array<int, array>  $chunks
     * @return array<int, array|PipelineException>
     */
    public function extractMany(array $chunks): array
    {
        $chunks = array_values($chunks);
        $results = [];
        $pending = array_keys($chunks);
        $rounds = count(self::BACKOFF_MS) + 1;

        for ($round = 0; $round < $rounds && $pending !== []; $round++) {
            if ($round > 0) {
                Sleep::for(self::BACKOFF_MS[$round - 1])->milliseconds();
            }
            $model = $round < self::MAIN_MODEL_ROUNDS || ! $this->fallbackModel ? $this->model : $this->fallbackModel;
            if ($model !== $this->model) {
                $this->usedFallback = true;
            }
            $again = [];
            foreach (array_chunk($pending, max(1, $this->concurrency)) as $batch) {
                foreach ($this->send($model, $batch, $chunks) as $index => $outcome) {
                    [$result, $retry] = $outcome;
                    $results[$index] = $result;
                    if ($retry) {
                        $again[] = $index;
                    }
                }
            }
            $pending = $again;
        }
        ksort($results);

        return $results;
    }

    /**
     * Send these chunks to one model side by side.
     *
     * @return array<int, array{0: array|PipelineException, 1: bool}> chunk index -> [result, worth retrying]
     */
    private function send(string $model, array $batch, array $chunks): array
    {
        $url = rtrim($this->baseUrl, '/')."/models/{$model}:generateContent";
        $responses = Http::pool(fn (Pool $pool) => array_map(
            fn (int $index) => $pool->as((string) $index)
                ->withHeaders(['x-goog-api-key' => $this->apiKey])
                ->timeout($this->timeout)
                ->post($url, $this->body($chunks[$index], $model)),
            $batch,
        ));

        $outcomes = [];
        foreach ($batch as $index) {
            $response = $responses[(string) $index] ?? null;
            if (! $response instanceof Response) {
                $outcomes[$index] = [PipelineException::busy($this->connectionMessage($response)), true];
                continue;
            }
            if ($response->status() === 400 && $this->thinkingRefused($response, $model)) {
                // this model does not take the thinking setting: ask again without it
                $this->noThinking[$model] = true;
                $retry = Http::withHeaders(['x-goog-api-key' => $this->apiKey])->timeout($this->timeout);
                try {
                    $response = $retry->post($url, $this->body($chunks[$index], $model));
                } catch (ConnectionException $e) {
                    $outcomes[$index] = [PipelineException::busy($this->connectionMessage($e)), true];
                    continue;
                }
            }
            if ($response->status() === 429 || $response->status() >= 500) {
                $outcomes[$index] = [PipelineException::busy($this->errorMessage($response)), true];
                continue;
            }
            if ($response->failed()) {
                $outcomes[$index] = [new PipelineException($this->errorMessage($response)), false];
                continue;
            }
            try {
                $outcomes[$index] = [$this->parse($response), false];
            } catch (PipelineException $e) {
                $outcomes[$index] = [$e, false];
            }
        }

        return $outcomes;
    }

    private function body(array $slides, string $model): array
    {
        $config = [
            'temperature' => 0.3,
            'responseMimeType' => 'application/json',
            'responseSchema' => self::schema(),
        ];
        if ($this->thinkingBudget !== null && empty($this->noThinking[$model])) {
            $config['thinkingConfig'] = ['thinkingBudget' => $this->thinkingBudget];
        }

        return [
            'contents' => [['role' => 'user', 'parts' => [['text' => $this->prompt($slides)]]]],
            'generationConfig' => $config,
        ];
    }

    private function thinkingRefused(Response $response, string $model): bool
    {
        return empty($this->noThinking[$model]) && $this->thinkingBudget !== null
            && preg_match('/think|invalid argument/i', (string) $response->json('error.message'));
    }

    /** @return array<int, array<string, mixed>> */
    private function parse(Response $response): array
    {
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

    private function connectionMessage(mixed $error): string
    {
        $timedOut = $error instanceof Throwable && str_contains(strtolower($error->getMessage()), 'timed out');

        return $timedOut
            ? 'Gemini took too long to answer (it may be busy). Try again in a moment.'
            : 'Could not reach the Gemini API. Check the internet connection and try again.';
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
Skip anything the slides do not support, but look hard before leaving a list empty: the game has a
computer for each kind. Most lectures list steps, phases, stages, an algorithm or a lifecycle somewhere
(that is a sequence), and types, kinds, examples of X vs Y or advantages vs disadvantages (that is a
category). Give at least one sequence and one category whenever the slides allow it.
Keep it to at most 10 definitions, 3 sequences, 2 categories and 10 questions for this part of the deck.

Slides:
{$text}
PROMPT;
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
            $status === 503 => ' Gemini is busy right now; try again in a moment.',
            default => '',
        };

        return trim("Gemini request failed (HTTP {$status}). {$detail}{$hint}");
    }
}

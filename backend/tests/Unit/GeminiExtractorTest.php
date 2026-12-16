<?php

namespace Tests\Unit;

use App\Pipeline\Extractors\GeminiExtractor;
use App\Pipeline\PipelineException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\TestCase;

class GeminiExtractorTest extends TestCase
{
    private array $slides = [['number' => 3, 'title' => 'Stack', 'lines' => ['Stack: LIFO'], 'notes' => '']];

    protected function setUp(): void
    {
        parent::setUp();
        Sleep::fake();
    }

    private function extractor(?string $fallback = null): GeminiExtractor
    {
        return new GeminiExtractor('test-key', 'gemini-test', 'https://gemini.example/v1beta', 5, $fallback);
    }

    /** A Gemini answer with one definition. */
    private static function answer(string $term): array
    {
        $data = ['definitions' => [['term' => $term, 'definition' => 'd', 'slide' => 1]], 'sequences' => [], 'categories' => [], 'questions' => []];

        return ['candidates' => [['content' => ['parts' => [['text' => json_encode($data)]]]]]];
    }

    private static function chunk(string $title): array
    {
        return [['number' => 1, 'title' => $title, 'lines' => ['x'], 'notes' => '']];
    }

    /** The slide title a request was about. */
    private static function about(Request $request): string
    {
        preg_match('/\[Slide 1\] (\w+)/', $request['contents'][0]['parts'][0]['text'], $m);

        return $m[1] ?? '';
    }

    public function test_sends_the_slides_with_a_schema_and_maps_the_answer(): void
    {
        $answer = [
            'definitions' => [['term' => 'Stack', 'definition' => 'LIFO collection', 'slide' => 3]],
            'sequences' => [],
            'categories' => [['groups' => [['name' => 'Stack', 'items' => ['push']], ['name' => 'Queue', 'items' => ['enqueue']]], 'slide' => 3]],
            'questions' => [['question' => 'LIFO?', 'answer' => 'Stack', 'distractors' => ['Queue', 'Tree', 'Graph'], 'slide' => 3]],
        ];
        Http::fake(['gemini.example/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode($answer)]]]]],
        ])]);

        $items = $this->extractor()->extract($this->slides);

        Http::assertSent(function (Request $request) {
            return $request->url() === 'https://gemini.example/v1beta/models/gemini-test:generateContent'
                && $request->hasHeader('x-goog-api-key', 'test-key')
                && $request['generationConfig']['responseMimeType'] === 'application/json'
                && isset($request['generationConfig']['responseSchema']['properties']['questions'])
                && str_contains($request['contents'][0]['parts'][0]['text'], '[Slide 3] Stack');
        });
        $this->assertSame(['definition', 'category', 'mcq'], array_column($items, 'type'));
        $this->assertSame(['Stack' => ['push'], 'Queue' => ['enqueue']], $items[1]['groups']);
    }

    public function test_explains_a_bad_key(): void
    {
        Http::fake(['gemini.example/*' => Http::response(['error' => ['message' => 'API key not valid.']], 400)]);

        try {
            $this->extractor()->extract($this->slides);
            $this->fail('Expected an exception');
        } catch (PipelineException $e) {
            $this->assertStringContainsString('HTTP 400', $e->getMessage());
            $this->assertStringContainsString('GEMINI_API_KEY', $e->getMessage());
        }
    }

    public function test_reports_a_blocked_answer(): void
    {
        Http::fake(['gemini.example/*' => Http::response(['promptFeedback' => ['blockReason' => 'SAFETY']])]);

        $this->expectException(PipelineException::class);
        $this->expectExceptionMessage('SAFETY');
        $this->extractor()->extract($this->slides);
    }

    public function test_sends_every_chunk_without_thinking_and_keeps_their_order(): void
    {
        Http::fake(fn (Request $request) => Http::response(self::answer(self::about($request))));

        $results = $this->extractor()->extractMany([self::chunk('Alpha'), self::chunk('Beta'), self::chunk('Gamma')]);

        Http::assertSentCount(3);
        Http::assertSent(fn (Request $request) => $request['generationConfig']['thinkingConfig'] === ['thinkingBudget' => 0]);
        $this->assertSame(['Alpha', 'Beta', 'Gamma'], array_map(fn ($items) => $items[0]['term'], $results));
    }

    public function test_a_busy_gemini_is_asked_again_after_a_pause(): void
    {
        Http::fakeSequence('gemini.example/*')
            ->push(['error' => ['message' => 'high demand']], 503)
            ->push(self::answer('Stack'));

        $items = $this->extractor()->extract($this->slides);

        $this->assertSame('Stack', $items[0]['term']);
        Http::assertSentCount(2);
        Sleep::assertSleptTimes(1);
    }

    public function test_the_fallback_model_takes_over_when_the_main_one_stays_busy(): void
    {
        Http::fake([
            'gemini.example/v1beta/models/gemini-test:*' => Http::response(['error' => ['message' => 'high demand']], 503),
            'gemini.example/v1beta/models/gemini-backup:*' => Http::response(self::answer('Queue')),
        ]);
        $extractor = $this->extractor('gemini-backup');

        $items = $extractor->extract($this->slides);

        $this->assertSame('Queue', $items[0]['term']);
        $this->assertSame('gemini:gemini-test+gemini-backup', $extractor->name());
    }

    public function test_a_chunk_that_keeps_failing_does_not_sink_the_others(): void
    {
        Http::fake(fn (Request $request) => self::about($request) === 'Beta'
            ? Http::response(['error' => ['message' => 'high demand']], 503)
            : Http::response(self::answer(self::about($request))));

        $results = $this->extractor()->extractMany([self::chunk('Alpha'), self::chunk('Beta'), self::chunk('Gamma')]);

        $this->assertSame('Alpha', $results[0][0]['term']);
        $this->assertInstanceOf(PipelineException::class, $results[1]);
        $this->assertStringContainsString('busy', $results[1]->getMessage());
        $this->assertSame('Gamma', $results[2][0]['term']);
        Sleep::assertSleptTimes(count(GeminiExtractor::BACKOFF_MS));
    }

    public function test_a_model_that_refuses_the_thinking_setting_is_asked_without_it(): void
    {
        Http::fake(fn (Request $request) => isset($request['generationConfig']['thinkingConfig'])
            ? Http::response(['error' => ['message' => 'Request contains an invalid argument.']], 400)
            : Http::response(self::answer('Stack')));

        $items = $this->extractor()->extract($this->slides);

        $this->assertSame('Stack', $items[0]['term']);
        Http::assertSentCount(2);
    }
}

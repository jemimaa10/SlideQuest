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

        try {
            $this->extractor('gemini-backup')->extract($this->slides);
            $this->fail('Expected an exception');
        } catch (PipelineException $e) {
            $this->assertStringContainsString('SAFETY', $e->getMessage());
        }
        // a blocked prompt is not worth asking again
        Http::assertSentCount(1);
    }

    public function test_the_schema_bounds_lists_and_the_prompt_hides_the_term(): void
    {
        Http::fake(['gemini.example/*' => Http::response(self::answer('Stack'))]);

        $this->extractor()->extract($this->slides);

        Http::assertSent(function (Request $request) {
            $schema = $request['generationConfig']['responseSchema']['properties'];
            $steps = $schema['sequences']['items']['properties']['steps'];
            $groups = $schema['categories']['items']['properties']['groups'];
            $wrong = $schema['questions']['items']['properties']['distractors'];

            return [$steps['minItems'], $steps['maxItems']] === [3, 8]
                && [$groups['minItems'], $groups['maxItems']] === [2, 3]
                && [$wrong['minItems'], $wrong['maxItems']] === [3, 3]
                && $request['generationConfig']['maxOutputTokens'] === 8192
                && str_contains($request['contents'][0]['parts'][0]['text'], 'must not contain the term');
        });
    }

    public function test_an_answer_that_is_not_json_goes_once_to_the_fallback_model(): void
    {
        Http::fake([
            'gemini.example/v1beta/models/gemini-test:*' => Http::response(['candidates' => [['content' => ['parts' => [['text' => '{"definitions": [']]]]]]),
            'gemini.example/v1beta/models/gemini-backup:*' => Http::response(self::answer('Queue')),
        ]);
        $extractor = $this->extractor('gemini-backup');

        $items = $extractor->extract($this->slides);

        $this->assertSame('Queue', $items[0]['term']);
        $this->assertSame('gemini:gemini-test+gemini-backup', $extractor->name());
        Http::assertSentCount(2);
    }

    public function test_a_cut_off_answer_is_asked_again_only_once(): void
    {
        Http::fake(['gemini.example/*' => Http::response(['candidates' => [['finishReason' => 'MAX_TOKENS']]])]);

        try {
            $this->extractor()->extract($this->slides);
            $this->fail('Expected an exception');
        } catch (PipelineException $e) {
            $this->assertStringContainsString('MAX_TOKENS', $e->getMessage());
        }
        Http::assertSentCount(2);
    }

    public function test_a_429_waits_as_long_as_gemini_asks_up_to_a_cap(): void
    {
        $tooMany = fn (string $delay) => Http::response(['error' => [
            'message' => 'Resource has been exhausted.',
            'details' => [['@type' => 'type.googleapis.com/google.rpc.RetryInfo', 'retryDelay' => $delay]],
        ]], 429);
        Http::fakeSequence('gemini.example/*')
            ->pushResponse($tooMany('20s'))
            ->pushResponse($tooMany('120s'))
            ->push(self::answer('Stack'));

        $items = $this->extractor()->extract($this->slides);

        $this->assertSame('Stack', $items[0]['term']);
        Sleep::assertSequence([
            Sleep::for(20000)->milliseconds(),
            Sleep::for(GeminiExtractor::MAX_RETRY_DELAY_MS)->milliseconds(),
        ]);
    }

    private static function dailyQuotaGone(): \GuzzleHttp\Promise\PromiseInterface
    {
        return Http::response(['error' => [
            'message' => 'You exceeded your current quota.',
            'details' => [
                ['@type' => 'type.googleapis.com/google.rpc.QuotaFailure', 'violations' => [['quotaId' => 'GenerateRequestsPerDayPerProjectPerModel-FreeTier']]],
                ['@type' => 'type.googleapis.com/google.rpc.RetryInfo', 'retryDelay' => '40s'],
            ],
        ]], 429);
    }

    public function test_a_used_up_daily_quota_is_not_waited_out(): void
    {
        Http::fake(['gemini.example/*' => self::dailyQuotaGone()]);

        try {
            $this->extractor()->extract($this->slides);
            $this->fail('Expected an exception');
        } catch (PipelineException $e) {
            $this->assertStringContainsString('daily free quota', $e->getMessage());
        }
        Http::assertSentCount(1);
        Sleep::assertNeverSlept();
    }

    public function test_a_used_up_daily_quota_moves_on_to_the_fallback_model(): void
    {
        Http::fake([
            'gemini.example/v1beta/models/gemini-test:*' => self::dailyQuotaGone(),
            'gemini.example/v1beta/models/gemini-backup:*' => Http::response(self::answer('Stack')),
        ]);

        $items = $this->extractor('gemini-backup')->extract($this->slides);

        $this->assertSame('Stack', $items[0]['term']);
        Http::assertSentCount(2);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), 'gemini-backup'));
    }

    public function test_when_both_models_are_out_of_daily_quota_it_stops(): void
    {
        Http::fake(['gemini.example/*' => self::dailyQuotaGone()]);

        try {
            $this->extractor('gemini-backup')->extract($this->slides);
            $this->fail('Expected an exception');
        } catch (PipelineException $e) {
            $this->assertStringContainsString('daily free quota', $e->getMessage());
        }
        Http::assertSentCount(2); // once per model, no waiting it out
    }

    public function test_no_retry_round_starts_that_could_run_past_the_time_budget(): void
    {
        Http::fake(['gemini.example/*' => Http::response(['error' => ['message' => 'busy']], 503)]);
        // a request timeout so long that one more round would not fit in the budget
        $slow = new GeminiExtractor('test-key', 'gemini-test', 'https://gemini.example/v1beta', GeminiExtractor::TIME_BUDGET_S);

        $this->assertInstanceOf(PipelineException::class, $slow->extractMany([$this->slides])[0]);
        Http::assertSentCount(1);
        Sleep::assertNeverSlept();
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
        // such a model thinks on its own, so an output limit could cut its answer off
        Http::assertSent(fn (Request $request) => ! isset($request['generationConfig']['thinkingConfig'])
            && ! isset($request['generationConfig']['maxOutputTokens']));
    }
}

<?php

namespace Tests\Unit;

use App\Pipeline\Extractors\GeminiExtractor;
use App\Pipeline\PipelineException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiExtractorTest extends TestCase
{
    private array $slides = [['number' => 3, 'title' => 'Stack', 'lines' => ['Stack: LIFO'], 'notes' => '']];

    private function extractor(): GeminiExtractor
    {
        return new GeminiExtractor('test-key', 'gemini-test', 'https://gemini.example/v1beta', 5);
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
}
